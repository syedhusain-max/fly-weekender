<?php

namespace App\Services\Eval;

use App\Contracts\IntentParserInterface;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use App\Services\Visa\VisaEligibilityService;
use Carbon\CarbonImmutable;

class SearchIntentEvaluator
{
    private const ALLOWED_CURRENCIES = ['AED', 'USD', 'INR', 'GBP', 'EUR'];

    private const ALLOWED_VISA_PREFS = ['any_eligible', 'visa_free', 'visa_on_arrival', 'evisa'];

    public function __construct(
        private readonly VisaEligibilityService $visaEligibility,
    ) {}

    /**
     * Evaluate an intent parser against the curated messy eval dataset.
     *
     * @return array{
     *     total: int,
     *     passed: int,
     *     failed: int,
     *     pass_rate: float,
     *     avg_latency_ms: int,
     *     total_prompt_tokens: int,
     *     total_output_tokens: int,
     *     failures: array<int, array{id: string, category: string, query: string, reasons: array<int, string>}>
     * }
     */
    public function evaluate(
        IntentParserInterface $parser,
        int $limit = 40,
        int $delayMs = 0,
        bool $requireLiveParser = false,
    ): array {
        $path = database_path('evals/search_intent_evals.json');
        $cases = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $cases = array_slice($cases, 0, max(1, $limit));

        $previousCacheSetting = (bool) config('travel.gemini.cache_parses', true);
        config()->set('travel.gemini.cache_parses', false);

        $passed = 0;
        $failures = [];
        $totalLatencyMs = 0;
        $totalPromptTokens = 0;
        $totalOutputTokens = 0;

        try {
            foreach ($cases as $index => $case) {
                if ($index > 0 && $delayMs > 0) {
                    usleep($delayMs * 1000);
                }

                $startedAt = microtime(true);
                $intent = $parser->parse((string) $case['query']);
                $elapsedMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));

                $totalLatencyMs += $elapsedMs;
                $totalPromptTokens += (int) ($intent->promptTokens ?? 0);
                $totalOutputTokens += (int) ($intent->outputTokens ?? 0);

                $reasons = $this->validateCase($case, $intent, $requireLiveParser);
                if ($reasons === []) {
                    $passed++;
                } else {
                    $failures[] = [
                        'id' => (string) $case['id'],
                        'category' => (string) $case['category'],
                        'query' => (string) $case['query'],
                        'reasons' => $reasons,
                    ];
                }
            }
        } finally {
            config()->set('travel.gemini.cache_parses', $previousCacheSetting);
        }

        $total = count($cases);
        $failed = $total - $passed;
        $passRate = $total > 0 ? round(($passed / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'passed' => $passed,
            'failed' => $failed,
            'pass_rate' => $passRate,
            'avg_latency_ms' => $total > 0 ? (int) round($totalLatencyMs / $total) : 0,
            'total_prompt_tokens' => $totalPromptTokens,
            'total_output_tokens' => $totalOutputTokens,
            'failures' => $failures,
        ];
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<int, string>
     */
    private function validateCase(array $case, SearchIntentDTO $intent, bool $requireLiveParser): array
    {
        $reasons = [];

        if ($requireLiveParser && ($intent->hadFallback || $intent->parserUsed !== 'gemini')) {
            $reasons[] = "Expected live gemini parser without fallback, got {$intent->parserUsed} (fallback=" . ($intent->hadFallback ? 'true' : 'false') . ')';
        }

        // Universal deterministic schema & bounds invariants
        if (! Airport::query()->where('iata', $intent->originIata)->exists()) {
            $reasons[] = "Invalid origin_iata {$intent->originIata}";
        }
        if (! preg_match('/^[A-Z]{2}$/', $intent->passportCountry)) {
            $reasons[] = "Invalid passport_country {$intent->passportCountry}";
        }
        if ($intent->tripDays < 1 || $intent->tripDays > 30) {
            $reasons[] = "trip_days out of bounds: {$intent->tripDays}";
        }
        if ($intent->passengers < 1 || $intent->passengers > 9) {
            $reasons[] = "passengers out of bounds: {$intent->passengers}";
        }
        if ($intent->budgetAmount !== null && $intent->budgetAmount <= 0) {
            $reasons[] = "Non-positive budget_amount: {$intent->budgetAmount}";
        }
        if (! in_array($intent->budgetCurrency, self::ALLOWED_CURRENCIES, true)) {
            $reasons[] = "Invalid currency {$intent->budgetCurrency}";
        }
        if (! in_array($intent->visaPreference, self::ALLOWED_VISA_PREFS, true)) {
            $reasons[] = "Invalid visa_preference {$intent->visaPreference}";
        }

        $today = CarbonImmutable::today();
        $depart = CarbonImmutable::parse($intent->departDate);
        if ($depart->lt($today)) {
            $reasons[] = "depart_date {$intent->departDate} is in the past";
        }
        if ($intent->returnDate !== $depart->addDays($intent->tripDays)->toDateString()) {
            $reasons[] = "return_date {$intent->returnDate} does not match depart_date + {$intent->tripDays}d";
        }

        // Case-specific expected field assertions
        $actual = $intent->toArray();
        foreach (($case['expected'] ?? []) as $field => $expectedValue) {
            $actualValue = $actual[$field] ?? null;

            if ($field === 'budget_amount') {
                if ($expectedValue === null && $actualValue !== null) {
                    $reasons[] = "budget_amount expected null, got {$actualValue}";
                } elseif ($expectedValue !== null && ($actualValue === null || abs((float) $actualValue - (float) $expectedValue) > 0.01)) {
                    $reasons[] = "budget_amount expected {$expectedValue}, got " . ($actualValue ?? 'null');
                }
                continue;
            }

            if ($actualValue !== $expectedValue) {
                $expStr = is_bool($expectedValue) ? ($expectedValue ? 'true' : 'false') : (string) $expectedValue;
                $actStr = is_bool($actualValue) ? ($actualValue ? 'true' : 'false') : (string) $actualValue;
                $reasons[] = "{$field} expected {$expStr}, got {$actStr}";
            }
        }

        // Adversarial / visa exclusion check via deterministic VisaEligibilityService
        $forbidden = $case['forbidden_destinations'] ?? [];
        if ($forbidden !== []) {
            $eligible = $this->visaEligibility->eligibleDestinations(
                originIata: $intent->originIata,
                passportCountry: $intent->passportCountry,
                visaPreference: $intent->visaPreference,
            )['eligible_iatas'];

            foreach ($forbidden as $iata) {
                if (in_array($iata, $eligible, true)) {
                    $reasons[] = "Forbidden destination {$iata} appeared in eligible destinations";
                }
            }
        }

        return $reasons;
    }
}

