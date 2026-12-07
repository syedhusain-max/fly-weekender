<?php

namespace App\Console\Commands;

use App\Services\TripSearchOrchestrator;
use Illuminate\Console\Command;

class TravelSmokeTestCommand extends Command
{
    protected $signature = 'travel:smoke-test
        {--query=I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED : Natural-language travel query}
        {--live : Fail if live Gemini or Travelpayouts credentials are missing}';

    protected $description = 'Phase 1 CLI smoke test: parse intent, filter visa-eligible destinations, fetch flight offers, and build tracked affiliate links.';

    public function handle(): int
    {
        $isLive = (bool) $this->option('live');
        $query = (string) $this->option('query');

        if ($isLive) {
            $missing = [];
            if (trim((string) config('travel.gemini.api_key', '')) === '') {
                $missing[] = 'GEMINI_API_KEY';
            }
            if (trim((string) config('travel.travelpayouts.api_token', '')) === '') {
                $missing[] = 'TRAVELPAYOUTS_API_TOKEN';
            }

            if ($missing !== []) {
                $this->error('Live mode requires credentials in .env: '.implode(', ', $missing));
                $this->line('See docs/api-setup.md for free setup instructions.');

                return self::FAILURE;
            }

            config()->set('travel.ai_parser', 'gemini');
            config()->set('travel.flight_provider', 'travelpayouts');
        }

        /** @var TripSearchOrchestrator $orchestrator */
        $orchestrator = app()->make(TripSearchOrchestrator::class);
        $result = $orchestrator->search($query);
        $intent = $result['intent'];

        $this->info('=== Parsed & Validated Search Intent ===');
        $this->table(
            ['Field', 'Value'],
            [
                ['Origin IATA', $intent->originIata],
                ['Passport Country', $intent->passportCountry],
                ['Dates', "{$intent->departDate} -> {$intent->returnDate} ({$intent->tripDays} days)"],
                ['Budget', $intent->budgetAmount !== null ? "{$intent->budgetAmount} {$intent->budgetCurrency}" : "Any ({$intent->budgetCurrency})"],
                ['Visa Preference', $intent->visaPreference],
                ['Direct Only', $intent->directOnly ? 'Yes' : 'No'],
                ['Passengers', (string) $intent->passengers],
                ['Parser Used', $intent->parserUsed.($intent->hadFallback ? ' (fallback)' : '')],
                ['Provider Used', $result['provider_used']],
                ['Cache Hit', $result['cache_hit'] ? 'Yes' : 'No'],
                ['Latency', "{$result['latency_ms']} ms"],
                ['SearchLog ID', (string) $result['search_log_id']],
            ]
        );

        if ($intent->notes !== []) {
            $this->warn('Notes: '.implode(' | ', $intent->notes));
        }

        $recommendations = $result['recommendations'];
        if ($recommendations === []) {
            $this->warn('No matching flight offers found for eligible destinations.');

            return $isLive ? self::FAILURE : self::SUCCESS;
        }

        $this->info("=== Matching Visa-Eligible Destinations ({$result['eligible_count']} eligible, ".count($recommendations).' offers) ===');
        $rows = [];
        foreach (array_slice($recommendations, 0, 10) as $rec) {
            $offer = $rec->offer;
            $visa = $rec->visaRule;
            $rows[] = [
                "{$offer->destinationCity} ({$offer->destinationIata})",
                $visa['status'],
                $visa['max_stay_days'] !== null ? "{$visa['max_stay_days']}d" : 'N/A',
                $offer->price === null ? 'No fare' : "{$offer->price} {$offer->currency}",
                $rec->fitsBudget ? 'YES' : 'OVER',
                $offer->airline,
                substr($rec->affiliateLinks['flight'], 0, 48).'...',
                substr($rec->affiliateLinks['esim'], 0, 42).'...',
            ];
        }

        $this->table(
            ['Destination', 'Visa', 'Max Stay', 'Flight Price', 'Budget', 'Airline', 'Flight Link', 'eSIM Link'],
            $rows
        );

        if ($isLive && ($intent->hadFallback || $intent->parserUsed !== 'gemini')) {
            $this->error('Live check failed: Gemini fell back to rule parser.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
