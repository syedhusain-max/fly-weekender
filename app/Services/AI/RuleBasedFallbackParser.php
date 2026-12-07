<?php

namespace App\Services\AI;

use App\Contracts\IntentParserInterface;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use App\Support\WorldGeo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class RuleBasedFallbackParser implements IntentParserInterface
{
    private const ORIGIN_ALIASES = [
        'abu dhabi' => 'AUH',
        'abudhabi' => 'AUH',
        'new delhi' => 'DEL',
        'newdelhi' => 'DEL',
        'singapore' => 'SIN',
        'sharjah' => 'SHJ',
        'dubaai' => 'DXB',
        'dubai' => 'DXB',
        'dubia' => 'DXB',
        'mumbai' => 'BOM',
        'bombay' => 'BOM',
        'riyadh' => 'RUH',
        'jeddah' => 'JED',
        'dammam' => 'RUH',
        'london' => 'LHR',
        'delhi' => 'DEL',
        'doha' => 'DOH',
        'ldn' => 'LHR',
        'sg' => 'SIN',
    ];

    private const NATIONALITY_PASSPORT_ALIASES = [
        'south african' => 'ZA',
        'bangladeshi' => 'BD',
        'sri lankan' => 'LK',
        'philippine' => 'PH',
        'pakistani' => 'PK',
        'filipino' => 'PH',
        'american' => 'US',
        'canadian' => 'CA',
        'egyptian' => 'EG',
        'jordanian' => 'JO',
        'lebanese' => 'LB',
        'nigerian' => 'NG',
        'nepalese' => 'NP',
        'british' => 'GB',
        'emirati' => 'AE',
        'kuwaiti' => 'KW',
        'indian' => 'IN',
        'nepali' => 'NP',
        'qatari' => 'QA',
        'pinoy' => 'PH',
        'paki' => 'PK',
        'brit' => 'GB',
    ];

    private const COUNTRY_NOUN_PASSPORT_ALIASES = [
        'united kingdom' => 'GB',
        'united states' => 'US',
        'south africa' => 'ZA',
        'saudi arabia' => 'SA',
        'philippines' => 'PH',
        'bangladesh' => 'BD',
        'sri lanka' => 'LK',
        'pakistan' => 'PK',
        'lebanon' => 'LB',
        'nigeria' => 'NG',
        'canada' => 'CA',
        'jordan' => 'JO',
        'kuwait' => 'KW',
        'egypt' => 'EG',
        'india' => 'IN',
        'nepal' => 'NP',
        'qatar' => 'QA',
        'saudi' => 'SA',
        'uae' => 'AE',
        'usa' => 'US',
        'uk' => 'GB',
        'us' => 'US',
    ];

    private const ALLOWED_VIBES = ['beach', 'mountains', 'city', 'family', 'halal'];

    private const ALLOWED_CURRENCIES = ['AED', 'USD', 'INR', 'GBP', 'EUR', 'SAR', 'QAR', 'KWD', 'BHD', 'OMR'];

    private const CURRENCY_PATTERN = 'aed|usd|inr|gbp|eur|sar|qar|kwd|bhd|omr|dhs?|dirhams?|(?:saudi\s+|qatari\s+|omani\s+)?ri[ya]{1,2}ls?';

    private const UNSUPPORTED_CURRENCY_PATTERN = 'pkr|php|egp|jod|lbp|bdt|npr|lkr|cad|aud|nzd|sgd|myr|thb|zar|ngn|jpy|cny|chf';

    private const MONTH_PATTERN = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const ALLOWED_VISA_PREFS = ['any_eligible', 'visa_free', 'visa_on_arrival', 'evisa'];

    private const TARGET_COUNTRY_ALIASES = [
        'united kingdom' => 'GB',
        'united states' => 'US',
        'sharm el sheikh' => 'EG',
        'ho chi minh' => 'VN',
        'kuala lumpur' => 'MY',
        'saudi arabia' => 'SA',
        'philippines' => 'PH',
        'switzerland' => 'CH',
        'azerbaijan' => 'AZ',
        'uzbekistan' => 'UZ',
        'kazakhstan' => 'KZ',
        'cappadocia' => 'TR',
        'netherlands' => 'NL',
        'new delhi' => 'IN',
        'bengaluru' => 'IN',
        'bangalore' => 'IN',
        'hyderabad' => 'IN',
        'islamabad' => 'PK',
        'santorini' => 'GR',
        'samarkand' => 'UZ',
        'melbourne' => 'AU',
        'indonesia' => 'ID',
        'singapore' => 'SG',
        'sri lanka' => 'LK',
        'barcelona' => 'ES',
        'australia' => 'AU',
        'abu dhabi' => 'AE',
        'hurghada' => 'EG',
        'amsterdam' => 'NL',
        'newdelhi' => 'IN',
        'pakistan' => 'PK',
        'malaysia' => 'MY',
        'thailand' => 'TH',
        'maldives' => 'MV',
        'tashkent' => 'UZ',
        'istanbul' => 'TR',
        'kathmandu' => 'NP',
        'langkawi' => 'MY',
        'new york' => 'US',
        'abudhabi' => 'AE',
        'antalya' => 'TR',
        'armenia' => 'AM',
        'georgia' => 'GE',
        'vietnam' => 'VN',
        'bahrain' => 'BH',
        'albania' => 'AL',
        'czechia' => 'CZ',
        'bangkok' => 'TH',
        'tbilisi' => 'GE',
        'yerevan' => 'AM',
        'colombo' => 'LK',
        'america' => 'US',
        'germany' => 'DE',
        'lebanon' => 'LB',
        'madinah' => 'SA',
        'makkah' => 'SA',
        'medina' => 'SA',
        'salalah' => 'OM',
        'sharjah' => 'AE',
        'da nang' => 'VN',
        'chennai' => 'IN',
        'karachi' => 'PK',
        'athens' => 'GR',
        'batumi' => 'GE',
        'beirut' => 'LB',
        'bombay' => 'IN',
        'cochin' => 'IN',
        'greece' => 'GR',
        'jaipur' => 'IN',
        'jeddah' => 'SA',
        'jordan' => 'JO',
        'kerala' => 'IN',
        'lahore' => 'PK',
        'madrid' => 'ES',
        'manama' => 'BH',
        'manila' => 'PH',
        'mumbai' => 'IN',
        'phuket' => 'TH',
        'riyadh' => 'SA',
        'sydney' => 'AU',
        'turkey' => 'TR',
        'venice' => 'IT',
        'almaty' => 'KZ',
        'amman' => 'JO',
        'alula' => 'SA',
        'belgrade' => 'RS',
        'cairo' => 'EG',
        'cyprus' => 'CY',
        'delhi' => 'IN',
        'dubai' => 'AE',
        'egypt' => 'EG',
        'france' => 'FR',
        'hanoi' => 'VN',
        'india' => 'IN',
        'italy' => 'IT',
        'japan' => 'JP',
        'kochi' => 'IN',
        'krabi' => 'TH',
        'larnaca' => 'CY',
        'london' => 'GB',
        'mecca' => 'SA',
        'milan' => 'IT',
        'muscat' => 'OM',
        'nepal' => 'NP',
        'paris' => 'FR',
        'petra' => 'JO',
        'prague' => 'CZ',
        'qatar' => 'QA',
        'saudi' => 'SA',
        'serbia' => 'RS',
        'sharm' => 'EG',
        'spain' => 'ES',
        'tirana' => 'AL',
        'tokyo' => 'JP',
        'umrah' => 'SA',
        'zurich' => 'CH',
        'bali' => 'ID',
        'baku' => 'AZ',
        'cebu' => 'PH',
        'doha' => 'QA',
        'male' => 'MV',
        'oman' => 'OM',
        'rome' => 'IT',
        'goa' => 'IN',
        'ksa' => 'SA',
        'ldn' => 'GB',
        'uae' => 'AE',
        'usa' => 'US',
        'sg' => 'SG',
        'uk' => 'GB',
    ];

    private const TARGET_CITY_IATA_ALIASES = [
        'sharm el sheikh' => 'CAI',
        'united kingdom' => 'LHR',
        'ho chi minh' => 'SGN',
        'kuala lumpur' => 'KUL',
        'saudi arabia' => 'JED',
        'azerbaijan' => 'GYD',
        'uzbekistan' => 'TAS',
        'kazakhstan' => 'ALA',
        'cappadocia' => 'IST',
        'new delhi' => 'DEL',
        'bengaluru' => 'BOM',
        'bangalore' => 'BOM',
        'hyderabad' => 'BOM',
        'samarkand' => 'TAS',
        'melbourne' => 'MEL',
        'indonesia' => 'DPS',
        'singapore' => 'SIN',
        'sri lanka' => 'CMB',
        'abu dhabi' => 'AUH',
        'hurghada' => 'CAI',
        'newdelhi' => 'DEL',
        'malaysia' => 'KUL',
        'thailand' => 'BKK',
        'maldives' => 'MLE',
        'tashkent' => 'TAS',
        'istanbul' => 'IST',
        'langkawi' => 'KUL',
        'new york' => 'JFK',
        'abudhabi' => 'AUH',
        'antalya' => 'IST',
        'armenia' => 'EVN',
        'georgia' => 'TBS',
        'vietnam' => 'SGN',
        'bahrain' => 'BAH',
        'albania' => 'TIA',
        'bangkok' => 'BKK',
        'tbilisi' => 'TBS',
        'yerevan' => 'EVN',
        'colombo' => 'CMB',
        'madinah' => 'JED',
        'makkah' => 'JED',
        'medina' => 'JED',
        'salalah' => 'MCT',
        'sharjah' => 'SHJ',
        'da nang' => 'SGN',
        'chennai' => 'BOM',
        'batumi' => 'TBS',
        'belgrade' => 'BEG',
        'bombay' => 'BOM',
        'cochin' => 'BOM',
        'jaipur' => 'DEL',
        'jeddah' => 'JED',
        'jordan' => 'AMM',
        'kerala' => 'BOM',
        'larnaca' => 'LCA',
        'london' => 'LHR',
        'manama' => 'BAH',
        'mecca' => 'JED',
        'mumbai' => 'BOM',
        'muscat' => 'MCT',
        'phuket' => 'BKK',
        'riyadh' => 'RUH',
        'serbia' => 'BEG',
        'sydney' => 'SYD',
        'tirana' => 'TIA',
        'turkey' => 'IST',
        'almaty' => 'ALA',
        'amman' => 'AMM',
        'alula' => 'JED',
        'cairo' => 'CAI',
        'delhi' => 'DEL',
        'dubai' => 'DXB',
        'egypt' => 'CAI',
        'hanoi' => 'SGN',
        'india' => 'BOM',
        'kochi' => 'BOM',
        'krabi' => 'BKK',
        'petra' => 'AMM',
        'qatar' => 'DOH',
        'saudi' => 'JED',
        'sharm' => 'CAI',
        'tokyo' => 'NRT',
        'umrah' => 'JED',
        'bali' => 'DPS',
        'baku' => 'GYD',
        'doha' => 'DOH',
        'male' => 'MLE',
        'oman' => 'MCT',
        'goa' => 'BOM',
        'ksa' => 'JED',
        'ldn' => 'LHR',
        'sg' => 'SIN',
        'uk' => 'LHR',
    ];

    public function parse(string $rawQuery, array $defaults = []): SearchIntentDTO
    {
        $structured = $this->parseCountrySearch($rawQuery, $defaults);
        if ($structured !== null) {
            return $structured;
        }

        return $this->parseFreeText($rawQuery, $defaults);
    }

    public function parseCountrySearch(string $rawQuery, array $defaults = []): ?SearchIntentDTO
    {
        $clean = trim(str_replace(["'", '"', '‘', '’', '“', '”'], ' ', $rawQuery));
        if (! preg_match('/^from\s+(.+?)\s*,?\s+with\s+(?:(?:a|an)\s+)?(.+?)\s+(?:passports?|passposrt)\b(.*)$/iu', $clean, $parts)) {
            return null;
        }
        $country = WorldGeo::countryCodeForName(trim($parts[1]));
        $origin = $country === null ? null : WorldGeo::primaryIata($country);
        $name = WorldGeo::normalize($parts[2]);
        $passport = self::NATIONALITY_PASSPORT_ALIASES[$name] ?? self::COUNTRY_NOUN_PASSPORT_ALIASES[$name]
            ?? WorldGeo::countryCodeForName($name) ?? WorldGeo::demonymIndex()[$name] ?? null;
        if ($origin === null || $passport === null) {
            return null;
        }

        $defaults['origin_iata'] = $origin;
        $defaults['passport_country'] = $passport;
        $tail = preg_replace('/\bbudget\s*:\s*/i', 'budget ', $parts[3]);
        if (preg_match('/\bany\s+(?:price|budget)\b/i', $tail)) {
            unset($defaults['budget_amount']);
        }

        return $this->parseFreeText($rawQuery, $defaults, $tail);
    }

    private function parseFreeText(string $rawQuery, array $defaults, ?string $countrySearchTail = null): SearchIntentDTO
    {
        $query = $countrySearchTail ?? $rawQuery;
        $normalized = strtolower(trim($query));
        $notes = [];

        $originIata = $countrySearchTail !== null ? $defaults['origin_iata'] : $this->extractOriginIata($rawQuery, $normalized);
        if ($originIata === null) {
            $originIata = strtoupper((string) ($defaults['origin_iata'] ?? 'DXB'));
            $notes[] = "Origin defaulted to {$originIata}.";
        }

        $passportCountry = $countrySearchTail !== null ? $defaults['passport_country'] : $this->extractPassport($normalized);
        if ($passportCountry === null) {
            $passportCountry = strtoupper((string) ($defaults['passport_country'] ?? 'IN'));
            $notes[] = "Passport defaulted to {$passportCountry}.";
        }

        $tripDays = $this->extractTripDays($normalized) ?? (int) ($defaults['trip_days'] ?? 3);
        $departDate = $this->extractDepartDate($normalized);
        [$budgetAmount, $budgetCurrency] = $this->extractBudget($query, $defaults, $originIata);
        $visaPreference = $this->extractVisaPreference($normalized, (string) ($defaults['visa_preference'] ?? 'any_eligible'));
        $directOnly = (bool) preg_match('/\b(non[\s-]?stop|nonstop|direct)\b/i', $rawQuery);
        $passengers = $this->extractPassengers($normalized, (int) ($defaults['passengers'] ?? 1));
        [$targetCountry, $targetIata] = $this->extractTargetCountryAndIata(
            $normalized,
            $originIata,
            $defaults['target_country'] ?? null,
            $defaults['target_iata'] ?? null,
        );
        $hasGccResidency = (bool) ($defaults['has_gcc_residency'] ?? false) || $this->extractGccResidency($normalized);
        $hasUsUkSchengen = (bool) ($defaults['has_us_uk_schengen'] ?? false) || $this->extractUsUkSchengen($normalized);
        $vibe = $this->extractVibe($normalized, isset($defaults['vibe']) ? (string) $defaults['vibe'] : null);
        $companionPassports = is_array($defaults['companion_passports'] ?? null) ? $defaults['companion_passports'] : [];

        return $this->normalizeCandidate(
            candidate: [
                'origin_iata' => $originIata,
                'passport_country' => $passportCountry,
                'depart_date' => $departDate,
                'trip_days' => $tripDays,
                'budget_amount' => $budgetAmount,
                'budget_currency' => $budgetCurrency,
                'visa_preference' => $visaPreference,
                'direct_only' => $directOnly,
                'passengers' => $passengers,
                'target_country' => $targetCountry,
                'target_iata' => $targetIata,
                'has_gcc_residency' => $hasGccResidency,
                'has_us_uk_schengen' => $hasUsUkSchengen,
                'companion_passports' => $companionPassports,
                'vibe' => $vibe,
            ],
            rawQuery: $rawQuery,
            parserUsed: 'rule_fallback',
            hadFallback: false,
            notes: $notes,
        );
    }

    /**
     * Deterministically validate and normalize any parsed candidate (AI or rule-based).
     *
     * @param  array<string, mixed>  $candidate
     * @param  array<int, string>  $notes
     */
    public function normalizeCandidate(
        array $candidate,
        string $rawQuery,
        string $parserUsed,
        bool $hadFallback = false,
        ?int $promptTokens = null,
        ?int $outputTokens = null,
        array $notes = [],
    ): SearchIntentDTO {
        $originCandidate = strtoupper(trim((string) ($candidate['origin_iata'] ?? 'DXB')));
        if (! preg_match('/^[A-Z]{3}$/', $originCandidate)) {
            $mapped = self::ORIGIN_ALIASES[strtolower($originCandidate)] ?? null;
            $originCandidate = $mapped ?? 'DXB';
            $notes[] = 'Normalized invalid origin to '.$originCandidate.'.';
        }
        if (! Airport::query()->where('iata', $originCandidate)->exists()) {
            $originCandidate = 'DXB';
            $notes[] = 'Unknown origin airport replaced with DXB.';
        }

        $passportCandidate = strtoupper(trim((string) ($candidate['passport_country'] ?? 'IN')));
        if (! preg_match('/^[A-Z]{2}$/', $passportCandidate)) {
            $lowerPassport = strtolower($passportCandidate);
            $passportCandidate = self::NATIONALITY_PASSPORT_ALIASES[$lowerPassport]
                ?? self::COUNTRY_NOUN_PASSPORT_ALIASES[$lowerPassport]
                ?? 'IN';
        }

        $requestedDays = (int) ($candidate['trip_days'] ?? 3);
        $tripDays = max(1, min(30, $requestedDays));
        if ($requestedDays > 30) {
            $notes[] = 'Heads up: trips are limited to 30 days, so the return date was shortened.';
        }
        if ($parserUsed !== 'manual' && ($unsupported = $this->unsupportedCurrency($rawQuery)) !== null) {
            $notes[] = "Heads up: budgets in {$unsupported} are not supported, so no budget was applied.";
        }

        $today = CarbonImmutable::today();
        $defaultDepart = $today->next(CarbonInterface::FRIDAY);
        $departRaw = (string) ($candidate['depart_date'] ?? '');
        try {
            $depart = $departRaw !== '' ? CarbonImmutable::parse($departRaw)->startOfDay() : $defaultDepart;
            if ($depart->lt($today)) {
                $depart = $defaultDepart;
                $notes[] = 'Past departure date adjusted to next Friday.';
            }
        } catch (\Throwable) {
            $depart = $defaultDepart;
            $notes[] = 'Unparseable departure date adjusted to next Friday.';
        }

        $return = $depart->addDays($tripDays);

        $budgetAmount = null;
        if (isset($candidate['budget_amount']) && is_numeric($candidate['budget_amount']) && (float) $candidate['budget_amount'] > 0) {
            $budgetAmount = round((float) $candidate['budget_amount'], 2);
        }

        $currency = strtoupper(trim((string) ($candidate['budget_currency'] ?? config('travel.default_currency', 'AED'))));
        if (! in_array($currency, self::ALLOWED_CURRENCIES, true)) {
            $currency = (string) config('travel.default_currency', 'AED');
        }

        $visaPref = strtolower(trim((string) ($candidate['visa_preference'] ?? 'any_eligible')));
        if (! in_array($visaPref, self::ALLOWED_VISA_PREFS, true)) {
            $visaPref = 'any_eligible';
        }

        $passengers = max(1, min(9, (int) ($candidate['passengers'] ?? 1)));
        if ($parserUsed === 'manual') {
            $passengers = max(1, (int) ($candidate['passengers'] ?? 1));
        }
        $countQuery = str_replace(["'", '"', '‘', '’', '“', '”'], ' ', $rawQuery);
        $counts = [];
        if (preg_match('/\b(\d+)\s*adults?\s*(?:,|and|\+)?\s*(\d+)\s*(?:children|child|kids?)\b/i', $countQuery, $counts)
            || preg_match('/\badults?\s*[:=]?\s*(\d+)\s*(?:,|and|\+)?\s*(?:children|child|kids?)\s*[:=]?\s*(\d+)\b/i', $countQuery, $counts)) {
            $adults = (int) $counts[1];
            $children = (int) $counts[2];
            $passengers = max(1, $adults + min($children, PHP_INT_MAX - $adults));
        }
        $directOnly = (bool) ($candidate['direct_only'] ?? false);
        $targetCountry = $this->normalizeTargetCountry($candidate['target_country'] ?? null, $originCandidate);
        $targetIata = $this->normalizeTargetIata($candidate['target_iata'] ?? null, $originCandidate, $targetCountry);
        $hasGccResidency = (bool) ($candidate['has_gcc_residency'] ?? false);
        $hasUsUkSchengen = (bool) ($candidate['has_us_uk_schengen'] ?? false);

        $rawCompanions = $candidate['companion_passports'] ?? [];
        $companionPassports = [];
        if (is_array($rawCompanions)) {
            foreach ($rawCompanions as $cp) {
                $code = strtoupper(trim((string) $cp));
                if (preg_match('/^[A-Z]{2}$/', $code) && $code !== $passportCandidate) {
                    $companionPassports[] = $code;
                }
            }
        }
        $companionPassports = array_slice(array_values(array_unique($companionPassports)), 0, 3);

        $vibeRaw = strtolower(trim((string) ($candidate['vibe'] ?? '')));
        $vibe = in_array($vibeRaw, self::ALLOWED_VIBES, true) ? $vibeRaw : null;

        return new SearchIntentDTO(
            originIata: $originCandidate,
            passportCountry: $passportCandidate,
            departDate: $depart->toDateString(),
            returnDate: $return->toDateString(),
            tripDays: $tripDays,
            budgetAmount: $budgetAmount,
            budgetCurrency: $currency,
            visaPreference: $visaPref,
            directOnly: $directOnly,
            passengers: $passengers,
            rawQuery: $rawQuery,
            parserUsed: $parserUsed,
            hadFallback: $hadFallback,
            promptTokens: $promptTokens,
            outputTokens: $outputTokens,
            notes: array_values(array_unique($notes)),
            targetCountry: $targetCountry,
            hasGccResidency: $hasGccResidency,
            hasUsUkSchengenVisa: $hasUsUkSchengen,
            companionPassports: $companionPassports,
            vibe: $vibe,
            targetIata: $targetIata,
        );
    }

    private function normalizeTargetCountry(mixed $rawTarget, string $originIata): ?string
    {
        if (! is_string($rawTarget) || trim($rawTarget) === '') {
            return null;
        }

        $clean = strtoupper(trim($rawTarget));
        if (! preg_match('/^[A-Z]{2}$/', $clean)) {
            $clean = self::TARGET_COUNTRY_ALIASES[strtolower(trim($rawTarget))] ?? WorldGeo::countryCodeForName($rawTarget) ?? '';
        }

        if ($clean === '' || ! preg_match('/^[A-Z]{2}$/', $clean)) {
            return null;
        }

        $originCountry = Airport::query()->where('iata', $originIata)->value('country_code');
        if (is_string($originCountry) && strtoupper($originCountry) === $clean) {
            return null;
        }

        return $clean;
    }

    private function normalizeTargetIata(mixed $rawIata, string $originIata, ?string $targetCountry): ?string
    {
        if (! is_string($rawIata) || trim($rawIata) === '') {
            return null;
        }

        $clean = strtoupper(trim($rawIata));
        if (! preg_match('/^[A-Z]{3}$/', $clean)) {
            $clean = self::TARGET_CITY_IATA_ALIASES[strtolower(trim($rawIata))] ?? '';
        }

        if ($clean === '' || $clean === $originIata) {
            return null;
        }

        $airport = Airport::query()->where('iata', $clean)->first();
        if ($airport === null) {
            return null;
        }

        if ($targetCountry !== null && strtoupper($airport->country_code) !== $targetCountry) {
            return null;
        }

        return $clean;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function extractTargetCountryAndIata(
        string $normalized,
        string $originIata,
        mixed $defaultCountry,
        mixed $defaultIata,
    ): array {
        $originCountry = strtoupper((string) (Airport::query()->where('iata', $originIata)->value('country_code') ?? ''));

        $exactCountry = WorldGeo::countryCodeForName($normalized);
        if ($exactCountry !== null && $exactCountry !== $originCountry) {
            return [$exactCountry, null];
        }

        // Strip explicit origin preposition phrases and passport words so only destination mentions remain
        $cleaned = $this->withoutResidencyAndCurrency($normalized);
        $cleaned = preg_replace([$this->passportPhrasePattern(), '/\b(?:passports?|citizens?|nationals?)\s+of\s+(?:the\s+)?[a-z]+/'], ' ', $cleaned) ?? $cleaned;
        foreach (array_keys(self::ORIGIN_ALIASES) as $alias) {
            $cleaned = preg_replace(
                '/\b(?:from|living\s+in|live\s+in|staying\s+in|based\s+in|in|leaving(?:\s+from)?|departing(?:\s+from)?|flying\s+from|out\s+of)\s+(?:the\s+)?'.preg_quote($alias, '/').'\b/i',
                ' ',
                $cleaned
            ) ?? $cleaned;
            $cleaned = preg_replace('/^'.preg_quote($alias, '/').'\s+(?:to|departure|origin)\b/i', ' ', trim($cleaned)) ?? $cleaned;
        }
        // Strip only the nationality/country word attached to "passport" (keep preceding destination words like "jeddah indian passport")
        foreach ([...array_keys(self::NATIONALITY_PASSPORT_ALIASES), ...array_keys(self::COUNTRY_NOUN_PASSPORT_ALIASES)] as $passportAlias) {
            $cleaned = preg_replace('/\b'.preg_quote($passportAlias, '/').'\s+(?:passports?|citizens?|nationals?|holders?)\b/i', ' ', $cleaned) ?? $cleaned;
        }
        foreach (array_keys(self::NATIONALITY_PASSPORT_ALIASES) as $nationality) {
            $cleaned = preg_replace('/\b'.preg_quote($nationality, '/').'\b/i', ' ', $cleaned) ?? $cleaned;
        }
        $cleaned = preg_replace('/\bpassports?\b/i', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\bpassports?\s+[a-z]{2}\b/i', ' ', $cleaned) ?? $cleaned;

        // Pass 1: Explicit target phrase prepositions ("go to jeddah", "visit bali", "trip to oman")
        if (preg_match_all('/\b(?:go\s+to|fly\s+to|travel\s+to|trip\s+to|trips\s+to|visit|visiting|to|about)\s+(?:the\s+)?([a-z][a-z\s]{1,28})/i', $cleaned, $matches)) {
            foreach ($matches[1] as $fragment) {
                $fragment = trim($fragment);
                foreach (self::TARGET_COUNTRY_ALIASES as $alias => $iso2) {
                    if ($iso2 !== $originCountry && preg_match('/^'.preg_quote($alias, '/').'\b/', $fragment)) {
                        return [$iso2, self::TARGET_CITY_IATA_ALIASES[$alias] ?? null];
                    }
                }
            }
        }

        // Pass 2: Free-grammar destination mention anywhere ("jeddah with a budget of 2000 aed from dubai")
        foreach (self::TARGET_COUNTRY_ALIASES as $alias => $iso2) {
            if ($iso2 === $originCountry) {
                continue;
            }
            if (preg_match('/\b'.preg_quote($alias, '/').'\b/', $cleaned)) {
                return [$iso2, self::TARGET_CITY_IATA_ALIASES[$alias] ?? null];
            }
        }

        // Pass 3: Every other country / city in the world, with typo tolerance ("zimbwabe", "new zealand", "new castle", "auckland")
        $world = WorldGeo::findDestination($cleaned, $originCountry !== '' ? [$originCountry] : []);
        if ($world !== null) {
            return [$world[0], $world[1]];
        }

        return [
            is_string($defaultCountry) && $defaultCountry !== '' ? strtoupper($defaultCountry) : null,
            is_string($defaultIata) && $defaultIata !== '' ? strtoupper($defaultIata) : null,
        ];
    }

    public function hasExplicitOriginInQuery(string $rawQuery): bool
    {
        $normalized = strtolower(trim($rawQuery));

        return $this->extractOriginIata($rawQuery, $normalized) !== null;
    }

    private function extractOriginIata(string $rawQuery, string $normalized): ?string
    {
        // Priority 1: Explicit origin prepositions ("from dubai", "in abu dhabi", "out of riyadh")
        if (preg_match_all('/\b(?:from|living\s+in|live\s+in|staying\s+in|based\s+in|in|leaving(?:\s+from)?|departing(?:\s+from)?|flying\s+from|out\s+of)\s+(?:the\s+)?([a-z]{2,14}(?:\s+[a-z]{2,14})?)/i', $normalized, $matches)) {
            foreach ($matches[1] as $phrase) {
                $phrase = trim($phrase);
                foreach (self::ORIGIN_ALIASES as $city => $iata) {
                    if (preg_match('/^'.preg_quote($city, '/').'\b/', $phrase)) {
                        return $iata;
                    }
                }
                if (preg_match('/^(?!(?:'.self::MONTH_PATTERN.'|sun|mon|tue|wed|thu|fri|sat|now|one|two|six|ten)\b)([a-z]{3})\b/', $phrase, $codeMatch)) {
                    $codeUpper = strtoupper($codeMatch[1]);
                    if (Airport::query()->where('iata', $codeUpper)->exists()) {
                        return $codeUpper;
                    }
                }
            }
        }

        // Priority 2: Leading directional/origin phrases ("jeddah to somewhere", "doha departure", "DXB departure", "AUH to warm beach")
        if (preg_match_all('/\b([a-z]{2,14}(?:\s+[a-z]{2,14})?)\s+(?:to|departure|origin)\b/i', $normalized, $matches)) {
            foreach ($matches[1] as $phrase) {
                $phrase = trim($phrase);
                foreach (self::ORIGIN_ALIASES as $city => $iata) {
                    if ($phrase === $city || str_ends_with($phrase, ' '.$city)) {
                        return $iata;
                    }
                }
                $parts = preg_split('/\s+/', $phrase) ?: [];
                $lastToken = strtoupper((string) end($parts));
                if (preg_match('/^[A-Z]{3}$/', $lastToken) && Airport::query()->where('iata', $lastToken)->exists()) {
                    return $lastToken;
                }
            }
        }

        // Strip explicit destination prepositions ("go to jeddah", "trip to mumbai", "visit london") so destination cities never match as bare origins
        $withoutDest = preg_replace(
            '/\b(?:go\s+to|fly\s+to|travel\s+to|trip\s+to|trips\s+to|flights?\s+to|visit|visiting|to|about)\s+(?:the\s+)?[a-z]{2,16}(?:\s+[a-z]{2,16})?/i',
            ' ',
            $normalized
        ) ?? $normalized;

        $plainStart = strtolower(trim(strip_tags($rawQuery)));
        $hasExplicitPassport = $this->extractPassport($normalized) !== null;
        $hasExplicitDuration = $this->extractTripDays($normalized) !== null;

        // Priority 3: Bare city name scan
        // Non-DXB cities without "from"/"in"/"to"/"departure" (e.g. "Mumbai", "Jeddah indian passport", "jeddah 2000 aed")
        // are destinations unless the query begins with "<hub> ... <passport> ... <days/nights>" as an open-ended getaway search.
        foreach (self::ORIGIN_ALIASES as $city => $iata) {
            if (! preg_match('/\b'.preg_quote($city, '/').'\b/', $withoutDest)) {
                continue;
            }

            if ($iata === 'DXB') {
                return 'DXB';
            }

            if (preg_match('/^'.preg_quote($city, '/').'\b/', $plainStart) && $hasExplicitPassport && $hasExplicitDuration) {
                return $iata;
            }
        }

        // Priority 4: Uppercase 3-letter IATA code at start of an open-ended getaway search ("AUH Indian passport 3 days")
        if ($hasExplicitPassport && $hasExplicitDuration && preg_match('/^\s*([A-Z]{3})\b/', trim(strip_tags($rawQuery)), $codeMatch)) {
            $codeUpper = $codeMatch[1];
            if (Airport::query()->where('iata', $codeUpper)->exists()) {
                return $codeUpper;
            }
        }

        return null;
    }

    private function passportPhrasePattern(): string
    {
        static $pattern = null;
        if ($pattern === null) {
            $names = array_keys(WorldGeo::countryNameIndex() + WorldGeo::demonymIndex());
            usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            $pattern = '/\b('.implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names)).')\s+(?:passports?|citizens?|nationals?)\b/iu';
        }

        return $pattern;
    }

    private function extractPassport(string $normalized): ?string
    {
        if (preg_match($this->passportPhrasePattern(), $normalized, $match)) {
            $name = WorldGeo::normalize($match[1]);

            return WorldGeo::countryCodeForName($name) ?? WorldGeo::demonymIndex()[$name];
        }
        if (preg_match('/\b(?:passports?|citizens?|nationals?)\s+of\s+(?:the\s+)?([a-z]+(?:\s+[a-z]+)?)/', $normalized, $match)) {
            $code = WorldGeo::countryCodeForName($match[1]) ?? WorldGeo::countryCodeForName(explode(' ', $match[1])[0]);
            if ($code !== null) {
                return $code;
            }
        }

        // "Saudi resident", "saudi riyals" and "american visa" say nothing about the passport held
        $normalized = preg_replace('/\b[a-z]+\s+visas?\b/', ' ', $this->withoutResidencyAndCurrency($normalized)) ?? $normalized;

        // Nationality adjectives ("indian", "pakistani", "filipino", "british", "emirati", etc.) always denote passport
        foreach (self::NATIONALITY_PASSPORT_ALIASES as $alias => $iso2) {
            if (preg_match('/\b'.preg_quote($alias, '/').'\b/', $normalized)) {
                return $iso2;
            }
        }

        // Country nouns/codes ("uk", "uae", "usa", "india", "egypt", "saudi") only denote passport when paired with passport/citizen/national
        foreach (self::COUNTRY_NOUN_PASSPORT_ALIASES as $alias => $iso2) {
            $quoted = preg_quote($alias, '/');
            if (
                preg_match('/\b'.$quoted.'\s+(?:passports?|citizens?|nationals?|holders?)\b/i', $normalized)
                || preg_match('/\b(?:passports?|citizens?|nationals?)\s+(?:of\s+|from\s+)?'.$quoted.'\b/i', $normalized)
            ) {
                return $iso2;
            }
        }

        if (preg_match('/\bpassport\s+([a-z]{2})\b/i', $normalized, $match)) {
            return strtoupper($match[1]);
        }

        return null;
    }

    /**
     * Filters the traveler stated outright. These override AI output, which can misread them.
     *
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public function explicitFilters(string $rawQuery, array $defaults = []): array
    {
        $normalized = strtolower(trim($rawQuery));
        [$departDate] = $this->extractExplicitDates($normalized);
        $filters = array_filter([
            'passport_country' => $this->extractPassport($normalized),
            'trip_days' => $this->extractTripDays($normalized),
            'depart_date' => $departDate,
        ], static fn (mixed $value): bool => $value !== null);

        unset($defaults['budget_amount']);
        $originIata = $this->extractOriginIata($rawQuery, $normalized) ?? (string) ($defaults['origin_iata'] ?? 'DXB');
        [$amount, $currency] = $this->extractBudget($rawQuery, $defaults, $originIata);
        if ($amount !== null || $this->unsupportedCurrency($rawQuery) !== null) {
            $filters['budget_amount'] = $amount;
            $filters['budget_currency'] = $currency;
        }

        return $filters;
    }

    private function extractTripDays(string $normalized): ?int
    {
        [$departDate, $returnDate] = $this->extractExplicitDates($normalized);
        if ($departDate !== null && $returnDate !== null) {
            return max(1, (int) CarbonImmutable::parse($departDate)->diffInDays(CarbonImmutable::parse($returnDate)));
        }

        $words = ['a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10];
        // "in 2 weeks" and "a week from now" say when the trip starts, not how long it lasts
        $pattern = '/(?<!\bin )(?<!\bwithin )(?<!\bafter )(?<!\btwice )(?<!\bonce )\b(\d{1,3}|'.implode('|', array_keys($words)).')[\s-]*(days?|nights?|weeks?|months?)\b(?!\s+(?:from\s+(?:now|today)|later|ago|notice)\b)/';
        if (preg_match($pattern, $normalized, $match)) {
            $count = $words[$match[1]] ?? (int) $match[1];

            return match ($match[2][0]) {
                'w' => $count * 7,
                'm' => $count * 30,
                default => $count,
            };
        }

        if (str_contains($normalized, 'fortnight')) {
            return 14;
        }

        return str_contains($normalized, 'long weekend') ? 4 : null;
    }

    private function extractDepartDate(string $normalized): string
    {
        [$departDate] = $this->extractExplicitDates($normalized);
        if ($departDate !== null) {
            return $departDate;
        }

        $today = CarbonImmutable::today();
        $nextFriday = $today->next(CarbonInterface::FRIDAY);

        if (preg_match('/\b(?:in|during|next)\s+('.self::MONTH_PATTERN.')\b/', $normalized, $match)) {
            $monthStart = CarbonImmutable::parse('first day of '.substr($match[1], 0, 3).' '.$today->year);
            if ($monthStart->endOfMonth()->lt($nextFriday)) {
                $monthStart = $monthStart->addYear();
            }

            return $monthStart->max($today)->subDay()->next(CarbonInterface::FRIDAY)->toDateString();
        }

        if (preg_match('/\bin\s+(a|\d{1,2}|one|two|three|four)\s+weeks?\b|\b(a|\d{1,2}|one|two|three|four)\s+weeks?\s+from\s+(?:now|today)\b/', $normalized, $match)) {
            $count = $match[1] !== '' ? $match[1] : $match[2];
            $weeks = ['a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4][$count] ?? (int) $count;

            return $today->addWeeks($weeks)->subDay()->next(CarbonInterface::FRIDAY)->toDateString();
        }

        if (str_contains($normalized, 'next weekend') && $today->dayOfWeekIso <= 4) {
            return $nextFriday->addWeek()->toDateString();
        }

        return $nextFriday->toDateString();
    }

    /**
     * Read calendar dates such as "2026-12-11", "Dec 11", "11 Dec to 18 Dec" and "Dec 11-18".
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function extractExplicitDates(string $normalized): array
    {
        $month = '(?:'.self::MONTH_PATTERN.')\.?';
        $day = '\d{1,2}(?:st|nd|rd|th)?(?![\d:]|[.,]\d|\s*(?:k|adults?|people|persons?|pax|passengers?|travell?ers?|kids?|child(?:ren)?|days?|nights?|weeks?|of\s+us|aed|usd|inr|gbp|eur|sar|qar|kwd|bhd|omr|dhs?|dirhams?|riyals?)\b)';
        $year = '(?:,?\s*20\d{2})?\b';
        $separator = '\s*(?:,\s*)?(?:-|–|—|to|until|till|through|returning(?:\s+on)?|return(?:\s+on)?|back(?:\s+on)?)\s*';
        $date = '(?:20\d{2}-\d{2}-\d{2}|\b'.$month.'\s*'.$day.$year.'|\b'.$day.'\s*(?:of\s+)?'.$month.$year.')';

        $departRaw = null;
        $returnRaw = null;
        if (preg_match('/('.$date.')'.$separator.'('.$date.')/u', $normalized, $match)) {
            [, $departRaw, $returnRaw] = $match;
        } elseif (preg_match('/\b('.$month.')\s*('.$day.')'.$separator.'('.$day.')('.$year.')/u', $normalized, $match)) {
            $departRaw = "{$match[1]} {$match[2]} {$match[4]}";
            $returnRaw = "{$match[1]} {$match[3]} {$match[4]}";
        } elseif (preg_match('/\b(\d{1,2}(?:st|nd|rd|th)?)'.$separator.'(\d{1,2}(?:st|nd|rd|th)?)\s*('.$month.$year.')/u', $normalized, $match)) {
            $departRaw = "{$match[1]} {$match[3]}";
            $returnRaw = "{$match[2]} {$match[3]}";
        } elseif (preg_match('/'.$date.'/u', $normalized, $match)) {
            $departRaw = $match[0];
        }

        $today = CarbonImmutable::today();
        $depart = $departRaw === null ? null : $this->resolveCalendarDate($departRaw, $today);
        $return = $returnRaw === null || $depart === null ? null : $this->resolveCalendarDate($returnRaw, $depart);

        return [$depart?->toDateString(), $return !== null && $return->gt($depart) ? $return->toDateString() : null];
    }

    private function resolveCalendarDate(string $raw, CarbonImmutable $notBefore): ?CarbonImmutable
    {
        if (preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', trim($raw), $iso)) {
            return checkdate((int) $iso[2], (int) $iso[3], (int) $iso[1]) ? CarbonImmutable::create((int) $iso[1], (int) $iso[2], (int) $iso[3]) : null;
        }

        if (! preg_match('/[a-z]{3,}/', preg_replace('/\d+(?:st|nd|rd|th)/', ' ', $raw) ?? $raw, $monthMatch)
            || ! preg_match('/(?<!\d)(\d{1,2})(?!\d)/', $raw, $dayMatch)) {
            return null;
        }
        $month = (int) (strpos('janfebmaraprmayjunjulaugsepoctnovdec', substr($monthMatch[0], 0, 3)) / 3) + 1;
        $hasYear = preg_match('/20\d{2}/', $raw, $yearMatch) === 1;
        $year = $hasYear ? (int) $yearMatch[0] : $notBefore->year;
        if (! $hasYear && sprintf('%02d%02d', $month, $dayMatch[1]) < $notBefore->format('md')) {
            $year++;
        }

        return checkdate($month, (int) $dayMatch[1], $year) ? CarbonImmutable::create($year, $month, (int) $dayMatch[1]) : null;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array{0: ?float, 1: string}
     */
    private function extractBudget(string $rawQuery, array $defaults, string $originIata): array
    {
        $defaultCurrency = strtoupper((string) ($defaults['budget_currency'] ?? config('travel.default_currency', 'AED')));
        $symbolMap = [
            '$' => 'USD',
            '₹' => 'INR',
            '£' => 'GBP',
            '€' => 'EUR',
            'DHS' => 'AED',
            'DH' => 'AED',
            'DIRHAMS' => 'AED',
            'DIRHAM' => 'AED',
        ];
        $resolveCurrency = static function (string $raw) use ($symbolMap, $originIata): string {
            $code = strtoupper(trim($raw));
            if (! preg_match('/RI[YA]{1,2}LS?$/', $code)) {
                return $symbolMap[$code] ?? $code;
            }

            return match (true) {
                str_starts_with($code, 'SAUDI') => 'SAR',
                str_starts_with($code, 'QATARI') => 'QAR',
                str_starts_with($code, 'OMANI') => 'OMR',
                $originIata === 'DOH' => 'QAR',
                in_array($originIata, ['MCT', 'SLL'], true) => 'OMR',
                default => 'SAR',
            };
        };

        if ($this->unsupportedCurrency($rawQuery) !== null) {
            return [null, $defaultCurrency];
        }

        // Reject explicit negative amounts like "-500 AED" or "$-500"
        $sanitized = preg_replace('/(?:^|(?<=[\s$₹£€]))-\s*\d[\d,]*(?:\.\d+)?k?\b/iu', ' ', $rawQuery) ?? $rawQuery;

        $parseScaledNumber = static function (string $num, ?string $suffix): float {
            $val = (float) str_replace(',', '', $num);
            if ($suffix !== null && strtolower($suffix) === 'k') {
                $val *= 1000;
            }

            return $val;
        };

        // Pattern 1: "1500 AED", "1.5k AED", "2500 dhs", "2000 dirhams", "300 USD", "500$"
        if (preg_match('/(?<!-)\b(\d[\d,]*(?:\.\d+)?)(k)?\s*(?:('.self::CURRENCY_PATTERN.')\b|(\$|₹|£|€))/iu', $sanitized, $match)) {
            $amount = $parseScaledNumber($match[1], $match[2] ?? null);
            $currency = $resolveCurrency(($match[3] ?? '') !== '' ? $match[3] : ($match[4] ?? ''));

            return [$amount > 0 ? $amount : null, $currency];
        }

        // Pattern 2: "$300", "AED 1500", "under $300", "around 2000", "budget of 1.5k"
        if (preg_match('/(?:under|below|max|around|approx(?:imately)?|budget(?:\s+of)?)\s*('.self::CURRENCY_PATTERN.'|\$|₹|£|€)?\s*(?<!-)(\d[\d,]*(?:\.\d+)?)(k)?\b/iu', $sanitized, $match)) {
            $currency = trim($match[1]) !== '' ? $resolveCurrency($match[1]) : $defaultCurrency;
            $amount = $parseScaledNumber($match[2], $match[3] ?? null);

            return [$amount > 0 ? $amount : null, $currency];
        }

        if (preg_match('/(\$|₹|£|€|\b(?:'.self::CURRENCY_PATTERN.'))\s*(?<!-)(\d[\d,]*(?:\.\d+)?)(k)?\b/iu', $sanitized, $match)) {
            $currency = $resolveCurrency($match[1]);
            $amount = $parseScaledNumber($match[2], $match[3] ?? null);

            return [$amount > 0 ? $amount : null, $currency];
        }

        $fallbackBudget = isset($defaults['budget_amount']) && is_numeric($defaults['budget_amount'])
            ? (float) $defaults['budget_amount']
            : null;

        return [$fallbackBudget, $defaultCurrency];
    }

    private function unsupportedCurrency(string $rawQuery): ?string
    {
        $codes = self::UNSUPPORTED_CURRENCY_PATTERN;

        return preg_match('/\d\s*k?\s*('.$codes.')\b|\b('.$codes.')\s*\d/i', $rawQuery, $match)
            ? strtoupper($match[1] !== '' ? $match[1] : $match[2])
            : null;
    }

    private function extractVisaPreference(string $normalized, string $default): string
    {
        if (preg_match('/\bvisa[\s-]?free\b/', $normalized)) {
            return 'visa_free';
        }
        if (preg_match('/\b(visa\s+on\s+arrival|voa)\b/', $normalized)) {
            return 'visa_on_arrival';
        }
        if (preg_match('/\be[\s-]?visa\b/', $normalized)) {
            return 'evisa';
        }

        return $default;
    }

    private function extractPassengers(string $normalized, int $default): int
    {
        $working = $normalized;
        $children = 0;

        $ageChildPattern = '/\b\d+\s*[-]?\s*(?:yrs?|years?|yo|y\/o|months?|mos?)(?:\s*[-]?\s*old)?\s*(?:child|kid|toddler|infant|baby)\b/i';
        if (preg_match_all($ageChildPattern, $working, $ageMatches) > 0) {
            $children += count($ageMatches[0]);
            $working = preg_replace($ageChildPattern, ' ', $working) ?? $working;
        }

        $countedChildPattern = '/\b(\d+)\s*(?:children|child|kids?|toddlers?|infants?|babies|baby)\b/i';
        if (preg_match_all($countedChildPattern, $working, $kidMatches) > 0) {
            foreach ($kidMatches[1] as $count) {
                $children += (int) $count;
            }
            $working = preg_replace($countedChildPattern, ' ', $working) ?? $working;
        }

        if (preg_match_all('/\b(?:and|with|\+|a|an)\s+(?:child|kid|toddler|infant|baby)\b/i', $working, $singleKidMatches) > 0) {
            $children += count($singleKidMatches[0]);
        }

        if (preg_match('/\b(\d+)\s*(?:adults?|passengers?|people|persons|travelers?|travellers?|pax)\b/i', $working, $match)) {
            return max(1, min(9, (int) $match[1] + $children));
        }

        if (preg_match('/\b(?:family|group)\s+of\s+(\d+)\b/i', $working, $match)) {
            return max(1, min(9, (int) $match[1]));
        }

        if (preg_match('/\b(?:me\s+and\s+(?:my\s+)?(?:wife|husband|partner|spouse|friend|fiance|girlfriend|boyfriend)|(?:my\s+)?(?:wife|husband|partner|spouse|friend)\s+and\s+(?:i|me)|(?:2|two)\s+of\s+us)\b/i', $working)) {
            return max(1, min(9, 2 + $children));
        }

        if (preg_match('/\b(?:3|three)\s+of\s+us\b/i', $working)) {
            return max(1, min(9, 3 + $children));
        }

        if (preg_match('/\b(?:4|four)\s+of\s+us\b/i', $working)) {
            return max(1, min(9, 4 + $children));
        }

        if (preg_match('/\bcouple\b/i', $working)) {
            return max(1, min(9, 2 + $children));
        }

        if ($children > 0) {
            return max(1, min(9, 1 + $children));
        }

        if (preg_match('/\bsolo\b/i', $working)) {
            return 1;
        }

        return $default;
    }

    private function extractGccResidency(string $normalized): bool
    {
        return $this->claimsDocument($normalized, $this->residencyEvidencePattern());
    }

    private function extractUsUkSchengen(string $normalized): bool
    {
        return $this->claimsDocument($normalized, '(?:(?:us|u\.s\.|usa|american|uk|british|schengen)\s+(?:(?:tourist|visitor|residence)\s+)?visas?|b1\/b2|(?:valid|have)\s+schengen)');
    }

    private function residencyEvidencePattern(): string
    {
        $region = '(?:uae|u\.a\.e\.?|gcc|united arab emirates|emirates|dubai|abu dhabi|sharjah|saudi(?:\s+arabia)?|ksa|qatari?|bahraini?|kuwaiti?|omani?)';
        $permit = 'residen(?:ts?|cy|ce)(?:\s+(?:permit|visa))?';

        return '(?:'.$region.'[\s-]+'.$permit
            .'|residents?\s+(?:of|in)\s+(?:the\s+)?'.$region
            .'|(?:live|living|based|work|working)\s+in\s+(?:the\s+)?'.$region.'\s+(?:on|with|and\s+have)\s+(?:an?\s+|my\s+)?(?:valid\s+)?residen(?:t|cy|ce)\s+(?:permit|visa)'
            .'|emirates\s+id|iqama|qatar\s+id|qid|golden\s+visa)';
    }

    /** Whether the traveler says they hold a document, as opposed to lacking it or having let it lapse. */
    private function claimsDocument(string $normalized, string $evidence): bool
    {
        $negation = '(?:not|no|non|never|without|expired|cancell?ed|need|(?:don|doesn|isn|aren|wasn)(?:\'|’)?t)';
        $filler = '(?:(?:a|an|the|my|any|been|have|hold|valid|active|current|currently|longer|yet)\s+){0,5}';
        $isNegated = preg_match('/\b'.$negation.'[\s-]+'.$filler.$evidence.'\b/i', $normalized);
        $isLapsed = preg_match('/\b'.$evidence.'\s+(?:(?:has|have|is|was|been|already)\s+){0,3}(?:expired|cancell?ed)\b/i', $normalized);

        return ! $isNegated && ! $isLapsed && preg_match('/\b'.$evidence.'\b/i', $normalized);
    }

    private function withoutResidencyAndCurrency(string $normalized): string
    {
        return preg_replace(
            ['/\b'.$this->residencyEvidencePattern().'\b/i', '/\b(?:saudi|qatari|omani|kuwaiti|bahraini)\s+(?:ri[ya]{1,2}ls?|dinars?)\b/i'],
            ' ',
            $normalized
        ) ?? $normalized;
    }

    private function extractVibe(string $normalized, ?string $default): ?string
    {
        if (preg_match('/\b(beach|island|resort|sea|snorkeling|diving)\b/i', $normalized)) {
            return 'beach';
        }
        if (preg_match('/\b(mountain|mountains|snow|hiking|alps|nature|cool\s+weather)\b/i', $normalized)) {
            return 'mountains';
        }
        if (preg_match('/\b(kid[\s-]?friendly|family|toddler|children|child|kids)\b/i', $normalized)) {
            return 'family';
        }
        if (preg_match('/\b(halal|islamic|muslim[\s-]?friendly|umrah|makkah|madinah)\b/i', $normalized)) {
            return 'halal';
        }
        if (preg_match('/\b(city\s+break|shopping|nightlife|food|culture)\b/i', $normalized)) {
            return 'city';
        }

        return $default;
    }
}
