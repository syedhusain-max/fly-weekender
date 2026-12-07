<?php

namespace Tests\Feature;

use App\Models\OutboundClick;
use App\Models\SearchLog;
use Database\Seeders\TravelReferenceSeeder;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Phase2WebFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TravelReferenceSeeder::class);
        config()->set('travel.ai_parser', 'fallback');
        config()->set('travel.flight_provider', 'fixture');
        config()->set('travel.travelpayouts.marker', 'testmarker');
    }

    public function test_homepage_renders_cleanly_without_logging_empty_searches(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Find where your passport can fly this weekend.');
        $this->assertSame(0, SearchLog::query()->count());
    }

    public function test_residency_toggle_keeps_the_named_destination_and_worldwide_passport(): void
    {
        $page = $this->get('/?q='.urlencode('Jeddah, Brazilian passport, budget 2000 AED, 2 adults, 1 child'))->assertOk();
        $initial = $page->viewData('result');
        $this->assertSame('BR', $initial['intent']->passportCountry);
        $this->assertFalse($initial['target_check']['eligible']);
        $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
        $link = $doc->querySelector('a.fw-chip-amber')->getAttribute('href');
        $result = $this->get($link)->assertOk()->assertSee('Needs GCC residency')->viewData('result');
        $this->assertSame('BR', $result['intent']->passportCountry);
        $this->assertSame(3, $result['intent']->passengers);
        $this->assertSame('JED', $result['target_check']['destination_iata']);
        $this->assertSame('gcc_residency', $result['target_check']['unlocked_by']);
    }

    public function test_selecting_a_holiday_opens_named_results_with_the_current_travelers(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $page = $this->get('/?mode=manual&passport_country=GB&budget_amount=2500&budget_currency=GBP&passengers=12')->assertOk();
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
        $link = $document->querySelector('a.fw-holiday-card')->getAttribute('href');
        $this->assertStringEndsWith('#trip-results', $link);
        $response = $this->get($link)->assertOk()->assertSee('Trips for New Year Long Weekend');
        $intent = $response->viewData('result')['intent'];
        $this->assertSame('2026-12-31', $intent->departDate);
        $this->assertSame(12, $intent->passengers);
        $this->assertSame('GB', $intent->passportCountry);
        $this->assertSame(2500.0, $intent->budgetAmount);
        $this->assertFalse($intent->hasGccResidency);
    }

    public function test_named_destinations_keep_the_correct_departure_and_distinguish_missing_data(): void
    {
        foreach (['Zimbabwe' => 'ZW', 'New Zealand' => 'NZ', 'Italy' => 'IT', 'China' => 'CN', 'Jeddah' => 'SA', 'Mumbai' => 'IN', 'from Mumbai to Dubai' => 'AE'] as $query => $country) {
            $response = $this->get('/?'.http_build_query(['q' => $query]));
            $response->assertOk();
            $result = $response->viewData('result');
            $this->assertSame($query === 'from Mumbai to Dubai' ? 'BOM' : 'DXB', $result['intent']->originIata, $query);
            $this->assertSame($country, $result['target_check']['country_code'], $query);
            if ($query === 'Zimbabwe') {
                $response->assertSee('Entry requirements not verified for Zimbabwe')->assertSee('Flight price unavailable for Zimbabwe');
            }
        }
    }

    public function test_country_and_passport_search_returns_trips_for_the_requested_party(): void
    {
        foreach ([
            ["from 'India' with 'British passport' with budget '2500 GBP' and no. of passengers: adults '10' child '2'", 'BOM', 'GB', 2500.0, 'GBP', 12],
            ['from United Arab Emirates with India passposrt with budget any price and 2 adults and 0 children', 'DXB', 'IN', null, 'AED', 2],
        ] as [$query, $origin, $passport, $budget, $currency, $passengers]) {
            $result = $this->get('/?'.http_build_query(['q' => $query]))->assertOk()->viewData('result');
            $intent = $result['intent'];
            $this->assertSame($origin, $intent->originIata);
            $this->assertSame($passport, $intent->passportCountry);
            $this->assertSame($budget, $intent->budgetAmount);
            $this->assertSame($currency, $intent->budgetCurrency);
            $this->assertSame($passengers, $intent->passengers);
            $this->assertNull($intent->targetCountry);
            $this->assertNotEmpty($result['recommendations']);
        }
    }

    public function test_natural_language_search_renders_editable_chips_and_excludes_visa_required(): void
    {
        $response = $this->get('/?q='.urlencode('I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED'));

        $response->assertOk();
        $response->assertSee('From: DXB');
        $response->assertSee('Passport: IN');
        $response->assertSee('1,500 AED');
        $response->assertSee('Muscat');
        $response->assertSee('Tbilisi');
        $response->assertSee('Bangkok');

        // Strictly visa_required for IN passport must never appear as destination cards
        $response->assertDontSee('Paris');
        $response->assertDontSee('(CDG)');
        $response->assertDontSee('(PRG)');
        $response->assertDontSee('(IST)');

        $this->assertSame(1, SearchLog::query()->count());
    }

    public function test_manual_filter_mode_skips_ai_and_respects_visa_preference(): void
    {
        $response = $this->get('/?'.http_build_query([
            'mode' => 'manual',
            'origin_iata' => 'DXB',
            'passport_country' => 'IN',
            'visa_preference' => 'visa_free',
            'budget_amount' => 1500,
            'budget_currency' => 'AED',
            'trip_days' => 3,
            'passengers' => 1,
        ]));

        $response->assertOk();
        $response->assertSee('Bangkok');
        $response->assertDontSee('Tbilisi'); // eVisa, excluded by visa_free filter

        $this->assertDatabaseHas('search_logs', [
            'parser_used' => 'manual',
            'had_fallback' => 0,
        ]);
    }

    public function test_signed_outbound_redirect_logs_click_and_redirects(): void
    {
        $log = SearchLog::query()->create([
            'raw_query' => 'Dubai Indian passport',
            'parser_used' => 'rule_fallback',
            'provider_used' => 'fixture',
            'latency_ms' => 5,
            'results_count' => 1,
            'had_fallback' => false,
        ]);

        $target = 'https://www.aviasales.com/search/DXB1112TBS14121?marker=testmarker&sub_id=v1_test';
        $signedUrl = URL::temporarySignedRoute('outbound.redirect', now()->addHour(), [
            'target' => $target,
            'partner' => 'aviasales',
            'vertical' => 'flight',
            'origin' => 'DXB',
            'dest' => 'TBS',
            'sub_id' => 'v1_test_TBS_flight',
            'log_id' => $log->id,
        ]);

        $response = $this->get($signedUrl);

        $response->assertRedirect($target);
        $this->assertDatabaseHas('outbound_clicks', [
            'search_log_id' => $log->id,
            'partner' => 'aviasales',
            'vertical' => 'flight',
            'origin_iata' => 'DXB',
            'destination_iata' => 'TBS',
            'marker' => 'testmarker',
            'sub_id' => 'v1_test_TBS_flight',
        ]);
        $this->assertSame(1, OutboundClick::query()->count());
    }

    public function test_unsigned_or_tampered_outbound_redirect_is_rejected(): void
    {
        $target = urlencode('https://www.aviasales.com/search/DXB1112TBS14121');

        $this->get("/go?target={$target}&partner=aviasales&vertical=flight")
            ->assertForbidden();
    }

    public function test_telemetry_and_disclosure_pages_render(): void
    {
        $this->get('/telemetry')->assertOk()->assertSee('Observability');
        $this->get('/disclosure')->assertOk()->assertSee('Affiliate Disclosure');
    }
}
