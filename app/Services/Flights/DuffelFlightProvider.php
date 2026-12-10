<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DuffelFlightProvider implements FlightProviderInterface
{
    public const STATUS_CACHE_KEY = 'travel:duffel:status_details';

    private const RETRYABLE_STATUSES = [502, 503, 504];

    public function __construct(
        private readonly UnpricedDestinationProvider $unpricedProvider,
    ) {}

    public function name(): string
    {
        return 'duffel';
    }

    public static function accessToken(): string
    {
        return trim((string) config('travel.duffel.access_token', ''), " \t\n\r\0\x0B\"'");
    }

    public static function tokenMode(?string $token = null): string
    {
        $t = $token ?? self::accessToken();
        if ($t === '') {
            return 'unconfigured';
        }

        return str_starts_with($t, 'duffel_test_') ? 'test' : 'live';
    }

    /**
     * @return array<string, mixed>
     */
    public static function healthStatus(): array
    {
        $token = self::accessToken();
        $cached = Cache::get(self::STATUS_CACHE_KEY);

        return [
            'configured' => $token !== '',
            'mode' => self::tokenMode($token),
            'last_http_status' => is_array($cached) ? ($cached['last_http_status'] ?? null) : null,
            'ratelimit_remaining' => is_array($cached) ? ($cached['ratelimit_remaining'] ?? null) : null,
            'last_checked_at' => is_array($cached) ? ($cached['last_checked_at'] ?? null) : null,
            'last_error' => is_array($cached) ? ($cached['last_error'] ?? null) : null,
        ];
    }

    /**
     * Search live Duffel offers for up to N prioritized destinations (default 6) in one parallel pool.
     * Remaining or unpriced destinations are returned honestly via UnpricedDestinationProvider (price: null).
     *
     * @param  array<int, string>  $destinationIatas  Already ordered by priority (target first, then visa-eligible short-haul)
     * @return array<int, FlightOfferDTO>
     */
    public function search(SearchIntentDTO $intent, array $destinationIatas): array
    {
        if ($destinationIatas === []) {
            return [];
        }

        $token = self::accessToken();
        if ($token === '') {
            return $this->unpricedProvider->search($intent, $destinationIatas);
        }

        $maxToPrice = max(1, min(10, (int) config('travel.duffel.max_destinations_per_search', 6)));
        $ttl = $this->fareCacheTtl();

        $normalizedIatas = array_values(array_unique(array_map('strtoupper', $destinationIatas)));
        $toPrice = array_slice($normalizedIatas, 0, $maxToPrice);
        $overflow = array_slice($normalizedIatas, $maxToPrice);

        $airports = Airport::query()
            ->whereIn('iata', $normalizedIatas)
            ->get()
            ->keyBy('iata');

        $pricedByIata = [];
        $uncached = [];

        foreach ($toPrice as $dest) {
            if (! isset($airports[$dest])) {
                continue;
            }
            $cached = $this->getFreshCachedOffer($intent, $dest, $ttl);
            if ($cached !== null) {
                $pricedByIata[$dest] = $cached;
            } else {
                $uncached[] = $dest;
            }
        }

        if ($uncached !== []) {
            $fetched = $this->fetchPool($intent, $uncached, $airports, $token, $ttl);
            foreach ($fetched as $dest => $offer) {
                $pricedByIata[$dest] = $offer;
            }
        }

        $offers = [];
        $unpricedIatas = [];

        foreach ($toPrice as $dest) {
            if (isset($pricedByIata[$dest])) {
                $offers[] = $pricedByIata[$dest];
            } else {
                $unpricedIatas[] = $dest;
            }
        }

        $unpricedIatas = [...$unpricedIatas, ...$overflow];
        if ($unpricedIatas !== []) {
            $offers = [...$offers, ...$this->unpricedProvider->search($intent, $unpricedIatas)];
        }

        return $offers;
    }

    /**
     * Live single-route diagnostic query (used by `php artisan fly:smoke-fares`). Never uses cache.
     *
     * @return array{
     *     http_status: int|null,
     *     mode: string,
     *     ratelimit_remaining: ?int,
     *     offer_count: int,
     *     cheapest_offer: ?FlightOfferDTO,
     *     fetched_at: string,
     *     latency_ms: int,
     *     error_body: ?string
     * }
     */
    public function fetchSingleRoute(
        string $originIata,
        string $destinationIata,
        string $departDate,
        string $returnDate,
        int $passengers = 1,
        bool $directOnly = false,
    ): array {
        $startedAt = microtime(true);
        $fetchedAt = CarbonImmutable::now()->toIso8601String();
        $token = self::accessToken();
        $mode = self::tokenMode($token);

        if ($token === '') {
            return [
                'http_status' => null,
                'mode' => 'unconfigured',
                'ratelimit_remaining' => null,
                'offer_count' => 0,
                'cheapest_offer' => null,
                'fetched_at' => $fetchedAt,
                'latency_ms' => 0,
                'error_body' => 'DUFFEL_ACCESS_TOKEN is not configured.',
            ];
        }

        $origin = strtoupper(trim($originIata));
        $dest = strtoupper(trim($destinationIata));
        $airport = Airport::query()->where('iata', $dest)->first();
        $payload = $this->buildRequestPayload($origin, $dest, $departDate, $returnDate, $passengers, $directOnly);
        $url = $this->offerRequestsUrl();
        $timeout = $this->httpTimeoutSeconds();

        try {
            $response = $this->sendSingleRequest($url, $token, $timeout, $payload);

            // 1 retry on transient 5xx only (never on 4xx / 429)
            if (in_array($response->status(), self::RETRYABLE_STATUSES, true)) {
                usleep(250_000);
                $response = $this->sendSingleRequest($url, $token, $timeout, $payload);
            }

            $status = $response->status();
            $remaining = $this->parseRateLimitRemaining($response);
            $latencyMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
            $fetchedAt = CarbonImmutable::now()->toIso8601String();

            if (! $response->successful()) {
                $errorBody = mb_substr($response->body(), 0, 500);
                $this->recordStatus($status, $remaining, $errorBody);
                Log::warning('travel.duffel.failed', [
                    'origin' => $origin,
                    'destination' => $dest,
                    'status' => $status,
                    'error' => $errorBody,
                ]);

                return [
                    'http_status' => $status,
                    'mode' => $mode,
                    'ratelimit_remaining' => $remaining,
                    'offer_count' => 0,
                    'cheapest_offer' => null,
                    'fetched_at' => $fetchedAt,
                    'latency_ms' => $latencyMs,
                    'error_body' => $errorBody,
                ];
            }

            $this->recordStatus($status, $remaining, null);
            $rawOffers = data_get($response->json(), 'data.offers', []);
            $offerCount = is_array($rawOffers) ? count($rawOffers) : 0;
            $cheapest = $this->mapCheapestOffer(
                rawOffers: is_array($rawOffers) ? $rawOffers : [],
                originIata: $origin,
                destinationIata: $dest,
                destinationCity: $airport?->city ?? $dest,
                destinationCountry: $airport?->country_name ?? '',
                departDate: $departDate,
                returnDate: $returnDate,
                directOnly: $directOnly,
                fetchedAt: $fetchedAt,
            );

            return [
                'http_status' => $status,
                'mode' => $mode,
                'ratelimit_remaining' => $remaining,
                'offer_count' => $offerCount,
                'cheapest_offer' => $cheapest,
                'fetched_at' => $fetchedAt,
                'latency_ms' => $latencyMs,
                'error_body' => null,
            ];
        } catch (\Throwable $e) {
            $latencyMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
            $err = mb_substr($e->getMessage(), 0, 500);
            $this->recordStatus(null, null, $err);
            Log::warning('travel.duffel.exception', [
                'origin' => $origin,
                'destination' => $dest,
                'error' => $err,
            ]);

            return [
                'http_status' => null,
                'mode' => $mode,
                'ratelimit_remaining' => null,
                'offer_count' => 0,
                'cheapest_offer' => null,
                'fetched_at' => $fetchedAt,
                'latency_ms' => $latencyMs,
                'error_body' => $err,
            ];
        }
    }

    /**
     * Execute up to 6 Duffel offer requests concurrently in one HTTP pool.
     *
     * @param  array<int, string>  $destinations
     * @param  \Illuminate\Support\Collection<string, Airport>  $airports
     * @return array<string, FlightOfferDTO>
     */
    private function fetchPool(
        SearchIntentDTO $intent,
        array $destinations,
        \Illuminate\Support\Collection $airports,
        string $token,
        int $ttl,
    ): array {
        $url = $this->offerRequestsUrl();
        $timeout = $this->httpTimeoutSeconds();
        $headers = $this->headers($token);
        $options = $this->caBundleOption();

        $responses = Http::pool(function (Pool $pool) use ($destinations, $intent, $url, $timeout, $headers, $options): array {
            $requests = [];
            foreach ($destinations as $dest) {
                $payload = $this->buildRequestPayload(
                    origin: $intent->originIata,
                    destination: $dest,
                    departDate: $intent->departDate,
                    returnDate: $intent->returnDate,
                    passengers: $intent->passengers,
                    directOnly: $intent->directOnly,
                );

                $requests[$dest] = $pool->as($dest)
                    ->timeout($timeout)
                    ->withOptions($options)
                    ->withHeaders($headers)
                    ->post($url, $payload);
            }

            return $requests;
        });

        $results = [];
        $retryDestinations = [];
        $rateLimited = false;

        foreach ($destinations as $dest) {
            $res = $responses[$dest] ?? null;
            $airport = $airports[$dest] ?? null;
            if ($airport === null) {
                continue;
            }

            if ($res instanceof \Throwable) {
                $retryDestinations[] = $dest;
                $this->recordStatus(null, null, mb_substr($res->getMessage(), 0, 300));
                continue;
            }

            if (! $res instanceof Response) {
                continue;
            }

            $status = $res->status();
            $remaining = $this->parseRateLimitRemaining($res);

            if ($status === 429) {
                $rateLimited = true;
                $this->recordStatus(429, 0, mb_substr($res->body(), 0, 300));
                Log::warning('travel.duffel.rate_limited', ['origin' => $intent->originIata, 'destination' => $dest]);
                continue;
            }

            if (in_array($status, self::RETRYABLE_STATUSES, true)) {
                $retryDestinations[] = $dest;
                continue;
            }

            if (! $res->successful()) {
                $err = mb_substr($res->body(), 0, 300);
                $this->recordStatus($status, $remaining, $err);
                Log::warning('travel.duffel.route_failed', [
                    'origin' => $intent->originIata,
                    'destination' => $dest,
                    'status' => $status,
                    'error' => $err,
                ]);
                continue;
            }

            $this->recordStatus($status, $remaining, null);
            $fetchedAt = CarbonImmutable::now()->toIso8601String();
            $rawOffers = data_get($res->json(), 'data.offers', []);
            $offer = $this->mapCheapestOffer(
                rawOffers: is_array($rawOffers) ? $rawOffers : [],
                originIata: $intent->originIata,
                destinationIata: $dest,
                destinationCity: $airport->city,
                destinationCountry: $airport->country_name,
                departDate: $intent->departDate,
                returnDate: $intent->returnDate,
                directOnly: $intent->directOnly,
                fetchedAt: $fetchedAt,
            );

            if ($offer !== null) {
                $results[$dest] = $offer;
                Cache::put($this->routeCacheKey($intent, $dest), $offer->toArray(), $ttl);
            }
        }

        // Single retry on connection/5xx failures only (never if 429 was encountered)
        if (! $rateLimited && $retryDestinations !== []) {
            usleep(250_000);
            foreach ($retryDestinations as $dest) {
                $airport = $airports[$dest] ?? null;
                if ($airport === null) {
                    continue;
                }
                $single = $this->fetchSingleRoute(
                    originIata: $intent->originIata,
                    destinationIata: $dest,
                    departDate: $intent->departDate,
                    returnDate: $intent->returnDate,
                    passengers: $intent->passengers,
                    directOnly: $intent->directOnly,
                );
                if ($single['http_status'] === 429) {
                    break;
                }
                if ($single['cheapest_offer'] !== null) {
                    $results[$dest] = $single['cheapest_offer'];
                    Cache::put($this->routeCacheKey($intent, $dest), $single['cheapest_offer']->toArray(), $ttl);
                }
            }
        }

        return $results;
    }

    /**
     * @param  array<int, mixed>  $rawOffers
     */
    private function mapCheapestOffer(
        array $rawOffers,
        string $originIata,
        string $destinationIata,
        string $destinationCity,
        string $destinationCountry,
        string $departDate,
        string $returnDate,
        bool $directOnly,
        string $fetchedAt,
    ): ?FlightOfferDTO {
        $best = null;

        foreach ($rawOffers as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $amountRaw = $raw['total_amount'] ?? null;
            $currency = strtoupper(trim((string) ($raw['total_currency'] ?? '')));
            if (! is_numeric($amountRaw) || (float) $amountRaw <= 0 || $currency === '') {
                continue;
            }

            $price = round((float) $amountRaw, 2);
            $slices = is_array($raw['slices'] ?? null) ? $raw['slices'] : [];
            $outboundSegments = is_array($slices[0]['segments'] ?? null) ? $slices[0]['segments'] : [];
            $transfers = max(0, count($outboundSegments) - 1);

            if ($directOnly && $transfers > 0) {
                continue;
            }

            if ($best !== null && $best->price !== null && $best->price <= $price) {
                continue;
            }

            $ownerName = trim((string) data_get($raw, 'owner.name', ''));
            $ownerIata = strtoupper(trim((string) data_get($raw, 'owner.iata_code', '')));
            $airline = $ownerName !== '' ? $ownerName : ($ownerIata !== '' ? $ownerIata : 'Airline');
            $durationMinutes = $this->parseIsoDurationToMinutes((string) ($slices[0]['duration'] ?? ''));

            $best = new FlightOfferDTO(
                originIata: $originIata,
                destinationIata: $destinationIata,
                destinationCity: $destinationCity,
                destinationCountry: $destinationCountry,
                departDate: $departDate,
                returnDate: $returnDate,
                price: $price,
                currency: $currency,
                airline: $airline,
                transfers: $transfers,
                durationMinutes: $durationMinutes,
                providerLink: null,
                provider: $this->name(),
                fetchedAt: $fetchedAt,
                isLive: true,
            );
        }

        return $best;
    }

    private function parseIsoDurationToMinutes(string $iso): int
    {
        if ($iso === '' || ! preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?$/i', $iso, $m)) {
            return 0;
        }

        $days = (int) ($m[1] ?? 0);
        $hours = (int) ($m[2] ?? 0);
        $mins = (int) ($m[3] ?? 0);

        return ($days * 1440) + ($hours * 60) + $mins;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSingleRequest(string $url, string $token, float $timeout, array $payload): Response
    {
        return Http::timeout($timeout)
            ->retry(1, 250, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->withOptions($this->caBundleOption())
            ->withHeaders($this->headers($token))
            ->post($url, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRequestPayload(
        string $origin,
        string $destination,
        string $departDate,
        string $returnDate,
        int $passengers,
        bool $directOnly,
    ): array {
        $paxCount = max(1, min(9, $passengers));
        $paxList = array_fill(0, $paxCount, ['type' => 'adult']);

        return [
            'data' => [
                'slices' => [
                    [
                        'origin' => $origin,
                        'destination' => $destination,
                        'departure_date' => $departDate,
                    ],
                    [
                        'origin' => $destination,
                        'destination' => $origin,
                        'departure_date' => $returnDate,
                    ],
                ],
                'passengers' => $paxList,
                'cabin_class' => 'economy',
                'max_connections' => $directOnly ? 0 : 1,
            ],
        ];
    }

    private function offerRequestsUrl(): string
    {
        $base = rtrim((string) config('travel.duffel.base_url', 'https://api.duffel.com'), '/');
        $supplierTimeout = max(2000, min(60000, (int) config('travel.duffel.supplier_timeout_ms', 4500)));

        return "{$base}/air/offer_requests?return_offers=true&supplier_timeout={$supplierTimeout}";
    }

    private function httpTimeoutSeconds(): float
    {
        return max(2.0, min(15.0, (float) config('travel.duffel.timeout_seconds', 6.5)));
    }

    private function fareCacheTtl(): int
    {
        return max(600, min(900, (int) config('travel.fare_cache_ttl_seconds', 900)));
    }

    private function routeCacheKey(SearchIntentDTO $intent, string $dest): string
    {
        return 'travel:duffel:offer:v1:'.implode(':', [
            $intent->originIata,
            strtoupper($dest),
            $intent->departDate,
            $intent->returnDate,
            $intent->passengers,
            $intent->directOnly ? '1' : '0',
        ]);
    }

    private function getFreshCachedOffer(SearchIntentDTO $intent, string $dest, int $ttl): ?FlightOfferDTO
    {
        $cached = Cache::get($this->routeCacheKey($intent, $dest));
        if (! is_array($cached) || empty($cached['fetched_at'])) {
            return null;
        }

        try {
            $fetchedAt = CarbonImmutable::parse((string) $cached['fetched_at']);
            if ($fetchedAt->diffInSeconds(CarbonImmutable::now()) > $ttl) {
                Cache::forget($this->routeCacheKey($intent, $dest));

                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        $offer = FlightOfferDTO::fromArray($cached);
        if ($offer->provider !== 'duffel' || ! $offer->isLive || $offer->price === null) {
            return null;
        }

        return $offer;
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'Duffel-Version' => (string) config('travel.duffel.version', 'v2'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    private function parseRateLimitRemaining(Response $response): ?int
    {
        $val = $response->header('ratelimit-remaining');
        if ($val === '' || ! is_numeric($val)) {
            return null;
        }

        return (int) $val;
    }

    private function recordStatus(?int $httpStatus, ?int $remaining, ?string $error): void
    {
        Cache::put(self::STATUS_CACHE_KEY, [
            'last_http_status' => $httpStatus,
            'ratelimit_remaining' => $remaining,
            'last_checked_at' => CarbonImmutable::now()->toIso8601String(),
            'last_error' => $error,
        ], now()->addHours(2));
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
}
