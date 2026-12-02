<?php

namespace App\Http\Controllers;

use App\Data\FlightOfferDTO;
use App\Models\Airport;
use App\Services\TripSearchOrchestrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class TripSearchController extends Controller
{
    public const POPULAR_LANDING_ROUTES = [
        ['origin' => 'dxb', 'passport' => 'in', 'label' => 'Dubai (DXB) · Indian Passport'],
        ['origin' => 'dxb', 'passport' => 'pk', 'label' => 'Dubai (DXB) · Pakistani Passport'],
        ['origin' => 'dxb', 'passport' => 'ph', 'label' => 'Dubai (DXB) · Filipino Passport'],
        ['origin' => 'auh', 'passport' => 'in', 'label' => 'Abu Dhabi (AUH) · Indian Passport'],
        ['origin' => 'auh', 'passport' => 'pk', 'label' => 'Abu Dhabi (AUH) · Pakistani Passport'],
        ['origin' => 'ruh', 'passport' => 'gb', 'label' => 'Riyadh (RUH) · British Passport'],
        ['origin' => 'doh', 'passport' => 'in', 'label' => 'Doha (DOH) · Indian Passport'],
        ['origin' => 'bom', 'passport' => 'in', 'label' => 'Mumbai (BOM) · Indian Passport'],
        ['origin' => 'del', 'passport' => 'in', 'label' => 'Delhi (DEL) · Indian Passport'],
        ['origin' => 'lhr', 'passport' => 'gb', 'label' => 'London (LHR) · British Passport'],
    ];

    private const PASSPORTS = [
        'IN' => 'India (IN)',
        'PK' => 'Pakistan (PK)',
        'PH' => 'Philippines (PH)',
        'AE' => 'United Arab Emirates (AE)',
        'GB' => 'United Kingdom (GB)',
        'US' => 'United States (US)',
    ];

    private const SAMPLE_QUERIES = [
        'I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED',
        'Non-stop from Abu Dhabi with a Pakistani passport for 4 days under 1800 AED',
        'Visa-free from Dubai for 3 days under 1600 AED, Filipino passport',
        'From Riyadh with a British passport, 3 days off, budget 2000 AED, 2 adults',
    ];

    private const PARTNER_MAP = [
        'flight' => 'aviasales',
        'hotel' => 'hotellook',
        'esim' => 'airalo',
        'activity' => 'viator',
    ];

    public function index(Request $request, TripSearchOrchestrator $orchestrator): View
    {
        $maxQueryLen = max(50, (int) config('travel.max_query_length', 500));
        $rawQuery = mb_substr(trim((string) $request->input('q', '')), 0, $maxQueryLen);
        $mode = (string) $request->input('mode', '');

        $result = null;
        if ($mode === 'manual') {
            $filters = $request->only([
                'origin_iata',
                'passport_country',
                'depart_date',
                'trip_days',
                'budget_amount',
                'budget_currency',
                'visa_preference',
                'passengers',
            ]);
            $filters['direct_only'] = $request->boolean('direct_only');

            $result = $orchestrator->searchWithFilters($filters, $rawQuery);
        } elseif ($rawQuery !== '') {
            $result = $orchestrator->search($rawQuery);
        }

        return $this->renderSearchView($result, $rawQuery);
    }

    public function landing(string $origin, string $passport, TripSearchOrchestrator $orchestrator): View
    {
        $originIata = strtoupper(trim($origin));
        $passportCode = strtoupper(trim($passport));

        abort_if(! isset(self::PASSPORTS[$passportCode]), 404);
        $airport = Airport::query()->where('iata', $originIata)->firstOrFail();

        $passportName = preg_replace('/\s*\([A-Z]{2}\)$/', '', self::PASSPORTS[$passportCode]) ?? $passportCode;
        $rawQuery = "Weekend trips from {$airport->city} ({$originIata}) for {$passportName} passport";

        $result = $orchestrator->searchWithFilters([
            'origin_iata' => $originIata,
            'passport_country' => $passportCode,
            'trip_days' => 3,
            'budget_currency' => (string) config('travel.default_currency', 'AED'),
            'visa_preference' => 'any_eligible',
            'passengers' => 1,
            'direct_only' => false,
        ], $rawQuery);

        $seoTitle = "Visa-Free Weekend Trips from {$airport->city} ({$originIata}) for {$passportName} Passport Holders — Fly-Weekender";
        $seoDescription = "Explore verified visa-free, visa-on-arrival, and eVisa weekend flight deals from {$airport->city} ({$originIata}) for {$passportName} passport holders.";

        return $this->renderSearchView($result, '', $seoTitle, $seoDescription);
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function renderSearchView(?array $result, string $rawQuery, ?string $seoTitle = null, ?string $seoDescription = null): View
    {
        $airports = Airport::query()
            ->where('is_popular_origin', true)
            ->orderBy('city')
            ->get();

        $signedLinksByIata = $result !== null ? $this->buildSignedLinks($result) : [];

        if ($result !== null && isset($result['target_check']['offer'], $result['target_check']['affiliate_links'])) {
            $result['target_check']['signed_links'] = $this->signOfferLinks(
                $result['target_check']['offer'],
                $result['target_check']['affiliate_links'],
                (int) $result['search_log_id'],
            );
        }

        $isLiveMode = trim((string) config('travel.gemini.api_key', '')) !== ''
            && trim((string) config('travel.travelpayouts.api_token', '')) !== '';

        return view('travel.index', [
            'result' => $result,
            'signedLinksByIata' => $signedLinksByIata,
            'airports' => $airports,
            'passports' => self::PASSPORTS,
            'sampleQueries' => self::SAMPLE_QUERIES,
            'popularLandingRoutes' => self::POPULAR_LANDING_ROUTES,
            'isLiveMode' => $isLiveMode,
            'rawQuery' => $rawQuery,
            'seoTitle' => $seoTitle,
            'seoDescription' => $seoDescription,
        ]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, array<string, string>>
     */
    private function buildSignedLinks(array $result): array
    {
        $signedLinksByIata = [];

        foreach ($result['recommendations'] as $recommendation) {
            $signedLinksByIata[$recommendation->offer->destinationIata] = $this->signOfferLinks(
                $recommendation->offer,
                $recommendation->affiliateLinks,
                (int) $result['search_log_id'],
            );
        }

        return $signedLinksByIata;
    }

    /**
     * @param  array<string, string>  $affiliateLinks
     * @return array<string, string>
     */
    private function signOfferLinks(FlightOfferDTO $offer, array $affiliateLinks, int $searchLogId): array
    {
        $destIata = $offer->destinationIata;
        $links = [];

        foreach (self::PARTNER_MAP as $vertical => $partner) {
            $links[$vertical] = URL::temporarySignedRoute(
                'outbound.redirect',
                now()->addHours(6),
                [
                    'target' => $affiliateLinks[$vertical],
                    'partner' => $partner,
                    'vertical' => $vertical,
                    'origin' => $offer->originIata,
                    'dest' => $destIata,
                    'sub_id' => "v1_log{$searchLogId}_{$destIata}_{$vertical}",
                    'log_id' => $searchLogId,
                ]
            );
        }

        return $links;
    }
}
