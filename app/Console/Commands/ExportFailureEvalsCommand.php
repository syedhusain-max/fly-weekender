<?php

namespace App\Console\Commands;

use App\Models\SearchLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportFailureEvalsCommand extends Command
{
    protected $signature = 'travel:export-failures
        {--output= : Output JSON path (defaults to storage/app/eval-candidates.json)}
        {--limit=50 : Maximum failure/fallback queries to export}';

    protected $description = 'Export failed, fallback, or zero-result production searches into candidate eval JSON cases (FDE Law 3).';

    public function handle(): int
    {
        $outputPath = trim((string) $this->option('output')) ?: storage_path('app/eval-candidates.json');
        $limit = max(1, (int) $this->option('limit'));

        $logs = SearchLog::query()
            ->where(function ($query): void {
                $query->where('had_fallback', true)
                    ->orWhereNotNull('error_code')
                    ->orWhere('results_count', 0);
            })
            ->where('raw_query', '!=', '[manual filters]')
            ->latest('id')
            ->limit($limit * 3)
            ->get();

        $seen = [];
        $candidates = [];

        foreach ($logs as $log) {
            $raw = trim((string) $log->raw_query);
            if ($raw === '' || str_starts_with($raw, 'Weekend trips from ')) {
                continue;
            }

            $key = strtolower($raw);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $validated = is_array($log->validated_json) ? $log->validated_json : [];

            $candidates[] = [
                'id' => sprintf('PROD-%03d', count($candidates) + 1),
                'category' => $log->error_code ?: ($log->had_fallback ? 'fallback_capture' : 'zero_results'),
                'query' => $raw,
                'expected' => array_filter([
                    'origin_iata' => $validated['origin_iata'] ?? null,
                    'passport_country' => $validated['passport_country'] ?? null,
                    'trip_days' => $validated['trip_days'] ?? null,
                    'budget_currency' => $validated['budget_currency'] ?? null,
                ], static fn ($v): bool => $v !== null),
                'meta' => [
                    'search_log_id' => $log->id,
                    'parser_used' => $log->parser_used,
                    'provider_used' => $log->provider_used,
                    'error_code' => $log->error_code,
                    'results_count' => $log->results_count,
                    'captured_at' => $log->created_at?->toIso8601String(),
                ],
            ];

            if (count($candidates) >= $limit) {
                break;
            }
        }

        File::ensureDirectoryExists(dirname($outputPath));
        File::put(
            $outputPath,
            json_encode($candidates, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL
        );

        $this->info('Exported ' . count($candidates) . " eval candidate(s) to {$outputPath}.");

        return self::SUCCESS;
    }
}

