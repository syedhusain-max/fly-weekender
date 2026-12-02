<?php

namespace App\Data;

readonly class SearchIntentDTO
{
    /**
     * @param  array<int, string>  $notes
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
        public ?int $promptTokens = null,
        public ?int $outputTokens = null,
        public array $notes = [],
        public ?string $targetCountry = null,
    ) {}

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
        ];
    }
}

