<?php

namespace App\Services\Visa;

use App\Data\SearchIntentDTO;
use App\Models\Airport;
use App\Models\VisaRule;
use App\Support\WorldGeo;

class VisaEligibilityService
{
    /**
     * Curated deterministic unlocks for holders of a valid UAE / GCC Residency Permit (6+ months validity).
     *
     * @var array<string, array{country: string, status: string, max_stay: int, notes: string, source_url: string}>
     */
    private const GCC_RESIDENCY_UNLOCKS = [
        'TBS' => [
            'country' => 'GE',
            'status' => VisaRule::STATUS_VISA_FREE,
            'max_stay' => 90,
            'notes' => 'With GCC residency: Valid UAE/GCC residence visa holders enjoy visa-free entry to Georgia (up to 90 days; carry physical/digital residency & hotel/return ticket).',
            'source_url' => 'https://www.geoconsul.gov.ge/',
        ],
        'EVN' => [
            'country' => 'AM',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 21,
            'notes' => 'Armenia eVisa. A time-limited visa exemption may apply if your GCC residence permit is valid for at least 6 more months.',
            'source_url' => 'https://evisa.mfa.am/',
        ],
        'GYD' => [
            'country' => 'AZ',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 30,
            'notes' => 'UAE residents who meet the validity rules can get a visa at Baku Airport.',
            'source_url' => 'https://evisa.gov.az/en/',
        ],
        'MCT' => [
            'country' => 'OM',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 14,
            'notes' => 'Oman entry for GCC residents depends on the profession on your residence permit.',
            'source_url' => 'https://evisa.rop.gov.om/',
        ],
        'BAH' => [
            'country' => 'BH',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 14,
            'notes' => 'GCC residents can apply online for a two-week Bahrain eVisa before travel.',
            'source_url' => 'https://www.evisa.gov.bh/',
        ],
        'AMM' => [
            'country' => 'JO',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 30,
            'notes' => 'With GCC residency: GCC residents qualify for Visa on Arrival at Queen Alia Airport (Jordan Pass waives fee for 3+ nights).',
            'source_url' => 'https://international.visitjordan.com/',
        ],
        'TAS' => [
            'country' => 'UZ',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 30,
            'notes' => 'With GCC residency: Fast-track Uzbekistan eVisa or UAE-resident visa-free entry (verify current UAE resident 30-day rule).',
            'source_url' => 'https://e-visa.gov.uz/',
        ],
        'MLE' => [
            'country' => 'MV',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 30,
            'notes' => 'Free 30-day Visa on Arrival for all nationalities with confirmed hotel booking & IMUGA declaration.',
            'source_url' => 'https://immigration.gov.mv/',
        ],
        'JED' => [
            'country' => 'SA',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 90,
            'notes' => 'With GCC residency: Valid UAE/GCC residents (3+ months validity) qualify for the online Saudi Tourist eVisa (also valid for Umrah outside Hajj) at ksavisa.sa.',
            'source_url' => 'https://ksavisa.sa/',
        ],
        'RUH' => [
            'country' => 'SA',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 90,
            'notes' => 'With GCC residency: Valid UAE/GCC residents (3+ months validity) qualify for the online Saudi Tourist eVisa at ksavisa.sa.',
            'source_url' => 'https://ksavisa.sa/',
        ],
        'DOH' => [
            'country' => 'QA',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 30,
            'notes' => 'With GCC residency: GCC residents qualify for 30-day Qatar Hayya / resident Visa on Arrival.',
            'source_url' => 'https://hayya.qa/',
        ],
    ];

    /**
     * Curated deterministic unlocks for holders of a valid US, UK, or Schengen Visa.
     *
     * @var array<string, array{country: string, status: string, max_stay: int, notes: string, source_url: string}>
     */
    private const US_UK_SCHENGEN_UNLOCKS = [
        'IST' => [
            'country' => 'TR',
            'status' => VisaRule::STATUS_EVISA,
            'max_stay' => 30,
            'notes' => 'With a US/UK/Schengen visa: Eligible for instant online Turkey eVisa (~$43) instead of embassy sticker visa.',
            'source_url' => 'https://www.evisa.gov.tr/',
        ],
        'TBS' => [
            'country' => 'GE',
            'status' => VisaRule::STATUS_VISA_FREE,
            'max_stay' => 90,
            'notes' => 'With a US/UK/Schengen visa: Valid US/UK/Schengen visa holders enter Georgia visa-free up to 90 days in any 180-day period.',
            'source_url' => 'https://www.geoconsul.gov.ge/',
        ],
        'TIA' => [
            'country' => 'AL',
            'status' => VisaRule::STATUS_VISA_FREE,
            'max_stay' => 90,
            'notes' => 'With a US/UK/Schengen visa: Holders of a valid multi-entry used US/UK/Schengen visa enter Albania visa-free.',
            'source_url' => 'https://e-visa.al/',
        ],
        'BEG' => [
            'country' => 'RS',
            'status' => VisaRule::STATUS_VISA_FREE,
            'max_stay' => 90,
            'notes' => 'With a US/UK/Schengen visa: Valid US/UK/Schengen visa holders enter Serbia visa-free up to 90 days.',
            'source_url' => 'https://www.mfa.gov.rs/',
        ],
        'AMM' => [
            'country' => 'JO',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 30,
            'notes' => 'With a US/UK/Schengen visa: Eligible for Visa on Arrival in Jordan with valid US/UK/Schengen visa.',
            'source_url' => 'https://international.visitjordan.com/',
        ],
        'EVN' => [
            'country' => 'AM',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 21,
            'notes' => 'With a US/UK/Schengen visa: Eligible for Armenia Visa on Arrival or simplified eVisa.',
            'source_url' => 'https://evisa.mfa.am/',
        ],
        'JED' => [
            'country' => 'SA',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 90,
            'notes' => 'With a US/UK/Schengen visa: Holders of a valid used US, UK, or Schengen visa qualify for Saudi Visa on Arrival or online eVisa.',
            'source_url' => 'https://ksavisa.sa/',
        ],
        'RUH' => [
            'country' => 'SA',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 90,
            'notes' => 'With a US/UK/Schengen visa: Holders of a valid used US, UK, or Schengen visa qualify for Saudi Visa on Arrival or online eVisa.',
            'source_url' => 'https://ksavisa.sa/',
        ],
        'DXB' => [
            'country' => 'AE',
            'status' => VisaRule::STATUS_VISA_ON_ARRIVAL,
            'max_stay' => 14,
            'notes' => 'With a US/UK/Schengen visa: Indian nationals with a valid US, UK, or Schengen residence/tourist visa (6+ months) qualify for a 14-day UAE Visa on Arrival.',
            'source_url' => 'https://u.ae/',
        ],
    ];

    /**
     * Deterministically resolve eligible destinations from curated SQL visa rules + optional residency/held-visa unlocks.
     *
     * @return array{eligible_iatas: array<int, string>, rules_by_iata: array<string, array<string, mixed>>}
     */
    public function eligibleDestinations(
        string $originIata,
        string $passportCountry,
        string $visaPreference = 'any_eligible',
        bool $hasGccResidency = false,
        bool $hasUsUkSchengenVisa = false,
        ?SearchIntentDTO $trip = null,
    ): array {
        $originUpper = strtoupper($originIata);
        $passportUpper = strtoupper($passportCountry);
        $originAirport = Airport::query()->where('iata', $originUpper)->first();
        $originCountry = $originAirport?->country_code;

        $statuses = $this->allowedStatuses($visaPreference);

        // Fetch ALL curated rules for this passport first so residency/visa unlocks can upgrade a visa_required or eVisa rule cleanly
        $allDbRules = VisaRule::query()
            ->where('source_url', '!=', 'https://www.passportindex.org/')
            ->where('passport_country', $passportUpper)
            ->where('destination_iata', '!=', $originUpper)
            ->when($originCountry !== null, fn ($q) => $q->where('destination_country', '!=', $originCountry))
            ->get();

        $mergedByIata = [];

        foreach ($allDbRules as $rule) {
            $iata = strtoupper($rule->destination_iata);
            $mergedByIata[$iata] = [
                'country' => $rule->destination_country,
                'status' => $rule->status,
                'max_stay_days' => $rule->max_stay_days,
                'official_fee_amount' => $rule->official_fee_amount,
                'official_fee_currency' => $rule->official_fee_currency,
                'fee_source_url' => $rule->fee_source_url,
                'fee_verified_at' => $rule->fee_verified_at?->toDateString(),
                'notes' => $rule->notes,
                'source_url' => $rule->source_url,
                'verified_at' => $rule->verified_at?->toDateString(),
                'unlocked_by' => null,
            ];
        }

        if ($hasGccResidency) {
            $coveredCountries = $allDbRules->pluck('destination_country')->all();
            $gccRules = array_filter(self::GCC_RESIDENCY_UNLOCKS, static fn (array $entry): bool => $entry['country'] === 'SA' || in_array($entry['country'], $coveredCountries, true));
            $this->applyUnlockSet($mergedByIata, $gccRules, 'gcc_residency', $originUpper, $originCountry);
        }

        if ($hasUsUkSchengenVisa) {
            $this->applyUnlockSet($mergedByIata, self::US_UK_SCHENGEN_UNLOCKS, 'us_uk_schengen', $originUpper, $originCountry);
        }

        $eligibleIatas = [];
        $rulesByIata = [];

        foreach ($mergedByIata as $iata => $entry) {
            $entry = $this->applyEntryConditions($entry, $passportUpper, $entry['country'], $trip);
            if (! in_array($entry['status'], $statuses, true)) {
                continue;
            }
            $eligibleIatas[] = $iata;
            $rulesByIata[$iata] = $entry;
        }

        return [
            'eligible_iatas' => array_values(array_unique($eligibleIatas)),
            'rules_by_iata' => $rulesByIata,
        ];
    }

    /**
     * Compute the exact intersection of eligible destinations across a multi-passport group.
     *
     * @param  array<int, string>  $passports
     * @return array{
     *     eligible_iatas: array<int, string>,
     *     rules_by_iata: array<string, array<string, mixed>>,
     *     group_breakdown_by_iata: array<string, array<string, array<string, mixed>>>
     * }
     */
    public function eligibleDestinationsForGroup(
        string $originIata,
        array $passports,
        string $visaPreference = 'any_eligible',
        bool $hasGccResidency = false,
        bool $hasUsUkSchengenVisa = false,
        ?SearchIntentDTO $trip = null,
    ): array {
        $uniquePassports = array_values(array_unique(array_map('strtoupper', array_filter($passports))));
        if ($uniquePassports === []) {
            return ['eligible_iatas' => [], 'rules_by_iata' => [], 'group_breakdown_by_iata' => []];
        }

        if (count($uniquePassports) === 1) {
            $single = $this->eligibleDestinations($originIata, $uniquePassports[0], $visaPreference, $hasGccResidency, $hasUsUkSchengenVisa, $trip);

            return [
                'eligible_iatas' => $single['eligible_iatas'],
                'rules_by_iata' => $single['rules_by_iata'],
                'group_breakdown_by_iata' => [],
            ];
        }

        $perPassport = [];
        foreach ($uniquePassports as $passport) {
            $perPassport[$passport] = $this->eligibleDestinations($originIata, $passport, $visaPreference, $hasGccResidency, $hasUsUkSchengenVisa, $trip);
        }

        $commonIatas = $perPassport[$uniquePassports[0]]['eligible_iatas'];
        for ($i = 1, $n = count($uniquePassports); $i < $n; $i++) {
            $commonIatas = array_values(array_intersect($commonIatas, $perPassport[$uniquePassports[$i]]['eligible_iatas']));
        }

        $primaryPassport = $uniquePassports[0];
        $rulesByIata = [];
        $groupBreakdownByIata = [];

        foreach ($commonIatas as $iata) {
            $rulesByIata[$iata] = $perPassport[$primaryPassport]['rules_by_iata'][$iata];
            foreach ($uniquePassports as $passport) {
                $groupBreakdownByIata[$iata][$passport] = $perPassport[$passport]['rules_by_iata'][$iata];
            }
        }

        return [
            'eligible_iatas' => $commonIatas,
            'rules_by_iata' => $rulesByIata,
            'group_breakdown_by_iata' => $groupBreakdownByIata,
        ];
    }

    /**
     * Deterministically check visa eligibility for a specific target country.
     *
     * @return array<string, mixed>
     */
    public function checkTargetCountry(
        string $passportCountry,
        string $targetCountry,
        bool $hasGccResidency = false,
        bool $hasUsUkSchengenVisa = false,
        ?string $preferredIata = null,
        ?SearchIntentDTO $trip = null,
    ): array {
        $passport = strtoupper($passportCountry);
        $target = strtoupper($targetCountry);
        $preferredUpper = $preferredIata !== null && $preferredIata !== '' ? strtoupper($preferredIata) : null;

        if ($passport === $target) {
            $homeAirport = null;
            if ($preferredUpper !== null) {
                $homeAirport = Airport::query()
                    ->where('iata', $preferredUpper)
                    ->where('country_code', $target)
                    ->first();
            }
            if ($homeAirport === null) {
                $homeAirport = Airport::query()->where('country_code', $target)->first();
            }
            $homeCountryName = $homeAirport?->country_name ?? $target;

            return [
                'country_code' => $target,
                'country_name' => $homeCountryName,
                'destination_iata' => $homeAirport?->iata,
                'destination_city' => $homeAirport?->city,
                'known' => true,
                'eligible' => true,
                'status' => VisaRule::STATUS_VISA_FREE,
                'max_stay_days' => null,
                'notes' => "Home-country citizen entry — {$passport} passport holders enter {$homeCountryName} without a visa using a valid passport.",
                'source_url' => null,
                'verified_at' => null,
                'unlocked_by' => 'citizenship',
                'conditions' => [],
                'can_unlock_with_gcc' => false,
                'can_unlock_with_visa' => false,
            ];
        }

        $rule = VisaRule::query()
            ->where('source_url', '!=', 'https://www.passportindex.org/')
            ->where('passport_country', $passport)
            ->where('destination_country', $target)
            ->first();

        $airport = null;
        $preferredUpper ??= $rule?->destination_iata ?? WorldGeo::primaryIata($target);
        if ($preferredUpper !== null) {
            $airport = Airport::query()
                ->where('iata', $preferredUpper)
                ->where('country_code', $target)
                ->first();
        }
        if ($airport === null) {
            $airport = $rule !== null
                ? Airport::query()->where('iata', strtoupper($rule->destination_iata))->first()
                : Airport::query()->where('country_code', $target)->first();
        }

        $status = $rule?->status ?? 'unknown';
        $maxStay = $rule?->max_stay_days;
        $notes = $rule?->notes;
        $sourceUrl = $rule?->source_url;
        $verifiedAt = $rule?->verified_at?->toDateString();
        $unlockedBy = null;
        $destIata = $airport?->iata ?? $rule?->destination_iata;

        $canUnlockWithGcc = false;
        $canUnlockWithVisa = false;

        if ($destIata !== null) {
            $iataUpper = strtoupper($destIata);
            $gccUnlock = $target === 'SA' ? self::GCC_RESIDENCY_UNLOCKS['JED']
                : ($rule !== null ? (self::GCC_RESIDENCY_UNLOCKS[$iataUpper] ?? null) : null);
            if ($hasGccResidency && $gccUnlock !== null) {
                $unlock = $gccUnlock;
                if ($this->statusRank($unlock['status']) > $this->statusRank($status)) {
                    $status = $unlock['status'];
                    $maxStay = $unlock['max_stay'];
                    $notes = $unlock['notes'];
                    $sourceUrl = $unlock['source_url'];
                    $verifiedAt = null;
                    $unlockedBy = 'gcc_residency';
                }
            }

            if ($hasUsUkSchengenVisa && isset(self::US_UK_SCHENGEN_UNLOCKS[$iataUpper])) {
                $unlock = self::US_UK_SCHENGEN_UNLOCKS[$iataUpper];
                if ($this->statusRank($unlock['status']) > $this->statusRank($status)) {
                    $status = $unlock['status'];
                    $maxStay = $unlock['max_stay'];
                    $notes = $unlock['notes'];
                    $sourceUrl = $unlock['source_url'];
                    $verifiedAt = null;
                    $unlockedBy = 'us_uk_schengen';
                }
            }

            if (! $hasGccResidency && $gccUnlock !== null) {
                $canUnlockWithGcc = $this->statusRank($gccUnlock['status']) > $this->statusRank($status);
            }
            if (! $hasUsUkSchengenVisa && isset(self::US_UK_SCHENGEN_UNLOCKS[$iataUpper])) {
                $canUnlockWithVisa = $this->statusRank(self::US_UK_SCHENGEN_UNLOCKS[$iataUpper]['status']) > $this->statusRank($status);
            }
        }

        $conditioned = $this->applyEntryConditions(
            ['status' => $status, 'max_stay_days' => $maxStay, 'notes' => $notes, 'unlocked_by' => $unlockedBy],
            $passport,
            $target,
            $trip,
        );
        $status = $conditioned['status'];
        $notes = $conditioned['notes'];

        $eligible = in_array($status, [
            VisaRule::STATUS_VISA_FREE,
            VisaRule::STATUS_VISA_ON_ARRIVAL,
            VisaRule::STATUS_EVISA,
        ], true);

        return [
            'country_code' => $target,
            'country_name' => $airport?->country_name ?? WorldGeo::country($target)['name'] ?? $target,
            'destination_iata' => $destIata,
            'destination_city' => $airport?->city,
            'known' => $status !== 'unknown',
            'eligible' => $eligible,
            'status' => $status,
            'max_stay_days' => $maxStay,
            'notes' => $notes,
            'source_url' => $sourceUrl,
            'verified_at' => $verifiedAt,
            'unlocked_by' => $unlockedBy,
            'conditions' => $conditioned['conditions'],
            'can_unlock_with_gcc' => $canUnlockWithGcc,
            'can_unlock_with_visa' => $canUnlockWithVisa,
        ];
    }

    /**
     * Attach the conditions a search cannot check, and withdraw rules that do not cover this trip.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function applyEntryConditions(array $entry, string $passport, string $country, ?SearchIntentDTO $trip): array
    {
        $passportRule = (array) config("entry_conditions.passports.{$passport}.{$country}", []);
        $entry['conditions'] = $passportRule['conditions'] ?? [];

        $unlockedBy = $entry['unlocked_by'] ?? null;
        if ($unlockedBy !== null) {
            $entry['conditions'] = config("entry_conditions.{$unlockedBy}.{$country}")
                ?? config("entry_conditions.{$unlockedBy}.default", []);
        }

        if ($trip === null || in_array($entry['status'], [VisaRule::STATUS_VISA_REQUIRED, 'unknown'], true)) {
            return $entry;
        }

        $validUntil = $passportRule['valid_until'] ?? null;
        if ($validUntil !== null && $trip->returnDate > $validUntil) {
            $entry['status'] = 'unknown';
            $entry['notes'] = "The current entry rule is only confirmed through {$validUntil}. Your trip ends after that.";
        } elseif (($entry['max_stay_days'] ?? null) !== null && $trip->tripDays > $entry['max_stay_days']) {
            $entry['status'] = 'unknown';
            $entry['notes'] = "The entry rule we have allows up to {$entry['max_stay_days']} days. Your trip is {$trip->tripDays} days.";
        }

        return $entry;
    }

    /**
     * @param  array<string, array<string, mixed>>  $mergedByIata
     * @param  array<string, array{country: string, status: string, max_stay: int, notes: string, source_url: string}>  $unlockSet
     */
    private function applyUnlockSet(
        array &$mergedByIata,
        array $unlockSet,
        string $unlockTag,
        string $originUpper,
        ?string $originCountry,
    ): void {
        foreach ($unlockSet as $iata => $unlock) {
            if ($iata === $originUpper) {
                continue;
            }
            if ($originCountry !== null && $unlock['country'] === $originCountry) {
                continue;
            }

            $existing = $mergedByIata[$iata] ?? null;
            $existingStatus = $existing['status'] ?? 'unknown';

            // Only upgrade if the unlock offers strictly better access than the base passport rule
            if ($this->statusRank($unlock['status']) > $this->statusRank($existingStatus)) {
                $mergedByIata[$iata] = [
                    'country' => $unlock['country'],
                    'status' => $unlock['status'],
                    'max_stay_days' => $unlock['max_stay'],
                    'notes' => $unlock['notes'],
                    'source_url' => $unlock['source_url'],
                    'verified_at' => null,
                    'unlocked_by' => $unlockTag,
                ];
            }
        }
    }

    public function isVisaStatusAllowedByPreference(string $status, string $visaPreference): bool
    {
        return in_array($status, $this->allowedStatuses($visaPreference), true);
    }

    /**
     * @return array<int, string>
     */
    private function allowedStatuses(string $visaPreference): array
    {
        return match ($visaPreference) {
            'visa_free' => [VisaRule::STATUS_VISA_FREE],
            'visa_on_arrival' => [VisaRule::STATUS_VISA_ON_ARRIVAL],
            'evisa' => [VisaRule::STATUS_EVISA],
            default => [
                VisaRule::STATUS_VISA_FREE,
                VisaRule::STATUS_VISA_ON_ARRIVAL,
                VisaRule::STATUS_EVISA,
            ],
        };
    }

    private function statusRank(string $status): int
    {
        return match ($status) {
            VisaRule::STATUS_VISA_FREE => 4,
            VisaRule::STATUS_VISA_ON_ARRIVAL => 3,
            VisaRule::STATUS_EVISA => 2,
            VisaRule::STATUS_VISA_REQUIRED => 1,
            default => 0,
        };
    }
}
