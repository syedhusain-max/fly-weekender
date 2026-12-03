<?php

namespace Tests\Feature;

use App\Models\SearchLog;
use App\Services\AI\RuleBasedFallbackParser;
use App\Services\Flights\TravelpayoutsFlightProvider;
use Database\Seeders\TravelReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase5LaunchReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TravelReferenceSeeder::class);
        config()->set('travel.flight_provider', 'fixture');
        config()->set('travel.ai_parser', 'fallback');
    }

    public function test_travelpayouts_provider_formats_known_airline_codes(): void
    {
        config()->set('travel.travelpayouts.api_token', 'test-token');

        Http::fake([
            'api.travelpayouts.com/*' => Http::response([
                'success' => true,
                'data' => [
                    [
                        'destination' => 'MCT',
                        'price' => 500,
                        'airline' => 'WY',
                        'transfers' => 0,
                        'duration' => 70,
                    ],
                    [
                        'destination' => 'TBS',
                        'price' => 980,
                        'airline' => 'FZ',
                        'transfers' => 0,
                        'duration' => 210,
                    ],
                ],
            ], 200),
        ]);

        $intent = app(RuleBasedFallbackParser::class)->parse('Dubai Indian passport 3 days 1500 AED');
        $offers = app(TravelpayoutsFlightProvider::class)->search($intent, ['MCT', 'TBS']);

        $this->assertCount(2, $offers);
        $this->assertSame('Oman Air (WY)', $offers[0]->airline);
        $this->assertSame('flydubai (FZ)', $offers[1]->airline);
    }

    public function test_seo_landing_route_renders_with_meta_tags_and_skips_ai(): void
    {
        $response = $this->get('/weekend-from/dxb/in');

        $response->assertOk();
        $response->assertSee('Visa-Free Weekend Trips from Dubai (DXB) for India Passport Holders', false);
        $response->assertSee('<meta name="description"', false);
        $response->assertSee('og:title', false);
        $response->assertSee('Muscat');
        $response->assertDontSee('Paris');
        $response->assertDontSee('(CDG)');

        $this->assertDatabaseHas('search_logs', [
            'parser_used' => 'manual',
            'had_fallback' => 0,
        ]);
    }

    public function test_seo_landing_route_returns_404_for_unknown_origin_or_passport(): void
    {
        $this->get('/weekend-from/zzz/xx')->assertNotFound();
    }

    public function test_sitemap_xml_lists_home_disclosure_and_popular_landing_routes(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $response->assertSee('/weekend-from/dxb/in', false);
        $response->assertSee('/disclosure', false);
    }

    public function test_export_failures_command_exports_fallback_and_zero_result_logs(): void
    {
        SearchLog::query()->create([
            'raw_query' => 'dubaai weird query fail',
            'parser_used' => 'rule_fallback',
            'validated_json' => ['origin_iata' => 'DXB', 'passport_country' => 'IN', 'trip_days' => 3, 'budget_currency' => 'AED'],
            'provider_used' => 'fixture',
            'latency_ms' => 12,
            'results_count' => 0,
            'had_fallback' => true,
            'error_code' => 'gemini_http_error',
        ]);

        $tmpFile = storage_path('framework/testing/eval_export_' . uniqid('', true) . '.json');

        try {
            $this->artisan('travel:export-failures', ['--output' => $tmpFile])
                ->assertExitCode(0);

            $this->assertFileExists($tmpFile);
            $decoded = json_decode((string) file_get_contents($tmpFile), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount(1, $decoded);
            $this->assertSame('dubaai weird query fail', $decoded[0]['query']);
            $this->assertSame('gemini_http_error', $decoded[0]['category']);
        } finally {
            File::delete($tmpFile);
        }
    }

    public function test_specific_country_question_for_visa_required_australia_shows_direct_answer_and_alternatives(): void
    {
        $response = $this->get('/?q=' . urlencode('I am in Dubai with an Indian passport, 10 days off, budget 5500 AED can i go to australia?'));

        $response->assertOk();
        $response->assertSee('Advance Visa Required for Australia (AU)', false);
        $response->assertSee('Visitor Visa (Subclass 600)', false);
        $response->assertSee('https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/visitor-600', false);
        $response->assertSee('Visa-Free, VOA &amp; eVisa Alternatives You Can Book Right Now', false);
        $response->assertSee('Muscat');
        $response->assertSee('Bangkok');
    }

    public function test_specific_country_question_for_eligible_thailand_shows_yes_banner(): void
    {
        $response = $this->get('/?q=' . urlencode('Can I go to Thailand from Dubai with an Indian passport for 5 days under 2500 AED?'));

        $response->assertOk();
        $response->assertSee('Yes &mdash; Thailand (TH) is Visa-Free for IN Passports', false);
        $response->assertSee('Bangkok');
    }

    public function test_travelpayouts_provider_falls_back_to_month_search_when_exact_dates_are_sparse(): void
    {
        config()->set('travel.travelpayouts.api_token', 'test-token');

        Http::fake([
            'api.travelpayouts.com/*' => Http::sequence()
                ->push([
                    'success' => true,
                    'data' => [
                        ['destination' => 'MLE', 'price' => 2410, 'airline' => 'FZ', 'transfers' => 1, 'duration' => 800],
                    ],
                ], 200)
                ->push([
                    'success' => true,
                    'data' => [
                        ['destination' => 'MCT', 'price' => 939, 'airline' => 'WY', 'transfers' => 0, 'duration' => 70],
                        ['destination' => 'BKK', 'price' => 2310, 'airline' => 'WY', 'transfers' => 0, 'duration' => 380],
                        ['destination' => 'TBS', 'price' => 1290, 'airline' => 'FZ', 'transfers' => 0, 'duration' => 210],
                    ],
                ], 200),
        ]);

        $intent = app(RuleBasedFallbackParser::class)->parse('Dubai Indian passport 10 days 5500 AED');
        $offers = app(TravelpayoutsFlightProvider::class)->search($intent, ['MLE', 'MCT', 'BKK', 'TBS']);

        $this->assertCount(4, $offers);
        Http::assertSentCount(2);
        $this->assertSame('Oman Air (WY)', $offers[0]->airline);
        $this->assertSame('MCT', $offers[0]->destinationIata);
    }

    public function test_passenger_parser_counts_adults_plus_age_qualified_child_accurately(): void
    {
        $parser = app(RuleBasedFallbackParser::class);

        $withToddler = $parser->parse('I am in Dubai with an Indian passport, 3 days off, budget 1500 AED, 2 adults and 2yrs child');
        $this->assertSame(3, $withToddler->passengers);

        $withTwoKids = $parser->parse('Dubai Indian passport 4 days budget 3000 AED 2 adults and 2 kids');
        $this->assertSame(4, $withTwoKids->passengers);
    }

    public function test_gcc_residency_unlocks_georgia_visa_free_for_pakistani_passport(): void
    {
        $response = $this->get('/?mode=manual&origin_iata=DXB&passport_country=PK&trip_days=3&has_gcc_residency=1');

        $response->assertOk();
        $response->assertSee('Tbilisi');
        $response->assertSee('GCC ID Unlock');
    }

    public function test_us_uk_schengen_visa_unlocks_turkey_evisa_for_indian_passport(): void
    {
        $response = $this->get('/?mode=manual&origin_iata=DXB&passport_country=IN&trip_days=3&has_us_uk_schengen=1');

        $response->assertOk();
        $response->assertSee('Istanbul');
        $response->assertSee('Visa Unlock');
    }

    public function test_multi_passport_group_intersection_returns_shared_destinations_only(): void
    {
        $response = $this->get('/?mode=manual&origin_iata=DXB&passport_country=IN&companion_passports[]=GB&trip_days=3');

        $response->assertOk();
        $response->assertSee('Bangkok');
        $response->assertSee('Group OK:');
        $response->assertDontSee('Paris');
        $response->assertDontSee('(CDG)');
    }

    public function test_expanded_middle_east_nationalities_landing_and_search_work(): void
    {
        $landing = $this->get('/weekend-from/dxb/eg');
        $landing->assertOk();
        $landing->assertSee('Visa-Free Weekend Trips from Dubai (DXB) for Egypt Passport Holders');
        $landing->assertSee('Amman');

        $nlSearch = $this->get('/?q=From+Riyadh+with+a+Jordanian+passport+for+4+days+budget+2000+AED');
        $nlSearch->assertOk();
        $nlSearch->assertSee('Passport: JO');
        $nlSearch->assertSee('From: RUH');
    }

    public function test_destination_first_free_grammar_jeddah_from_dubai_resolves_origin_target_and_unlocks(): void
    {
        $parser = app(RuleBasedFallbackParser::class);
        $intent = $parser->parse('jeddah with indian passport from dubai, budget 5000 aed');

        $this->assertSame('DXB', $intent->originIata);
        $this->assertSame('IN', $intent->passportCountry);
        $this->assertSame(5000.0, $intent->budgetAmount);
        $this->assertSame('AED', $intent->budgetCurrency);
        $this->assertSame('SA', $intent->targetCountry);
        $this->assertSame('JED', $intent->targetIata);

        $lockedResponse = $this->get('/?q=' . urlencode('jeddah with indian passport from dubai, budget 5000 aed'));
        $lockedResponse->assertOk();
        $lockedResponse->assertSee('Advance Visa Required for Saudi Arabia (SA)', false);
        $lockedResponse->assertSee('Jeddah');
        $lockedResponse->assertSee('Unlock Jeddah', false);
        $lockedResponse->assertSee('Muscat');
        $lockedResponse->assertSee('Bangkok');

        $unlockedResponse = $this->get('/?q=' . urlencode('jeddah with indian passport from dubai, budget 5000 aed') . '&has_gcc_residency=1');
        $unlockedResponse->assertOk();
        $unlockedResponse->assertSee('Yes &mdash; Saudi Arabia (SA) is eVisa for IN Passports', false);
        $unlockedResponse->assertSee('GCC ID Unlock');
        $unlockedResponse->assertSee('Jeddah');
    }

    public function test_resilient_flight_provider_falls_back_to_fixtures_when_travelpayouts_returns_empty_in_auto_mode(): void
    {
        config()->set('travel.flight_provider', 'auto');
        config()->set('travel.travelpayouts.api_token', 'bad-token');

        Http::fake([
            'api.travelpayouts.com/*' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $response = $this->get('/?q=' . urlencode('jeddah with a budget of 2000 aed from dubai'));

        $response->assertOk();
        $response->assertSee('From: DXB');
        $response->assertSee('Muscat');
        $response->assertDontSee('0 Eligible Weekend Trips');
    }

    public function test_conversational_passengers_and_dhs_currency_parsing(): void
    {
        $parser = app(RuleBasedFallbackParser::class);
        $intent = $parser->parse('me and my wife want beach trip from sharjah paki passport uae residency 2500 dhs');

        $this->assertSame('SHJ', $intent->originIata);
        $this->assertSame('PK', $intent->passportCountry);
        $this->assertSame(2, $intent->passengers);
        $this->assertTrue($intent->hasGccResidency);
        $this->assertSame(2500.0, $intent->budgetAmount);
        $this->assertSame('AED', $intent->budgetCurrency);
        $this->assertSame('beach', $intent->vibe);
    }

    public function test_results_map_payload_attribute_contains_valid_single_escaped_json(): void
    {
        $response = $this->get('/?q=armenia&has_gcc_residency=1');

        $response->assertOk();
        $html = $response->getContent();
        $this->assertNotFalse($html);
        $this->assertSame(1, preg_match('/data-map-payload="([^"]+)"/', $html, $matches));

        $decodedAttr = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $payload = json_decode($decodedAttr, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('DXB', $payload['origin']['iata']);
        $this->assertSame('EVN', $payload['target_iata']);
        $this->assertNotEmpty($payload['destinations']);
    }

    public function test_bare_jeddah_and_mumbai_searches_stay_from_dxb_and_rank_target_city_first(): void
    {
        // 1. "Jeddah indian passport" (base passport) keeps From: DXB and surfaces Saudi Arabia banner + 1-tap GCC unlock
        $jeddahBase = $this->get('/?q=' . urlencode('Jeddah indian passport'));
        $jeddahBase->assertOk();
        $jeddahBase->assertSee('From: DXB');
        $jeddahBase->assertDontSee('From: JED');
        $jeddahBase->assertSee('Advance Visa Required for Saudi Arabia (SA)', false);
        $jeddahBase->assertSee('Unlock Jeddah', false);

        // 2. "Jeddah indian passport" with UAE/GCC Residency ranks Jeddah (JED) #1
        $jeddahUnlocked = $this->get('/?q=' . urlencode('Jeddah indian passport') . '&has_gcc_residency=1');
        $jeddahUnlocked->assertOk();
        $jeddahUnlocked->assertSee('From: DXB');
        $jeddahUnlocked->assertSee('Yes &mdash; Saudi Arabia (SA) is eVisa for IN Passports', false);
        $jeddahUnlocked->assertSee('Jeddah');
        $jeddahUnlocked->assertSee('(JED)');

        // 3. "Mumbai" from DXB with Indian passport keeps From: DXB, grants Citizen Entry, and ranks Mumbai (BOM) #1
        $mumbaiCitizen = $this->get('/?q=Mumbai&origin_iata=DXB&passport_country=IN');
        $mumbaiCitizen->assertOk();
        $mumbaiCitizen->assertSee('From: DXB');
        $mumbaiCitizen->assertDontSee('From: BOM');
        $mumbaiCitizen->assertSee('Yes &mdash; India (IN) is Citizen Entry for IN Passports', false);
        $mumbaiCitizen->assertSee('Home Country &middot; Citizen Entry', false);
        $mumbaiCitizen->assertSee('Mumbai');
        $mumbaiCitizen->assertSee('(BOM)');

        // 4. "Mumbai" from DXB with British passport shows India eVisa and Mumbai (BOM)
        $mumbaiGb = $this->get('/?q=Mumbai&origin_iata=DXB&passport_country=GB');
        $mumbaiGb->assertOk();
        $mumbaiGb->assertSee('From: DXB');
        $mumbaiGb->assertSee('Yes &mdash; India (IN) is eVisa for GB Passports', false);
        $mumbaiGb->assertSee('Mumbai');
    }
}
