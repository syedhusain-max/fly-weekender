<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TravelpayoutsFlightProvider implements FlightProviderInterface
{
    private const AIRLINE_NAMES = [
        'WY' => 'Oman Air',
        'FZ' => 'flydubai',
        'EK' => 'Emirates',
        'EY' => 'Etihad Airways',
        'G9' => 'Air Arabia',
        'QR' => 'Qatar Airways',
        'GF' => 'Gulf Air',
        'OV' => 'SalamAir',
        'RJ' => 'Royal Jordanian',
        'SV' => 'Saudia',
        'UL' => 'SriLankan Airlines',
        '6E' => 'IndiGo',
        'AI' => 'Air India',
        'TK' => 'Turkish Airlines',
        'KC' => 'Air Astana',
        'DP' => 'Pobeda',
        'C6' => 'Centrum Air',
        '5W' => 'Wizz Air Abu Dhabi',
        'W6' => 'Wizz Air',
        'BA' => 'British Airways',
        'SQ' => 'Singapore Airlines',
        'MH' => 'Malaysia Airlines',
        'TG' => 'Thai Airways',
        'OD' => 'Batik Air',
        'MS' => 'EgyptAir',
        'AF' => 'Air France',
    ];

    public function name(): string
    {
        return 'travelpayouts';
    }

    public function search(SearchIntentDTO $intent, array $destinationIatas): array
    {
        $token = trim((string) config('travel.travelpayouts.api_token', ''), " \t\n\r\0\x0B\"'");
        if ($token === '' || $destinationIatas === []) {
            return [];
        }

        $baseUrl = rtrim((string) config('travel.travelpayouts.base_url', 'https://api.travelpayouts.com'), '/');
        $timeout = max(1, (int) config('travel.travelpayouts.timeout', 6));
        $allowed = array_flip(array_map('strtoupper', $destinationIatas));
        $airports = Airport::query()
            ->whereIn('iata', array_keys($allowed))
            ->get()
            ->keyBy('iata');
        $fetchedAt = CarbonImmutable::now()->toIso8601String();

        [$exactRows, $exactOk] = $this->fetchRows($baseUrl, $token, $timeout, [
            'origin' => $intent->originIata,
            'departure_at' => $intent->departDate,
            'return_at' => $intent->returnDate,
            'currency' => strtolower($intent->budgetCurrency),
            'sorting' => 'price',
            'direct' => $intent->directOnly ? 'true' : 'false',
            'unique' => 'true',
            'limit' => 50,
        ]);

        $offersByDest = $this->mapRowsToOffers($exactRows, $allowed, $airports, $intent, $fetchedAt);

        // Sparse-date fallback: if exact date pair returns < 4 eligible routes, supplement from month-level fares
        $monthOk = false;
        if (count($offersByDest) < 4 && count($allowed) > count($offersByDest)) {
            [$monthRows, $monthOk] = $this->fetchRows($baseUrl, $token, $timeout, [
                'origin' => $intent->originIata,
                'departure_at' => substr($intent->departDate, 0, 7),
                'currency' => strtolower($intent->budgetCurrency),
                'sorting' => 'price',
                'direct' => $intent->directOnly ? 'true' : 'false',
                'unique' => 'true',
                'limit' => 100,
            ]);

            foreach ($this->mapRowsToOffers($monthRows, $allowed, $airports, $intent, $fetchedAt) as $dest => $offer) {
                if (! isset($offersByDest[$dest])) {
                    $offersByDest[$dest] = $offer;
                }
            }
        }

        // 3rd-tier undated route fare lookup when exact + month returned < 4 results despite API connectivity
        if (($exactOk || $monthOk) && count($offersByDest) < 4 && count($allowed) > count($offersByDest)) {
            [$anyRows] = $this->fetchRows($baseUrl, $token, $timeout, [
                'origin' => $intent->originIata,
                'currency' => strtolower($intent->budgetCurrency),
                'sorting' => 'price',
                'direct' => $intent->directOnly ? 'true' : 'false',
                'unique' => 'true',
                'limit' => 100,
            ]);

            foreach ($this->mapRowsToOffers($anyRows, $allowed, $airports, $intent, $fetchedAt) as $dest => $offer) {
                if (! isset($offersByDest[$dest])) {
                    $offersByDest[$dest] = $offer;
                }
            }
        }

        $offers = array_values($offersByDest);
        usort($offers, fn (FlightOfferDTO $a, FlightOfferDTO $b): int => $a->price <=> $b->price);

        return $offers;
    }

    /**
     * @param  array<string, mixed>  $queryParams
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private function fetchRows(string $baseUrl, string $token, int $timeout, array $queryParams): array
    {
        try {
            $response = Http::timeout($timeout)
                ->retry(2, 200, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
                ->withOptions($this->caBundleOption())
                ->withHeaders([
                    'X-Access-Token' => $token,
                    'Accept' => 'application/json',
                ])
                ->get("{$baseUrl}/aviasales/v3/prices_for_dates", $queryParams);

            if (! $response->successful()) {
                Log::warning('travel.provider.failed', [
                    'provider' => $this->name(),
                    'status' => $response->status(),
                ]);

                return [[], false];
            }

            $rows = data_get($response->json(), 'data', []);

            return [is_array($rows) ? $rows : [], true];
        } catch (\Throwable $e) {
            Log::warning('travel.provider.failed', [
                'provider' => $this->name(),
                'error' => $e->getMessage(),
            ]);

            return [[], false];
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     * @param  array<string, int>  $allowed
     * @param  \Illuminate\Support\Collection<string, Airport>  $airports
     * @return array<string, FlightOfferDTO>
     */
    private function mapRowsToOffers(
        array $rows,
        array $allowed,
        \Illuminate\Support\Collection $airports,
        SearchIntentDTO $intent,
        string $fetchedAt,
    ): array {
        $offersByDest = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $dest = strtoupper((string) ($row['destination'] ?? ''));
            if ($dest === '' || ! isset($allowed[$dest]) || ! isset($airports[$dest])) {
                continue;
            }

            $transfers = (int) ($row['transfers'] ?? 0);
            if ($intent->directOnly && $transfers > 0) {
                continue;
            }

            $unitPrice = (float) ($row['price'] ?? 0);
            if ($unitPrice <= 0) {
                continue;
            }

            $totalPrice = round($unitPrice * $intent->passengers, 2);
            if (isset($offersByDest[$dest]) && $offersByDest[$dest]->price <= $totalPrice) {
                continue;
            }

            $airport = $airports[$dest];
            $rawLink = isset($row['link']) && is_string($row['link']) ? $row['link'] : null;
            $providerLink = $rawLink !== null && $rawLink !== ''
                ? (str_starts_with($rawLink, 'http') ? $rawLink : 'https://www.aviasales.com' . $rawLink)
                : null;

            $departRaw = ! empty($row['departure_at']) ? (string) $row['departure_at'] : $intent->departDate;
            $returnRaw = ! empty($row['return_at']) ? (string) $row['return_at'] : $intent->returnDate;

            $offersByDest[$dest] = new FlightOfferDTO(
                originIata: $intent->originIata,
                destinationIata: $dest,
                destinationCity: $airport->city,
                destinationCountry: $airport->country_name,
                departDate: substr($departRaw, 0, 10),
                returnDate: substr($returnRaw, 0, 10),
                price: $totalPrice,
                currency: strtoupper($intent->budgetCurrency),
                airline: $this->formatAirline((string) ($row['airline'] ?? '')),
                transfers: $transfers,
                durationMinutes: max(60, (int) ($row['duration'] ?? 180)),
                providerLink: $providerLink,
                provider: $this->name(),
                fetchedAt: $fetchedAt,
                isLive: true,
            );
        }

        return $offersByDest;
    }

    /**
     * @return array<string, string>
     */
    private function caBundleOption(): array
    {
        $caBundle = getenv('CURL_CA_BUNDLE') ?: getenv('SSL_CERT_FILE');
        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle) && is_readable($caBundle)) {
            return ['verify' => $caBundle];
        }

        return [];
    }

    private function formatAirline(string $code): string
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return 'Partner Airline';
        }

        $name = self::AIRLINE_NAMES[$normalized] ?? null;

        return $name !== null ? "{$name} ({$normalized})" : $normalized;
    }
}

