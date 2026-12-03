<?php

namespace App\Services\AI;

use App\Contracts\IntentParserInterface;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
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
        'london' => 'LHR',
        'delhi' => 'DEL',
        'doha' => 'DOH',
        'ldn' => 'LHR',
        'sg' => 'SIN',
    ];

    private const PASSPORT_ALIASES = [
        'united kingdom' => 'GB',
        'united states' => 'US',
        'south african' => 'ZA',
        'south africa' => 'ZA',
        'saudi arabia' => 'SA',
        'philippines' => 'PH',
        'philippine' => 'PH',
        'bangladeshi' => 'BD',
        'bangladesh' => 'BD',
        'sri lankan' => 'LK',
        'sri lanka' => 'LK',
        'pakistani' => 'PK',
        'pakistan' => 'PK',
        'filipino' => 'PH',
        'american' => 'US',
        'canadian' => 'CA',
        'egyptian' => 'EG',
        'jordanian' => 'JO',
        'lebanese' => 'LB',
        'nigerian' => 'NG',
        'british' => 'GB',
        'emirati' => 'AE',
        'kuwaiti' => 'KW',
        'nepali' => 'NP',
        'nepalese' => 'NP',
        'qatari' => 'QA',
        'indian' => 'IN',
        'india' => 'IN',
        'egypt' => 'EG',
        'jordan' => 'JO',
        'lebanon' => 'LB',
        'canada' => 'CA',
        'nepal' => 'NP',
        'saudi' => 'SA',
        'qatar' => 'QA',
        'kuwait' => 'KW',
        'nigeria' => 'NG',
        'pinoy' => 'PH',
        'paki' => 'PK',
        'brit' => 'GB',
        'uae' => 'AE',
        'usa' => 'US',
        'uk' => 'GB',
        'us' => 'US',
    ];

    private const ALLOWED_VIBES = ['beach', 'mountains', 'city', 'family', 'halal'];

    private const ALLOWED_CURRENCIES = ['AED', 'USD', 'INR', 'GBP', 'EUR'];

    private const ALLOWED_VISA_PREFS = ['any_eligible', 'visa_free', 'visa_on_arrival', 'evisa'];

    private const TARGET_COUNTRY_ALIASES = [
        'united kingdom' => 'GB',
        'united states' => 'US',
        'kuala lumpur' => 'MY',
        'ho chi minh' => 'VN',
        'switzerland' => 'CH',
        'azerbaijan' => 'AZ',
        'uzbekistan' => 'UZ',
        'kazakhstan' => 'KZ',
        'australia' => 'AU',
        'indonesia' => 'ID',
        'singapore' => 'SG',
        'sri lanka' => 'LK',
        'barcelona' => 'ES',
        'melbourne' => 'AU',
        'malaysia' => 'MY',
        'thailand' => 'TH',
        'maldives' => 'MV',
        'tashkent' => 'UZ',
        'istanbul' => 'TR',
        'new york' => 'US',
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
        'sydney' => 'AU',
        'jordan' => 'JO',
        'turkey' => 'TR',
        'france' => 'FR',
        'cyprus' => 'CY',
        'serbia' => 'RS',
        'muscat' => 'OM',
        'almaty' => 'KZ',
        'zurich' => 'CH',
        'prague' => 'CZ',
        'tirana' => 'AL',
        'belgrade' => 'RS',
        'larnaca' => 'CY',
        'london' => 'GB',
        'amman' => 'JO',
        'egypt' => 'EG',
        'cairo' => 'EG',
        'japan' => 'JP',
        'tokyo' => 'JP',
        'italy' => 'IT',
        'spain' => 'ES',
        'paris' => 'FR',
        'oman' => 'OM',
        'bali' => 'ID',
        'male' => 'MV',
        'baku' => 'AZ',
        'rome' => 'IT',
        'usa' => 'US',
        'uk' => 'GB',
    ];

    public function parse(string $rawQuery, array $defaults = []): SearchIntentDTO
    {
        $normalized = strtolower(trim($rawQuery));
        $notes = [];

        $originIata = $this->extractOriginIata($rawQuery, $normalized);
        if ($originIata === null) {
            $originIata = strtoupper((string) ($defaults['origin_iata'] ?? 'DXB'));
            $notes[] = "Origin defaulted to {$originIata}.";
        }

        $passportCountry = $this->extractPassport($normalized);
        if ($passportCountry === null) {
            $passportCountry = strtoupper((string) ($defaults['passport_country'] ?? 'IN'));
            $notes[] = "Passport defaulted to {$passportCountry}.";
        }

        $tripDays = $this->extractTripDays($normalized, (int) ($defaults['trip_days'] ?? 3));
        $departDate = $this->extractDepartDate($rawQuery, $normalized);
        [$budgetAmount, $budgetCurrency] = $this->extractBudget($rawQuery, $defaults);
        $visaPreference = $this->extractVisaPreference($normalized, (string) ($defaults['visa_preference'] ?? 'any_eligible'));
        $directOnly = (bool) preg_match('/\b(non[\s-]?stop|nonstop|direct)\b/i', $rawQuery);
        $passengers = $this->extractPassengers($normalized, (int) ($defaults['passengers'] ?? 1));
        $targetCountry = $this->extractTargetCountry($normalized, $defaults['target_country'] ?? null);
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
            $notes[] = 'Normalized invalid origin to ' . $originCandidate . '.';
        }
        if (! Airport::query()->where('iata', $originCandidate)->exists()) {
            $originCandidate = 'DXB';
            $notes[] = 'Unknown origin airport replaced with DXB.';
        }

        $passportCandidate = strtoupper(trim((string) ($candidate['passport_country'] ?? 'IN')));
        if (! preg_match('/^[A-Z]{2}$/', $passportCandidate)) {
            $passportCandidate = self::PASSPORT_ALIASES[strtolower($passportCandidate)] ?? 'IN';
        }

        $tripDays = max(1, min(30, (int) ($candidate['trip_days'] ?? 3)));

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
        $directOnly = (bool) ($candidate['direct_only'] ?? false);
        $targetCountry = $this->normalizeTargetCountry($candidate['target_country'] ?? null, $originCandidate);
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
        );
    }

    private function normalizeTargetCountry(mixed $rawTarget, string $originIata): ?string
    {
        if (! is_string($rawTarget) || trim($rawTarget) === '') {
            return null;
        }

        $clean = strtoupper(trim($rawTarget));
        if (! preg_match('/^[A-Z]{2}$/', $clean)) {
            $clean = self::TARGET_COUNTRY_ALIASES[strtolower(trim($rawTarget))] ?? '';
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

    private function extractTargetCountry(string $normalized, mixed $default): ?string
    {
        if (preg_match_all('/\b(?:go\s+to|fly\s+to|travel\s+to|trip\s+to|trips\s+to|visit|visiting|to|about)\s+(?:the\s+)?([a-z][a-z\s]{1,28})/i', $normalized, $matches)) {
            foreach ($matches[1] as $fragment) {
                $fragment = trim($fragment);
                foreach (self::TARGET_COUNTRY_ALIASES as $alias => $iso2) {
                    if (preg_match('/^' . preg_quote($alias, '/') . '\b/', $fragment)) {
                        return $iso2;
                    }
                }
            }
        }

        return is_string($default) && $default !== '' ? strtoupper($default) : null;
    }

    private function extractOriginIata(string $rawQuery, string $normalized): ?string
    {
        foreach (self::ORIGIN_ALIASES as $city => $iata) {
            if (preg_match('/\b' . preg_quote($city, '/') . '\b/', $normalized)) {
                return $iata;
            }
        }

        if (preg_match_all('/\b([A-Z]{3})\b/', $rawQuery, $matches)) {
            $known = Airport::query()->whereIn('iata', $matches[1])->pluck('iata')->all();
            if ($known !== []) {
                return $known[0];
            }
        }

        return null;
    }

    private function extractPassport(string $normalized): ?string
    {
        foreach (self::PASSPORT_ALIASES as $alias => $iso2) {
            if (preg_match('/\b' . preg_quote($alias, '/') . '\b/', $normalized)) {
                return $iso2;
            }
        }

        if (preg_match('/\bpassport\s+([a-z]{2})\b/i', $normalized, $match)) {
            return strtoupper($match[1]);
        }

        return null;
    }

    private function extractTripDays(string $normalized, int $default): int
    {
        if (preg_match('/\b(\d{1,3})\s*(?:days?|nights?)\b/', $normalized, $match)) {
            return max(1, min(30, (int) $match[1]));
        }

        if (str_contains($normalized, 'long weekend')) {
            return 4;
        }

        return $default;
    }

    private function extractDepartDate(string $rawQuery, string $normalized): string
    {
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $rawQuery, $match)) {
            return $match[1];
        }

        $today = CarbonImmutable::today();
        $nextFriday = $today->next(CarbonInterface::FRIDAY);

        if (str_contains($normalized, 'next weekend') && $today->dayOfWeekIso <= 4) {
            return $nextFriday->addWeek()->toDateString();
        }

        return $nextFriday->toDateString();
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array{0: ?float, 1: string}
     */
    private function extractBudget(string $rawQuery, array $defaults): array
    {
        $defaultCurrency = strtoupper((string) ($defaults['budget_currency'] ?? config('travel.default_currency', 'AED')));
        $symbolMap = ['$' => 'USD', '₹' => 'INR', '£' => 'GBP', '€' => 'EUR'];

        // Reject explicit negative amounts like "-500 AED" or "$-500"
        $sanitized = preg_replace('/(?:^|(?<=[\s$₹£€]))-\s*\d[\d,]*(?:\.\d+)?k?\b/iu', ' ', $rawQuery) ?? $rawQuery;

        $parseScaledNumber = static function (string $num, ?string $suffix): float {
            $val = (float) str_replace(',', '', $num);
            if ($suffix !== null && strtolower($suffix) === 'k') {
                $val *= 1000;
            }

            return $val;
        };

        // Pattern 1: "1500 AED", "1.5k AED", "300 USD", "500$", "350£", "700€"
        if (preg_match('/(?<!-)\b(\d[\d,]*(?:\.\d+)?)(k)?\s*(?:(aed|usd|inr|gbp|eur)\b|(\$|₹|£|€))/iu', $sanitized, $match)) {
            $amount = $parseScaledNumber($match[1], $match[2] ?? null);
            $rawCur = strtoupper(($match[3] ?? '') !== '' ? $match[3] : ($match[4] ?? ''));
            $currency = $symbolMap[$rawCur] ?? $rawCur;

            return [$amount > 0 ? $amount : null, $currency];
        }

        // Pattern 2: "$300", "AED 1500", "under $300", "budget 1.5k"
        if (preg_match('/(?:under|below|max|budget(?:\s+of)?)\s*(aed|usd|inr|gbp|eur|\$|₹|£|€)?\s*(?<!-)(\d[\d,]*(?:\.\d+)?)(k)?\b/iu', $sanitized, $match)) {
            $rawCur = strtoupper(trim($match[1]));
            $currency = $rawCur !== '' ? ($symbolMap[$rawCur] ?? $rawCur) : $defaultCurrency;
            $amount = $parseScaledNumber($match[2], $match[3] ?? null);

            return [$amount > 0 ? $amount : null, $currency];
        }

        if (preg_match('/(\$|₹|£|€|aed|usd|inr|gbp|eur)\s*(?<!-)(\d[\d,]*(?:\.\d+)?)(k)?\b/iu', $sanitized, $match)) {
            $rawCur = strtoupper($match[1]);
            $currency = $symbolMap[$rawCur] ?? $rawCur;
            $amount = $parseScaledNumber($match[2], $match[3] ?? null);

            return [$amount > 0 ? $amount : null, $currency];
        }

        $fallbackBudget = isset($defaults['budget_amount']) && is_numeric($defaults['budget_amount'])
            ? (float) $defaults['budget_amount']
            : null;

        return [$fallbackBudget, $defaultCurrency];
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

        // Age-qualified singular child (e.g. "2yrs child", "3 year old toddler", "18 months baby") counts as 1 child, not N.
        $ageChildPattern = '/\b\d+\s*[-]?\s*(?:yrs?|years?|yo|y\/o|months?|mos?)(?:\s*[-]?\s*old)?\s*(?:child|kid|toddler|infant|baby)\b/i';
        if (preg_match_all($ageChildPattern, $working, $ageMatches) > 0) {
            $children += count($ageMatches[0]);
            $working = preg_replace($ageChildPattern, ' ', $working) ?? $working;
        }

        // Explicitly counted children (e.g. "2 kids", "1 child", "2 infants")
        $countedChildPattern = '/\b(\d+)\s*(?:children|child|kids?|toddlers?|infants?|babies|baby)\b/i';
        if (preg_match_all($countedChildPattern, $working, $kidMatches) > 0) {
            foreach ($kidMatches[1] as $count) {
                $children += (int) $count;
            }
            $working = preg_replace($countedChildPattern, ' ', $working) ?? $working;
        }

        // Uncounted singular child (e.g. "and a child", "with baby")
        if (preg_match_all('/\b(?:and|with|\+|a|an)\s+(?:child|kid|toddler|infant|baby)\b/i', $working, $singleKidMatches) > 0) {
            $children += count($singleKidMatches[0]);
        }

        if (preg_match('/\b(\d+)\s*(?:adults?|passengers?|people|persons|travelers?|travellers?|pax)\b/i', $working, $match)) {
            return max(1, min(9, (int) $match[1] + $children));
        }

        if (preg_match('/\b(?:family|group)\s+of\s+(\d+)\b/i', $working, $match)) {
            return max(1, min(9, (int) $match[1]));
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
        return (bool) preg_match('/\b(uae\s+residen\w*|gcc\s+residen\w*|emirates\s+id|iqama|qatar\s+id|qid|golden\s+visa|dubai\s+residen\w*)\b/i', $normalized);
    }

    private function extractUsUkSchengen(string $normalized): bool
    {
        return (bool) preg_match('/\b(us\s+visa|usa\s+visa|b1\/b2|uk\s+visa|schengen\s+visa|valid\s+schengen|have\s+schengen)\b/i', $normalized);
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
        if (preg_match('/\b(halal|islamic|muslim[\s-]?friendly)\b/i', $normalized)) {
            return 'halal';
        }
        if (preg_match('/\b(city\s+break|shopping|nightlife|food|culture)\b/i', $normalized)) {
            return 'city';
        }

        return $default;
    }
}

