<?php

namespace Tests\Feature;

use App\Data\FlightOfferDTO;
use App\Data\TripRecommendationDTO;
use App\Models\Airport;
use App\Models\SearchLog;
use App\Models\VisaRule;
use App\Services\Affiliate\TravelpayoutsLinkBuilder;
use App\Services\AI\GeminiIntentParser;
use App\Services\AI\RuleBasedFallbackParser;
use App\Services\Flights\TravelpayoutsFlightProvider;
use App\Services\TripSearchOrchestrator;
use App\Services\Visa\VisaEligibilityService;
use Database\Seeders\TravelReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TravelFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TravelReferenceSeeder::class);
    }

    public function test_seeder_populates_airports_and_visa_rules_idempotently(): void
    {
        $airportCount = Airport::query()->count();
        $ruleCount = VisaRule::query()->count();

        $this->assertGreaterThanOrEqual(25, $airportCount);
        $this->assertGreaterThanOrEqual(45, $ruleCount);

        // Re-running seeder must not duplicate rows
        $this->seed(TravelReferenceSeeder::class);
        $this->assertSame($airportCount, Airport::query()->count());
        $this->assertSame($ruleCount, VisaRule::query()->count());
    }

    public function test_visa_eligibility_excludes_visa_required_and_origin_country(): void
    {
        $service = app(VisaEligibilityService::class);
        $result = $service->eligibleDestinations('DXB', 'IN', 'any_eligible');

        $this->assertContains('BKK', $result['eligible_iatas']);
        $this->assertContains('MLE', $result['eligible_iatas']);
        $this->assertContains('TBS', $result['eligible_iatas']);

        // Strictly visa_required for IN passport in seeded rules
        $this->assertNotContains('CDG', $result['eligible_iatas']);
        $this->assertNotContains('LHR', $result['eligible_iatas']);
        $this->assertNotContains('PRG', $result['eligible_iatas']);
        $this->assertNotContains('IST', $result['eligible_iatas']);

        // Origin airport/country excluded
        $this->assertNotContains('DXB', $result['eligible_iatas']);
        $this->assertNotContains('AUH', $result['eligible_iatas']);

        // Visa-free filter narrows down further
        $visaFreeOnly = $service->eligibleDestinations('DXB', 'IN', 'visa_free');
        $this->assertContains('BKK', $visaFreeOnly['eligible_iatas']);
        $this->assertNotContains('TBS', $visaFreeOnly['eligible_iatas']);
    }

    public function test_rule_based_fallback_parser_extracts_uae_gcc_queries(): void
    {
        $parser = app(RuleBasedFallbackParser::class);
        $intent = $parser->parse('Non-stop from Abu Dhabi with a Pakistani passport for 4 days under 1800 AED for 2 adults');

        $this->assertSame('AUH', $intent->originIata);
        $this->assertSame('PK', $intent->passportCountry);
        $this->assertSame(4, $intent->tripDays);
        $this->assertSame(1800.0, $intent->budgetAmount);
        $this->assertSame('AED', $intent->budgetCurrency);
        $this->assertTrue($intent->directOnly);
        $this->assertSame(2, $intent->passengers);
        $this->assertSame('rule_fallback', $intent->parserUsed);
        $this->assertFalse($intent->hadFallback);
    }

    public function test_gemini_intent_parser_handles_valid_json(): void
    {
        config()->set('travel.gemini.api_key', 'test-gemini-key');
        config()->set('travel.gemini.model', 'gemini-3.5-flash-lite');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'origin_iata' => 'DXB',
                                        'passport_country' => 'IN',
                                        'depart_date' => now()->addDays(5)->toDateString(),
                                        'trip_days' => 3,
                                        'budget_amount' => 1500,
                                        'budget_currency' => 'AED',
                                        'visa_preference' => 'visa_free',
                                        'direct_only' => true,
                                        'passengers' => 1,
                                    ], JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 110,
                    'candidatesTokenCount' => 45,
                ],
            ], 200),
        ]);

        $parser = app(GeminiIntentParser::class);
        $intent = $parser->parse('Dubai to somewhere visa-free for 3 days under 1500 AED Indian passport direct');

        $this->assertSame('gemini', $intent->parserUsed);
        $this->assertFalse($intent->hadFallback);
        $this->assertSame('DXB', $intent->originIata);
        $this->assertSame('IN', $intent->passportCountry);
        $this->assertSame('visa_free', $intent->visaPreference);
        $this->assertTrue($intent->directOnly);
        $this->assertSame(110, $intent->promptTokens);
        $this->assertSame(45, $intent->outputTokens);
    }

    public function test_gemini_intent_parser_falls_back_on_error(): void
    {
        config()->set('travel.gemini.api_key', 'test-gemini-key');
        config()->set('travel.gemini.model', 'gemini-3.5-flash-lite');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'server error'], 500),
        ]);

        $parser = app(GeminiIntentParser::class);
        $fallbackIntent = $parser->parse('Dubai Indian passport 3 days 1500 AED');

        $this->assertSame('rule_fallback', $fallbackIntent->parserUsed);
        $this->assertTrue($fallbackIntent->hadFallback);
        $this->assertSame('DXB', $fallbackIntent->originIata);
        $this->assertSame('IN', $fallbackIntent->passportCountry);
    }

    public function test_travelpayouts_flight_provider_maps_strict_dtos(): void
    {
        $this->travelTo('2026-12-07');
        config()->set('travel.travelpayouts.api_token', 'test-tp-token');

        Http::fake([
            'api.travelpayouts.com/*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'destination' => 'TBS',
                        'price' => 450,
                        'airline' => 'FZ',
                        'transfers' => 0,
                        'duration' => 210,
                        'departure_at' => '2026-12-11T10:00:00Z',
                        'return_at' => '2026-12-14T18:00:00Z',
                        'link' => '/search/DXB1112TBS14121',
                    ],
                    [
                        // Should be filtered out because CDG is not in eligible destination list
                        'destination' => 'CDG',
                        'price' => 800,
                        'airline' => 'AF',
                        'transfers' => 0,
                        'duration' => 420,
                    ],
                ],
            ], 200),
        ]);

        $intent = app(RuleBasedFallbackParser::class)->parse('Dubai Indian passport 3 days 1500 AED 2 adults');
        $provider = app(TravelpayoutsFlightProvider::class);
        $offers = $provider->search($intent, ['TBS', 'MLE']);

        $this->assertCount(1, $offers);
        $this->assertInstanceOf(FlightOfferDTO::class, $offers[0]);
        $this->assertSame('TBS', $offers[0]->destinationIata);
        $this->assertSame('Tbilisi', $offers[0]->destinationCity);
        $this->assertSame(900.0, $offers[0]->price); // 450 * 2 passengers
        $this->assertTrue($offers[0]->isLive);
    }

    public function test_travelpayouts_flight_provider_handles_errors_safely(): void
    {
        config()->set('travel.travelpayouts.api_token', 'test-tp-token');

        Http::fake([
            'api.travelpayouts.com/*' => Http::response([], 503),
        ]);

        $intent = app(RuleBasedFallbackParser::class)->parse('Dubai Indian passport 3 days 1500 AED');
        $provider = app(TravelpayoutsFlightProvider::class);

        $this->assertSame([], $provider->search($intent, ['TBS']));
    }

    public function test_affiliate_link_builder_embeds_marker_and_sub_id_across_all_verticals(): void
    {
        config()->set('travel.travelpayouts.marker', '999888');
        $builder = app(TravelpayoutsLinkBuilder::class);

        $offer = new FlightOfferDTO(
            originIata: 'DXB',
            destinationIata: 'TBS',
            destinationCity: 'Tbilisi',
            destinationCountry: 'Georgia',
            departDate: '2026-12-11',
            returnDate: '2026-12-14',
            price: 980.0,
            currency: 'AED',
            airline: 'flydubai',
            transfers: 0,
            durationMinutes: 210,
            providerLink: null,
            provider: 'fixture',
            fetchedAt: now()->toIso8601String(),
            isLive: false,
        );

        $links = $builder->buildLinks($offer, 'v1_abc_TBS');

        $this->assertSame(['flight', 'hotel', 'esim', 'activity'], array_keys($links));
        $this->assertStringStartsWith('https://www.booking.com/', $links['hotel']);
        $this->assertStringNotContainsString('marker=', $links['hotel']);
        unset($links['hotel']);

        foreach ($links as $url) {
            $this->assertStringContainsString('marker=999888', $url);
            $this->assertStringContainsString('sub_id=v1_abc_TBS', $url);
        }
    }

    public function test_orchestrator_returns_recommendations_logs_telemetry_and_caches(): void
    {
        config()->set('travel.ai_parser', 'fallback');
        config()->set('travel.flight_provider', 'fixture');

        $orchestrator = app(TripSearchOrchestrator::class);
        $query = 'I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED';

        $first = $orchestrator->search($query);

        $this->assertFalse($first['cache_hit']);
        $this->assertNotEmpty($first['recommendations']);
        $this->assertInstanceOf(TripRecommendationDTO::class, $first['recommendations'][0]);
        $this->assertDatabaseHas('search_logs', [
            'id' => $first['search_log_id'],
            'parser_used' => 'rule_fallback',
            'provider_used' => 'fixture',
        ]);
        $this->assertSame(1, SearchLog::query()->count());

        // Second identical search hits cache
        $second = $orchestrator->search($query);
        $this->assertTrue($second['cache_hit']);
        $this->assertSame(2, SearchLog::query()->count());

        $firstOffer = $first['recommendations'][0]->offer;
        $rehydrated = FlightOfferDTO::fromArray($firstOffer->toArray());
        $this->assertSame($firstOffer->toArray(), $rehydrated->toArray());
    }

    public function test_smoke_test_artisan_command_exits_zero_and_live_fails_without_keys(): void
    {
        config()->set('travel.ai_parser', 'auto');
        config()->set('travel.flight_provider', 'auto');
        config()->set('travel.gemini.api_key', '');
        config()->set('travel.travelpayouts.api_token', '');

        $this->artisan('travel:smoke-test')
            ->assertExitCode(0);

        $this->artisan('travel:smoke-test --live')
            ->assertExitCode(1);
    }
}
