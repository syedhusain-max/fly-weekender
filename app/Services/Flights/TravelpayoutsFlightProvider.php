<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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

    public const STATUS_CACHE_KEY = 'travel:fare_partner:status';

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

        // Only exact-date round trips. Month-level and undated lookups return one-way fares for other dates.
        $rows = $this->fetchRows($baseUrl, $token, $timeout, [
            'origin' => $intent->originIata,
            'departure_at' => $intent->departDate,
            'return_at' => $intent->returnDate,
            'one_way' => 'false',
            'currency' => strtolower($intent->budgetCurrency),
            'sorting' => 'price',
            'direct' => $intent->directOnly ? 'true' : 'false',
            'unique' => 'true',
            'limit' => 1000,
        ]);

        $offersByDest = $this->mapRowsToOffers($rows, $allowed, $airports, $intent, $fetchedAt);

        $offers = array_values($offersByDest);
        usort($offers, fn (FlightOfferDTO $a, FlightOfferDTO $b): int => $a->price <=> $b->price);

        return $offers;
    }

    /**
     * @param  array<string, mixed>  $queryParams
     * @return array<int, array<string, mixed>>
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

            Cache::put(self::STATUS_CACHE_KEY, $response->successful() ? 'ok' : 'http_'.$response->status(), now()->addDay());

            if (! $response->successful()) {
                Log::warning('travel.provider.failed', [
                    'provider' => $this->name(),
                    'status' => $response->status(),
                ]);

                return [];
            }

            $rows = $response->json('data', []);
            $currency = $response->json('currency', $queryParams['currency']);

            return is_array($rows) && $currency === $queryParams['currency'] ? $rows : [];
        } catch (\Throwable $e) {
            Cache::put(self::STATUS_CACHE_KEY, 'connection_error', now()->addDay());
            Log::warning('travel.provider.failed', [
                'provider' => $this->name(),
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     * @param  array<string, int>  $allowed
     * @param  Collection<string, Airport>  $airports
     * @return array<string, FlightOfferDTO>
     */
    private function mapRowsToOffers(
        array $rows,
        array $allowed,
        Collection $airports,
        SearchIntentDTO $intent,
        string $fetchedAt,
    ): array {
        $offersByDest = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            // "destination" is a city code (LON, PAR) where a city has several airports
            $dest = strtoupper((string) ($row['destination'] ?? ''));
            if (! isset($allowed[$dest])) {
                $dest = strtoupper((string) ($row['destination_airport'] ?? ''));
            }
            if ($dest === '' || ! isset($allowed[$dest]) || ! isset($airports[$dest])) {
                continue;
            }

            $departDate = substr((string) ($row['departure_at'] ?? ''), 0, 10);
            $returnDate = substr((string) ($row['return_at'] ?? ''), 0, 10);
            if ($departDate !== $intent->departDate || $returnDate !== $intent->returnDate) {
                continue;
            }

            $transfers = max((int) ($row['transfers'] ?? 0), (int) ($row['return_transfers'] ?? 0));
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
                ? (str_starts_with($rawLink, 'http') ? $rawLink : 'https://www.aviasales.com'.$rawLink)
                : null;

            $offersByDest[$dest] = new FlightOfferDTO(
                originIata: $intent->originIata,
                destinationIata: $dest,
                destinationCity: $airport->city,
                destinationCountry: $airport->country_name,
                departDate: $departDate,
                returnDate: $returnDate,
                price: $totalPrice,
                currency: strtoupper($intent->budgetCurrency),
                airline: $this->formatAirline((string) ($row['airline'] ?? '')),
                transfers: $transfers,
                durationMinutes: (int) ($row['duration_to'] ?? 0),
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
