<?php

namespace App\Console\Commands;

use App\Services\AI\GeminiIntentParser;
use App\Services\AI\RuleBasedFallbackParser;
use App\Services\Eval\SearchIntentEvaluator;
use Illuminate\Console\Command;

class TravelEvalCommand extends Command
{
    protected $signature = 'travel:eval
        {--live : Evaluate live GeminiIntentParser (requires GEMINI_API_KEY)}
        {--limit=50 : Number of eval cases to run}
        {--delay-ms=0 : Delay between requests in milliseconds (defaults to 350ms when --live)}
        {--min-pass=95 : Minimum pass percentage required for exit code 0}';

    protected $description = 'Phase 3 automated eval suite: test messy queries, typos, bounds, and prompt injections.';

    public function handle(SearchIntentEvaluator $evaluator): int
    {
        $isLive = (bool) $this->option('live');
        $limit = max(1, (int) $this->option('limit'));
        $minPass = (float) $this->option('min-pass');
        $delayMs = (int) $this->option('delay-ms');

        if ($isLive) {
            if (trim((string) config('travel.gemini.api_key', '')) === '') {
                $this->error('Live eval requires GEMINI_API_KEY in .env.');

                return self::FAILURE;
            }
            if ($delayMs === 0) {
                $delayMs = 350;
            }
            $parser = app(GeminiIntentParser::class);
            $modeLabel = 'live_gemini (' . config('travel.gemini.model') . ')';
        } else {
            $parser = app(RuleBasedFallbackParser::class);
            $modeLabel = 'rule_fallback';
        }

        $this->info("Running Phase 3 Intent Eval Suite [{$modeLabel}] on up to {$limit} cases...");

        $report = $evaluator->evaluate(
            parser: $parser,
            limit: $limit,
            delayMs: $delayMs,
            requireLiveParser: $isLive,
        );

        $this->table(
            ['Metric', 'Value'],
            [
                ['Parser Mode', $modeLabel],
                ['Cases Evaluated', (string) $report['total']],
                ['Passed', (string) $report['passed']],
                ['Failed', (string) $report['failed']],
                ['Pass Rate', "{$report['pass_rate']}% (target >= {$minPass}%)"],
                ['Avg Latency / Case', "{$report['avg_latency_ms']} ms"],
                ['Prompt / Output Tokens', "{$report['total_prompt_tokens']} / {$report['total_output_tokens']}"],
            ]
        );

        if ($report['failures'] !== []) {
            $this->warn('Failing Cases:');
            $rows = array_map(static fn (array $f): array => [
                $f['id'],
                $f['category'],
                mb_substr($f['query'], 0, 48) . (mb_strlen($f['query']) > 48 ? '...' : ''),
                implode('; ', $f['reasons']),
            ], $report['failures']);

            $this->table(['ID', 'Category', 'Query', 'Failure Reasons'], $rows);
        }

        if ($report['pass_rate'] < $minPass) {
            $this->error("Eval pass rate {$report['pass_rate']}% is below target {$minPass}%.");

            return self::FAILURE;
        }

        $this->info("Eval suite passed ({$report['passed']}/{$report['total']} = {$report['pass_rate']}%).");

        return self::SUCCESS;
    }
}

