<?php

namespace App\Console\Commands;

use App\Services\AI\GeminiIntentParser;
use Illuminate\Console\Command;

class SmokeGeminiCommand extends Command
{
    protected $signature = 'fly:smoke-gemini {query : Natural-language travel query to parse live}';

    protected $description = 'Phase 1 live smoke test for GeminiIntentParser (bypasses parse cache)';

    public function handle(GeminiIntentParser $parser): int
    {
        $query = trim((string) $this->argument('query'));
        if ($query === '') {
            $this->error('Query cannot be empty.');

            return self::FAILURE;
        }

        $prevCache = config('travel.gemini.cache_parses');
        config()->set('travel.gemini.cache_parses', false);

        $startedAt = microtime(true);
        try {
            $intent = $parser->parse($query);
        } finally {
            config()->set('travel.gemini.cache_parses', $prevCache);
        }

        $latencyMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $status = GeminiIntentParser::healthStatus();

        $output = [
            'http_status' => $status['last_http_status'] ?? null,
            'model_used' => $status['model_used'] ?? null,
            'parser_used' => $intent->parserUsed,
            'had_fallback' => $intent->hadFallback,
            'latency_ms' => $latencyMs,
            'prompt_tokens' => $intent->promptTokens,
            'output_tokens' => $intent->outputTokens,
            'last_error' => $status['last_error'] ?? null,
            'intent' => [
                'origin_iata' => $intent->originIata,
                'passport_country' => $intent->passportCountry,
                'depart_date' => $intent->departDate,
                'return_date' => $intent->returnDate,
                'trip_days' => $intent->tripDays,
                'budget_amount' => $intent->budgetAmount,
                'budget_currency' => $intent->budgetCurrency,
                'passengers' => $intent->passengers,
                'target_country' => $intent->targetCountry,
                'target_iata' => $intent->targetIata,
                'direct_only' => $intent->directOnly,
                'visa_preference' => $intent->visaPreference,
                'vibe' => $intent->vibe,
            ],
            'notes' => $intent->notes,
        ];

        $this->line(json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($intent->parserUsed !== 'gemini' || $intent->hadFallback) {
            $this->error('FAIL: Gemini did not return a live parsed intent.');

            return self::FAILURE;
        }

        $this->info('PASS: Live Gemini parse succeeded.');

        return self::SUCCESS;
    }
}
