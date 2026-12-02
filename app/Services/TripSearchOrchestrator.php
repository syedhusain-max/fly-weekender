<?php

namespace App\Services;

use App\Contracts\AffiliateLinkBuilderInterface;
use App\Contracts\FlightProviderInterface;
use App\Contracts\IntentParserInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Data\TripRecommendationDTO;
use App\Models\SearchLog;
use App\Services\AI\RuleBasedFallbackParser;
use App\Services\Visa\VisaEligibilityService;
use Illuminate\Support\Facades\Cache;

class TripSearchOrchestrator
{
    public function __construct(
        private readonly IntentParserInterface $intentParser,
        private readonly RuleBasedFallbackParser $normalizer,
        private readonly VisaEligibilityService $visaEligibility,
        private readonly FlightProviderInterface $flightProvider,
        private readonly AffiliateLinkBuilderInterface $linkBuilder,
    ) {}

    /**
     * Execute the full FDE runtime pipeline: parse -> validate -> visa filter -> cache/flights -> affiliate links -> telemetry.
     *
     * @param  array<string, mixed>  $defaults
     * @return array{
     *     intent: SearchIntentDTO,
     *     recommendations: array<int, TripRecommendationDTO>,
     *     search_log_id: int,
     *     cache_hit: bool,
     *     latency_ms: int,
     *     provider_used: string,
     *     eligible_count: int,
     *     fetched_at: string,
     *     target_check: array<string, mixed>|null
     * }
     */
    public function search(string $rawQuery, array $defaults = []): array
    {
        $startedAt = microtime(true);
        $intent = $this->intentParser->parse($rawQuery, $defaults);

        return $this->executeForIntent($intent, $startedAt);
    }

    /**
     * Execute search from deterministic manual/edited filter inputs ($0 AI cost).
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     intent: SearchIntentDTO,
     *     recommendations: array<int, TripRecommendationDTO>,
     *     search_log_id: int,
     *     cache_hit: bool,
     *     latency_ms: int,
     *     provider_used: string,
     *     eligible_count: int,
     *     fetched_at: string,
     *     target_check: array<string, mixed>|null
     * }
     */
    public function searchWithFilters(array $filters, string $rawQuery = ''): array
    {
        $startedAt = microtime(true);
        $intent = $this->normalizer->normalizeCandidate(
            candidate: $filters,
            rawQuery: $rawQuery !== '' ? $rawQuery : '[manual filters]',
            parserUsed: 'manual',
            hadFallback: false,
        );

        return $this->executeForIntent($intent, $startedAt);
    }

    /**
     * @return array{
     *     intent: SearchIntentDTO,
     *     recommendations: array<int, TripRecommendationDTO>,
     *     search_log_id: int,
     *     cache_hit: bool,
     *     latency_ms: int,
     *     provider_used: string,
     *     eligible_count: int,
     *     fetched_at: string,
     *     target_check: array<string, mixed>|null
     * }
     */
    private function executeForIntent(SearchIntentDTO $intent, float $startedAt): array
    {
        $visaData = $this->visaEligibility->eligibleDestinations(
            originIata: $intent->originIata,
            passportCountry: $intent->passportCountry,
            visaPreference: $intent->visaPreference,
        );

        $eligibleIatas = $visaData['eligible_iatas'];
        $rulesByIata = $visaData['rules_by_iata'];

        $cacheHit = true;
        $ttl = max(60, (int) config('travel.cache_ttl_seconds', 900));
        $cacheKey = $this->buildCacheKey($intent, $eligibleIatas);

        /** @var array<int, array<string, mixed>> $cachedRows */
        $cachedRows = Cache::remember($cacheKey, $ttl, function () use ($intent, $eligibleIatas, &$cacheHit): array {
            $cacheHit = false;

            return array_map(
                static fn (FlightOfferDTO $offer): array => $offer->toArray(),
                $this->flightProvider->search($intent, $eligibleIatas),
            );
        });

        /** @var array<int, FlightOfferDTO> $offers */
        $offers = array_map(
            static fn (array $row): FlightOfferDTO => FlightOfferDTO::fromArray($row),
            $cachedRows,
        );

        $subIdBase = substr(md5($intent->originIata . '|' . $intent->passportCountry . '|' . $intent->departDate), 0, 10);

        $recommendations = [];
        foreach ($offers as $offer) {
            $rule = $rulesByIata[$offer->destinationIata] ?? null;
            if ($rule === null) {
                continue;
            }

            $fitsBudget = $intent->budgetAmount === null || $offer->price <= $intent->budgetAmount;
            $subId = "v1_{$subIdBase}_{$offer->destinationIata}";

            $recommendations[] = new TripRecommendationDTO(
                offer: $offer,
                visaRule: $rule,
                fitsBudget: $fitsBudget,
                affiliateLinks: $this->linkBuilder->buildLinks($offer, $subId),
            );
        }

        $targetCountry = $intent->targetCountry;
        $targetCheck = null;
        if ($targetCountry !== null) {
            $targetCheck = $this->visaEligibility->checkTargetCountry($intent->passportCountry, $targetCountry);
        }

        $targetIata = $targetCheck['destination_iata'] ?? null;

        usort($recommendations, function (TripRecommendationDTO $a, TripRecommendationDTO $b) use ($targetIata): int {
            if ($targetIata !== null) {
                $aTarget = $a->offer->destinationIata === $targetIata;
                $bTarget = $b->offer->destinationIata === $targetIata;
                if ($aTarget !== $bTarget) {
                    return $aTarget ? -1 : 1;
                }
            }

            if ($a->fitsBudget !== $b->fitsBudget) {
                return $a->fitsBudget ? -1 : 1;
            }

            return $a->offer->price <=> $b->offer->price;
        });

        if ($targetCheck !== null && is_string($targetIata) && $targetIata !== '') {
            $targetOffer = null;
            foreach ($offers as $offer) {
                if ($offer->destinationIata === $targetIata) {
                    $targetOffer = $offer;
                    break;
                }
            }

            if ($targetOffer === null) {
                $targetKey = $this->buildCacheKey($intent, [$targetIata]);
                $targetRows = Cache::remember($targetKey, $ttl, function () use ($intent, $targetIata): array {
                    return array_map(
                        static fn (FlightOfferDTO $o): array => $o->toArray(),
                        $this->flightProvider->search($intent, [$targetIata]),
                    );
                });
                if ($targetRows !== []) {
                    $targetOffer = FlightOfferDTO::fromArray($targetRows[0]);
                }
            }

            if ($targetOffer !== null) {
                $targetCheck['offer'] = $targetOffer;
                $targetCheck['fits_budget'] = $intent->budgetAmount === null || $targetOffer->price <= $intent->budgetAmount;
                $targetCheck['affiliate_links'] = $this->linkBuilder->buildLinks($targetOffer, "v1_{$subIdBase}_{$targetIata}");
            }
        }

        $latencyMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $fetchedAt = $offers[0]->fetchedAt ?? now()->toIso8601String();
        $errorCode = $this->resolveErrorCode($intent, count($recommendations));

        $searchLog = SearchLog::query()->create([
            'raw_query' => $intent->rawQuery,
            'parser_used' => $intent->parserUsed,
            'ai_parsed_json' => $intent->parserUsed === 'gemini' ? $intent->toArray() : null,
            'validated_json' => $intent->toArray(),
            'latency_ms' => $latencyMs,
            'prompt_tokens' => $intent->promptTokens,
            'output_tokens' => $intent->outputTokens,
            'provider_used' => $this->flightProvider->name(),
            'results_count' => count($recommendations),
            'had_fallback' => $intent->hadFallback,
            'error_code' => $errorCode,
        ]);

        return [
            'intent' => $intent,
            'recommendations' => $recommendations,
            'search_log_id' => $searchLog->id,
            'cache_hit' => $cacheHit,
            'latency_ms' => $latencyMs,
            'provider_used' => $this->flightProvider->name(),
            'eligible_count' => count($eligibleIatas),
            'fetched_at' => $fetchedAt,
            'target_check' => $targetCheck,
        ];
    }

    private function resolveErrorCode(SearchIntentDTO $intent, int $resultsCount): ?string
    {
        if ($intent->hadFallback) {
            $notes = strtolower(implode(' ', $intent->notes));

            return match (true) {
                str_contains($notes, 'daily gemini') => 'gemini_daily_cap',
                str_contains($notes, 'http ') => 'gemini_http_error',
                str_contains($notes, 'key missing') => 'gemini_key_missing',
                default => 'gemini_timeout_or_error',
            };
        }

        if ($resultsCount === 0) {
            return 'no_offers_found';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $eligibleIatas
     */
    private function buildCacheKey(SearchIntentDTO $intent, array $eligibleIatas): string
    {
        $sortedIatas = $eligibleIatas;
        sort($sortedIatas);

        return 'travel:offers:v2:' . md5(json_encode([
            'provider' => $this->flightProvider->name(),
            'origin' => $intent->originIata,
            'depart' => $intent->departDate,
            'return' => $intent->returnDate,
            'currency' => $intent->budgetCurrency,
            'direct' => $intent->directOnly,
            'passengers' => $intent->passengers,
            'destinations' => $sortedIatas,
        ], JSON_THROW_ON_ERROR));
    }
}

