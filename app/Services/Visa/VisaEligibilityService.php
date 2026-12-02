<?php

namespace App\Services\Visa;

use App\Models\Airport;
use App\Models\VisaRule;

class VisaEligibilityService
{
    /**
     * Deterministically resolve eligible destinations from curated SQL visa rules.
     *
     * @return array{eligible_iatas: array<int, string>, rules_by_iata: array<string, array<string, mixed>>}
     */
    public function eligibleDestinations(string $originIata, string $passportCountry, string $visaPreference = 'any_eligible'): array
    {
        $originAirport = Airport::query()->where('iata', strtoupper($originIata))->first();
        $originCountry = $originAirport?->country_code;

        $statuses = match ($visaPreference) {
            'visa_free' => [VisaRule::STATUS_VISA_FREE],
            'visa_on_arrival' => [VisaRule::STATUS_VISA_ON_ARRIVAL],
            'evisa' => [VisaRule::STATUS_EVISA],
            default => [
                VisaRule::STATUS_VISA_FREE,
                VisaRule::STATUS_VISA_ON_ARRIVAL,
                VisaRule::STATUS_EVISA,
            ],
        };

        $rules = VisaRule::query()
            ->where('passport_country', strtoupper($passportCountry))
            ->whereIn('status', $statuses)
            ->where('destination_iata', '!=', strtoupper($originIata))
            ->when($originCountry !== null, fn ($q) => $q->where('destination_country', '!=', $originCountry))
            ->get();

        $eligibleIatas = [];
        $rulesByIata = [];

        foreach ($rules as $rule) {
            $iata = strtoupper($rule->destination_iata);
            $eligibleIatas[] = $iata;
            $rulesByIata[$iata] = [
                'status' => $rule->status,
                'max_stay_days' => $rule->max_stay_days,
                'notes' => $rule->notes,
                'source_url' => $rule->source_url,
                'verified_at' => $rule->verified_at?->toDateString(),
            ];
        }

        return [
            'eligible_iatas' => array_values(array_unique($eligibleIatas)),
            'rules_by_iata' => $rulesByIata,
        ];
    }

    /**
     * Deterministically check visa eligibility for a specific target country.
     *
     * @return array<string, mixed>
     */
    public function checkTargetCountry(string $passportCountry, string $targetCountry): array
    {
        $passport = strtoupper($passportCountry);
        $target = strtoupper($targetCountry);

        $rule = VisaRule::query()
            ->where('passport_country', $passport)
            ->where('destination_country', $target)
            ->first();

        $airport = $rule !== null
            ? Airport::query()->where('iata', strtoupper($rule->destination_iata))->first()
            : Airport::query()->where('country_code', $target)->first();

        $eligible = $rule !== null && in_array($rule->status, [
            VisaRule::STATUS_VISA_FREE,
            VisaRule::STATUS_VISA_ON_ARRIVAL,
            VisaRule::STATUS_EVISA,
        ], true);

        return [
            'country_code' => $target,
            'country_name' => $airport?->country_name ?? $target,
            'destination_iata' => $rule?->destination_iata ?? $airport?->iata,
            'destination_city' => $airport?->city,
            'known' => $rule !== null,
            'eligible' => $eligible,
            'status' => $rule?->status ?? 'unknown',
            'max_stay_days' => $rule?->max_stay_days,
            'notes' => $rule?->notes,
            'source_url' => $rule?->source_url,
            'verified_at' => $rule?->verified_at?->toDateString(),
        ];
    }
}

