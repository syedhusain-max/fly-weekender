<?php

namespace App\Console\Commands;

use App\Services\Flights\DuffelFlightProvider;
use Illuminate\Console\Command;

class SmokeFaresCommand extends Command
{
    protected $signature = 'fly:smoke-fares
        {origin : 3-letter origin IATA code (e.g. DXB)}
        {destination : 3-letter destination IATA code (e.g. TBS)}
        {depart : Departure date YYYY-MM-DD}
        {return : Return date YYYY-MM-DD}
        {--pax=1 : Number of adult passengers (1-9)}
        {--direct : Non-stop flights only}';

    protected $description = 'Phase 1 live smoke test for Duffel offer requests API';

    public function handle(DuffelFlightProvider $duffel): int
    {
        $result = $duffel->fetchSingleRoute(
            originIata: (string) $this->argument('origin'),
            destinationIata: (string) $this->argument('destination'),
            departDate: (string) $this->argument('depart'),
            returnDate: (string) $this->argument('return'),
            passengers: max(1, min(9, (int) $this->option('pax'))),
            directOnly: (bool) $this->option('direct'),
        );

        $offer = $result['cheapest_offer'];
        $output = [
            'http_status' => $result['http_status'],
            'mode' => $result['mode'],
            'ratelimit_remaining' => $result['ratelimit_remaining'],
            'offer_count' => $result['offer_count'],
            'cheapest_price' => $offer?->price,
            'currency' => $offer?->currency,
            'airline' => $offer?->airline,
            'transfers' => $offer?->transfers,
            'duration' => $offer?->durationLabel(),
            'fetched_at' => $result['fetched_at'],
            'latency_ms' => $result['latency_ms'],
            'error_body' => $result['error_body'],
        ];

        $this->line(json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $okHttp = in_array($result['http_status'], [200, 201], true);
        if (! $okHttp || $result['offer_count'] < 1 || $offer === null || $offer->price === null) {
            $this->error('FAIL: Duffel did not return a live fare offer.');

            return self::FAILURE;
        }

        $this->info('PASS: Live Duffel offer retrieved.');

        return self::SUCCESS;
    }
}
