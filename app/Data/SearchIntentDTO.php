<?php

namespace App\Data;

readonly class SearchIntentDTO
{
    /**
     * @param  array<int, string>  $notes
     * @param  array<int, string>  $companionPassports
     */
    public function __construct(
        public string $originIata,
        public string $passportCountry,
        public string $departDate,
        public string $returnDate,
        public int $tripDays,
        public ?float $budgetAmount,
        public string $budgetCurrency,
        public string $visaPreference,
        public bool $directOnly,
        public int $passengers,
        public string $rawQuery,
        public string $parserUsed,
        public bool $hadFallback = false,
        ?int $promptTokens = null,
        ?int $outputTokens = null,
        public array $notes = [],
        public ?string $targetCountry = null,
        public bool $hasGccResidency = false,
        public bool $hasUsUkSchengenVisa = false,
        public array $companionPassports = [],
        public ?string $vibe = null,
        public ?string $targetIata = null,
    ) {
        $this->promptTokens = $promptTokens;
        $this->outputTokens = $outputTokens;
    }

    public ?int $promptTokens;

    public ?int $outputTokens;

    /**
     * @return array<int, string>
     */
    public function allPassports(): array
    {
        return array_values(array_unique(array_merge([$this->passportCountry], $this->companionPassports)));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'origin_iata' => $this->originIata,
            'passport_country' => $this->passportCountry,
            'depart_date' => $this->departDate,
            'return_date' => $this->returnDate,
            'trip_days' => $this->tripDays,
            'budget_amount' => $this->budgetAmount,
            'budget_currency' => $this->budgetCurrency,
            'visa_preference' => $this->visaPreference,
            'direct_only' => $this->directOnly,
            'passengers' => $this->passengers,
            'raw_query' => $this->rawQuery,
            'parser_used' => $this->parserUsed,
            'had_fallback' => $this->hadFallback,
            'prompt_tokens' => $this->promptTokens,
            'output_tokens' => $this->outputTokens,
            'notes' => $this->notes,
            'target_country' => $this->targetCountry,
            'has_gcc_residency' => $this->hasGccResidency,
            'has_us_uk_schengen' => $this->hasUsUkSchengenVisa,
            'companion_passports' => $this->companionPassports,
            'vibe' => $this->vibe,
            'target_iata' => $this->targetIata,
        ];
    }
}
