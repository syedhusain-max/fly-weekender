<?php

namespace App\Http\Controllers;

use App\Data\FlightOfferDTO;
use App\Models\Airport;
use App\Services\TripSearchOrchestrator;
use App\Support\WorldGeo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class TripSearchController extends Controller
{
    public const POPULAR_LANDING_ROUTES = [
        ['origin' => 'dxb', 'passport' => 'in', 'label' => 'Dubai (DXB) · Indian Passport'],
        ['origin' => 'dxb', 'passport' => 'pk', 'label' => 'Dubai (DXB) · Pakistani Passport'],
        ['origin' => 'dxb', 'passport' => 'ph', 'label' => 'Dubai (DXB) · Filipino Passport'],
        ['origin' => 'dxb', 'passport' => 'eg', 'label' => 'Dubai (DXB) · Egyptian Passport'],
        ['origin' => 'auh', 'passport' => 'in', 'label' => 'Abu Dhabi (AUH) · Indian Passport'],
        ['origin' => 'auh', 'passport' => 'pk', 'label' => 'Abu Dhabi (AUH) · Pakistani Passport'],
        ['origin' => 'ruh', 'passport' => 'sa', 'label' => 'Riyadh (RUH) · Saudi Passport'],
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
        'EG' => 'Egypt (EG)',
        'JO' => 'Jordan (JO)',
        'LB' => 'Lebanon (LB)',
        'BD' => 'Bangladesh (BD)',
        'NP' => 'Nepal (NP)',
        'LK' => 'Sri Lanka (LK)',
        'AE' => 'United Arab Emirates (AE)',
        'SA' => 'Saudi Arabia (SA)',
        'QA' => 'Qatar (QA)',
        'KW' => 'Kuwait (KW)',
        'GB' => 'United Kingdom (GB)',
        'US' => 'United States (US)',
        'CA' => 'Canada (CA)',
        'ZA' => 'South Africa (ZA)',
        'NG' => 'Nigeria (NG)',
    ];

    private const PASSPORT_FLAGS = [
        'IN' => '🇮🇳',
        'PK' => '🇵🇰',
        'PH' => '🇵🇭',
        'EG' => '🇪🇬',
        'JO' => '🇯🇴',
        'LB' => '🇱🇧',
        'BD' => '🇧🇩',
        'NP' => '🇳🇵',
        'LK' => '🇱🇰',
        'AE' => '🇦🇪',
        'SA' => '🇸🇦',
        'QA' => '🇶🇦',
        'KW' => '🇰🇼',
        'GB' => '🇬🇧',
        'US' => '🇺🇸',
        'CA' => '🇨🇦',
        'ZA' => '🇿🇦',
        'NG' => '🇳🇬',
    ];

    private const SAMPLE_QUERIES = [
        'I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED',
        'Non-stop from Abu Dhabi with a Pakistani passport + UAE residency for 4 days under 1800 AED',
        'Visa-free beach trip from Dubai for 3 days under 1600 AED, Filipino passport',
        'From Riyadh with an Egyptian passport, 3 days off, budget 2000 AED, 2 adults and 2yrs child',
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

        $companionRaw = $request->input('companion_passports', []);
        $companionPassports = is_array($companionRaw)
            ? array_values(array_filter(array_map(static fn ($v): string => strtoupper(trim((string) $v)), $companionRaw)))
            : array_values(array_filter(array_map('trim', explode(',', strtoupper((string) $companionRaw)))));

        $sharedExtras = [
            'has_gcc_residency' => $request->boolean('has_gcc_residency'),
            'has_us_uk_schengen' => $request->boolean('has_us_uk_schengen'),
            'companion_passports' => $companionPassports,
            'vibe' => trim((string) $request->input('vibe', '')) ?: null,
        ];

        $result = null;
        if ($mode === 'manual') {
            $filters = array_merge(
                $request->only([
                    'origin_iata',
                    'target_country',
                    'target_iata',
                    'passport_country',
                    'depart_date',
                    'trip_days',
                    'budget_amount',
                    'budget_currency',
                    'visa_preference',
                    'passengers',
                ]),
                $sharedExtras,
            );
            $filters['direct_only'] = $request->boolean('direct_only');

            $result = $orchestrator->searchWithFilters($filters, $rawQuery);
        } elseif ($rawQuery !== '') {
            $defaults = $sharedExtras;
            if ($request->filled('origin_iata')) {
                $defaults['origin_iata'] = (string) $request->input('origin_iata');
            }
            if ($request->filled('passport_country')) {
                $defaults['passport_country'] = (string) $request->input('passport_country');
            }

            $result = $orchestrator->search($rawQuery, $defaults);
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

        $allDestinations = (array) config('destinations.destinations', []);
        $featuredShowcase = [];
        foreach (['MCT', 'TBS', 'MLE', 'BKK'] as $code) {
            if (isset($allDestinations[$code])) {
                $featuredShowcase[$code] = array_merge($allDestinations[$code], ['iata' => $code]);
            }
        }

        $originsMeta = (array) config('destinations.origins', []);
        $activeOriginMeta = $result !== null
            ? ($originsMeta[$result['intent']->originIata] ?? $originsMeta['DXB'] ?? ['city' => 'Dubai', 'lat' => 25.2532, 'lon' => 55.3657])
            : ($originsMeta['DXB'] ?? ['city' => 'Dubai', 'lat' => 25.2532, 'lon' => 55.3657]);

        $passportOptions = self::PASSPORTS;
        foreach (WorldGeo::countries() as $country) {
            $passportOptions[$country['code']] ??= $country['name'].' ('.$country['code'].')';
        }
        asort($passportOptions);

        return view('travel.index', [
            'result' => $result,
            'signedLinksByIata' => $signedLinksByIata,
            'airports' => $airports,
            'passports' => $passportOptions,
            'companionOptions' => self::PASSPORTS,
            'passportFlags' => self::PASSPORT_FLAGS,
            'sampleQueries' => self::SAMPLE_QUERIES,
            'popularLandingRoutes' => self::POPULAR_LANDING_ROUTES,
            'holidays' => (array) config('holidays', []),
            'weekendCalendar' => $this->buildWeekendCalendar(),
            'featuredShowcase' => $featuredShowcase,
            'activeOriginMeta' => $activeOriginMeta,
            'isLiveMode' => $isLiveMode,
            'rawQuery' => $rawQuery,
            'seoTitle' => $seoTitle,
            'seoDescription' => $seoDescription,
        ]);
    }

    /**
     * Build Kayak-style color-coded upcoming 6 weekends strip.
     *
     * @return array<int, array{depart_date: string, return_date: string, label: string, sublabel: string, tier: string, price_hint: string}>
     */
    private function buildWeekendCalendar(): array
    {
        $friday = CarbonImmutable::today()->next(CarbonInterface::FRIDAY);
        $tiers = [
            ['tier' => 'cheapest', 'price_hint' => 'from 490 AED', 'tag' => 'Low'],
            ['tier' => 'mid', 'price_hint' => 'from 680 AED', 'tag' => 'Fair'],
            ['tier' => 'cheapest', 'price_hint' => 'from 520 AED', 'tag' => 'Low'],
            ['tier' => 'peak', 'price_hint' => 'from 980 AED', 'tag' => 'Peak'],
            ['tier' => 'cheapest', 'price_hint' => 'from 460 AED', 'tag' => 'Lowest'],
            ['tier' => 'mid', 'price_hint' => 'from 640 AED', 'tag' => 'Fair'],
        ];

        $weekends = [];
        for ($i = 0; $i < 6; $i++) {
            $dep = $friday->addWeeks($i);
            $ret = $dep->addDays(3);
            $meta = $tiers[$i];
            $weekends[] = [
                'depart_date' => $dep->toDateString(),
                'return_date' => $ret->toDateString(),
                'label' => $dep->format('M j').'–'.$ret->format('j'),
                'sublabel' => $dep->format('D').'–'.$ret->format('D'),
                'tier' => $meta['tier'],
                'tag' => $meta['tag'],
                'price_hint' => $meta['price_hint'],
            ];
        }

        return $weekends;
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
