<?php

namespace Tests\Feature;

use App\Services\AI\GeminiIntentParser;
use App\Services\Flights\DuffelFlightProvider;
use Carbon\CarbonImmutable;
use Database\Seeders\TravelReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveDataOnlyContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TravelReferenceSeeder::class);
        Cache::flush();
    }

    public function test_gemini_request_omits_temperature_and_sets_minimal_thinking_level(): void
    {
        config()->set('travel.gemini.api_key', 'valid-test-key');
        config()->set('travel.gemini.model', 'gemini-3.5-flash-lite');
        config()->set('travel.gemini.cache_parses', false);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'origin_iata' => 'DXB',
                                'passport_country' => 'IN',
                                'depart_date' => now()->addDays(5)->toDateString(),
                                'trip_days' => 3,
                                'budget_amount' => 1500,
                                'budget_currency' => 'AED',
                                'visa_preference' => 'any_eligible',
                                'direct_only' => false,
                                'passengers' => 1,
                            ], JSON_THROW_ON_ERROR),
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 40],
            ], 200),
        ]);

        $intent = app(GeminiIntentParser::class)->parse('I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED');

        $this->assertSame('gemini', $intent->parserUsed);
        $this->assertFalse($intent->hadFallback);

        Http::assertSent(function (Request $request): bool {
            $genConfig = data_get($request->data(), 'generationConfig', []);

            return ! array_key_exists('temperature', $genConfig)
                && ! array_key_exists('topP', $genConfig)
                && ! array_key_exists('topK', $genConfig)
                && data_get($genConfig, 'thinkingConfig.thinkingLevel') === 'minimal';
        });
    }

    public function test_duffel_provider_prices_top_6_routes_caches_per_route_and_never_serves_stale_ttl(): void
    {
        config()->set('travel.ai_parser', 'fallback');
        config()->set('travel.flight_provider', 'duffel');
        config()->set('travel.duffel.access_token', 'duffel_live_testkey');
        config()->set('travel.duffel.max_destinations_per_search', 6);
        config()->set('travel.fare_cache_ttl_seconds', 900);

        $duffelCalls = 0;
        Http::fake([
            'api.duffel.com/air/offer_requests*' => function (Request $request) use (&$duffelCalls) {
                $duffelCalls++;

                return Http::response([
                    'data' => [
                        'offers' => [
                            [
                                'total_amount' => '890.00',
                                'total_currency' => 'AED',
                                'owner' => ['name' => 'flydubai', 'iata_code' => 'FZ'],
                                'slices' => [
                                    ['duration' => 'PT3H30M', 'segments' => [['id' => 'seg-1']]],
                                ],
                            ],
                        ],
                    ],
                ], 201, ['ratelimit-remaining' => '9']);
            },
        ]);

        $response = $this->get('/?q='.urlencode('I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED'));
        $response->assertOk();

        // Must cap Duffel offer requests at 6 routes per search
        $this->assertSame(6, $duffelCalls);

        // Live Duffel prices & freshness timestamp rendered; zero fake estimates anywhere
        $response->assertSee('890 AED');
        $response->assertSee('Duffel');
        $response->assertSee('Checked just now');
        $response->assertDontSee('Hotel ~');
        $response->assertDontSee('Visa ~');
        $response->assertDontSee('Est. total trip');
        $response->assertDontSee('from 490 AED');
        $response->assertDontSee('Graceful Fallback Active');

        $recs = $response->viewData('result')['recommendations'];
        $priced = array_values(array_filter($recs, static fn ($r): bool => $r->offer->price !== null));
        $this->assertCount(6, $priced);
        foreach ($priced as $r) {
            $this->assertSame('duffel', $r->offer->provider);
            $this->assertTrue($r->offer->isLive);
        }

        // Second identical search within TTL serves all 6 routes from per-route cache (0 new Duffel calls)
        $this->get('/?q='.urlencode('I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED'))->assertOk();
        $this->assertSame(6, $duffelCalls);

        // Travel past 15-minute TTL -> stale cached offers must be rejected and re-fetched live
        $this->travelTo(CarbonImmutable::now()->addMinutes(16));
        $this->get('/?q='.urlencode('I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED'))->assertOk();
        $this->assertSame(12, $duffelCalls);
    }

    public function test_smoke_gemini_and_smoke_fares_artisan_commands(): void
    {
        config()->set('travel.gemini.api_key', 'valid-test-key');
        config()->set('travel.duffel.access_token', 'duffel_test_token');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'origin_iata' => 'DXB',
                                'passport_country' => 'IN',
                                'depart_date' => now()->addDays(4)->toDateString(),
                                'trip_days' => 3,
                                'budget_amount' => 1500,
                                'budget_currency' => 'AED',
                                'visa_preference' => 'any_eligible',
                                'direct_only' => false,
                                'passengers' => 1,
                            ], JSON_THROW_ON_ERROR),
                        ]],
                    ],
                ]],
                'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 45],
            ], 200),
            'api.duffel.com/air/offer_requests*' => Http::response([
                'data' => [
                    'offers' => [
                        [
                            'total_amount' => '1120.00',
                            'total_currency' => 'AED',
                            'owner' => ['name' => 'flydubai', 'iata_code' => 'FZ'],
                            'slices' => [
                                ['duration' => 'PT3H30M', 'segments' => [['id' => 's1']]],
                            ],
                        ],
                    ],
                ],
            ], 201, ['ratelimit-remaining' => '9']),
        ]);

        $this->artisan('fly:smoke-gemini', [
            'query' => 'I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED',
        ])
            ->expectsOutputToContain('"parser_used": "gemini"')
            ->expectsOutputToContain('PASS: Live Gemini parse succeeded.')
            ->assertExitCode(0);

        $depart = now()->addDays(7)->toDateString();
        $return = now()->addDays(10)->toDateString();

        $this->artisan('fly:smoke-fares', [
            'origin' => 'DXB',
            'destination' => 'TBS',
            'depart' => $depart,
            'return' => $return,
        ])
            ->expectsOutputToContain('"http_status": 201')
            ->expectsOutputToContain('"offer_count": 1')
            ->expectsOutputToContain('"cheapest_price": 1120')
            ->expectsOutputToContain('"currency": "AED"')
            ->expectsOutputToContain('PASS: Live Duffel offer retrieved.')
            ->assertExitCode(0);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('gemini_status.last_http_status', 200)
            ->assertJsonPath('gemini_status.model_used', 'gemini-3.5-flash-lite')
            ->assertJsonPath('fare_status.duffel.last_http_status', 201)
            ->assertJsonPath('fare_status.duffel.mode', 'test');
    }
}
