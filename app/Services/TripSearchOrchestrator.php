<?php

namespace App\Services;

use App\Contracts\AffiliateLinkBuilderInterface;
use App\Contracts\FlightProviderInterface;
use App\Contracts\IntentParserInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Data\TripRecommendationDTO;
use App\Models\Airport;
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
        $visaData = $this->visaEligibility->eligibleDestinationsForGroup(
            originIata: $intent->originIata,
            passports: $intent->allPassports(),
            visaPreference: $intent->visaPreference,
            hasGccResidency: $intent->hasGccResidency,
            hasUsUkSchengenVisa: $intent->hasUsUkSchengenVisa,
            trip: $intent,
        );

        $eligibleIatas = $visaData['eligible_iatas'];
        $rulesByIata = $visaData['rules_by_iata'];
        $groupBreakdownByIata = $visaData['group_breakdown_by_iata'];

        $targetCountry = $intent->targetCountry;
        $targetCheck = null;
        if ($targetCountry !== null) {
            $targetCheck = $this->visaEligibility->checkTargetCountry(
                passportCountry: $intent->passportCountry,
                targetCountry: $targetCountry,
                hasGccResidency: $intent->hasGccResidency,
                hasUsUkSchengenVisa: $intent->hasUsUkSchengenVisa,
                trip: $intent,
                preferredIata: $intent->targetIata,
            );

            $candidateTargetIata = isset($targetCheck['destination_iata']) && is_string($targetCheck['destination_iata'])
                ? strtoupper($targetCheck['destination_iata'])
                : null;

            // Ensure an eligible requested city (e.g. home-country citizen route DXB->BOM/DEL or alternate city DXB->RUH) appears as a top flight card
            if (
                $candidateTargetIata !== null
                && $candidateTargetIata !== ''
                && $candidateTargetIata !== $intent->originIata
                && ($targetCheck['eligible'] ?? false) === true
                && ! in_array($candidateTargetIata, $eligibleIatas, true)
                && $this->visaEligibility->isVisaStatusAllowedByPreference((string) $targetCheck['status'], $intent->visaPreference)
            ) {
                $groupAllEligible = true;
                $targetGroupBreakdown = [];
                foreach ($intent->allPassports() as $memberPassport) {
                    $memberCheck = $this->visaEligibility->checkTargetCountry(
                        passportCountry: $memberPassport,
                        targetCountry: $targetCountry,
                        hasGccResidency: $intent->hasGccResidency,
                        hasUsUkSchengenVisa: $intent->hasUsUkSchengenVisa,
                        trip: $intent,
                        preferredIata: $candidateTargetIata,
                    );
                    if (! ($memberCheck['eligible'] ?? false) || ! $this->visaEligibility->isVisaStatusAllowedByPreference((string) $memberCheck['status'], $intent->visaPreference)) {
                        $groupAllEligible = false;
                        break;
                    }
                    $targetGroupBreakdown[$memberPassport] = [
                        'status' => $memberCheck['status'],
                        'max_stay_days' => $memberCheck['max_stay_days'],
                        'notes' => $memberCheck['notes'],
                        'source_url' => $memberCheck['source_url'],
                        'verified_at' => $memberCheck['verified_at'],
                        'unlocked_by' => $memberCheck['unlocked_by'],
                        'conditions' => $memberCheck['conditions'],
                    ];
                }

                if ($groupAllEligible) {
                    $eligibleIatas[] = $candidateTargetIata;
                    $rulesByIata[$candidateTargetIata] = [
                        'status' => $targetCheck['status'],
                        'max_stay_days' => $targetCheck['max_stay_days'],
                        'notes' => $targetCheck['notes'],
                        'source_url' => $targetCheck['source_url'],
                        'verified_at' => $targetCheck['verified_at'],
                        'unlocked_by' => $targetCheck['unlocked_by'],
                        'conditions' => $targetCheck['conditions'],
                    ];
                    if (count($targetGroupBreakdown) > 1) {
                        $groupBreakdownByIata[$candidateTargetIata] = $targetGroupBreakdown;
                    }
                }
            }
        }

        $destinationsMeta = (array) config('destinations.destinations', []);
        $targetIata = $targetCheck['destination_iata'] ?? null;
        $requestedVibe = $intent->vibe;

        // Prioritize visa-eligible destinations before live Duffel pricing (target slot #1, then vibe -> visa ease -> short-haul distance)
        $prioritizedIatas = $this->prioritizeDestinationsForPricing(
            originIata: $intent->originIata,
            eligibleIatas: $eligibleIatas,
            rulesByIata: $rulesByIata,
            destinationsMeta: $destinationsMeta,
            targetIata: is_string($targetIata) && $targetIata !== '' ? strtoupper($targetIata) : null,
            requestedVibe: $requestedVibe,
        );

        $cacheHit = false;
        $rawOffers = $this->flightProvider->search($intent, $prioritizedIatas);

        // Hard live-data invariant: never display a price unless provider === 'duffel' and isLive === true
        $offers = array_map(
            static function (FlightOfferDTO $offer): FlightOfferDTO {
                if ($offer->price !== null && ($offer->provider !== 'duffel' || ! $offer->isLive)) {
                    return new FlightOfferDTO(
                        originIata: $offer->originIata,
                        destinationIata: $offer->destinationIata,
                        destinationCity: $offer->destinationCity,
                        destinationCountry: $offer->destinationCountry,
                        departDate: $offer->departDate,
                        returnDate: $offer->returnDate,
                        price: null,
                        currency: $offer->currency,
                        airline: '',
                        transfers: 0,
                        durationMinutes: 0,
                        providerLink: null,
                        provider: 'none',
                        fetchedAt: $offer->fetchedAt,
                        isLive: false,
                    );
                }

                return $offer;
            },
            $rawOffers,
        );

        $subIdBase = substr(md5($intent->originIata.'|'.$intent->passportCountry.'|'.$intent->departDate), 0, 10);

        $recommendations = [];
        foreach ($offers as $offer) {
            $rule = $rulesByIata[$offer->destinationIata] ?? null;
            if ($rule === null) {
                continue;
            }

            $meta = (array) ($destinationsMeta[$offer->destinationIata] ?? []);
            $fitsBudget = $this->fitsBudget($intent, $offer);
            $subId = "v1_{$subIdBase}_{$offer->destinationIata}";

            [$matchScore, $matchReason] = $this->scoreRecommendation($intent, $offer, $rule, $meta, $fitsBudget);

            $recommendations[] = new TripRecommendationDTO(
                offer: $offer,
                visaRule: $rule,
                fitsBudget: $fitsBudget,
                affiliateLinks: $this->linkBuilder->buildLinks($offer, $subId, $intent->passengers),
                matchScore: $matchScore,
                matchReason: $matchReason,
                destinationMeta: $meta,
                groupVisaBreakdown: $groupBreakdownByIata[$offer->destinationIata] ?? [],
            );
        }

        usort($recommendations, function (TripRecommendationDTO $a, TripRecommendationDTO $b) use ($targetIata, $requestedVibe): int {
            if ($targetIata !== null) {
                $aTarget = $a->offer->destinationIata === $targetIata;
                $bTarget = $b->offer->destinationIata === $targetIata;
                if ($aTarget !== $bTarget) {
                    return $aTarget ? -1 : 1;
                }
            }

            if ($requestedVibe !== null) {
                $aVibe = in_array($requestedVibe, (array) ($a->destinationMeta['vibes'] ?? []), true);
                $bVibe = in_array($requestedVibe, (array) ($b->destinationMeta['vibes'] ?? []), true);
                if ($aVibe !== $bVibe) {
                    return $aVibe ? -1 : 1;
                }
            }

            if ($a->fitsBudget !== $b->fitsBudget) {
                // In budget, then fares still to check, then over budget
                $rank = static fn (?bool $fits): int => match ($fits) {
                    true => 0,
                    null => 1,
                    false => 2,
                };

                return $rank($a->fitsBudget) <=> $rank($b->fitsBudget);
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
                $targetMatches = $this->flightProvider->search($intent, [$targetIata]);
                if ($targetMatches !== []) {
                    $candidate = $targetMatches[0];
                    if ($candidate->price !== null && ($candidate->provider !== 'duffel' || ! $candidate->isLive)) {
                        $candidate = new FlightOfferDTO(
                            originIata: $candidate->originIata,
                            destinationIata: $candidate->destinationIata,
                            destinationCity: $candidate->destinationCity,
                            destinationCountry: $candidate->destinationCountry,
                            departDate: $candidate->departDate,
                            returnDate: $candidate->returnDate,
                            price: null,
                            currency: $candidate->currency,
                            airline: '',
                            transfers: 0,
                            durationMinutes: 0,
                            providerLink: null,
                            provider: 'none',
                            fetchedAt: $candidate->fetchedAt,
                            isLive: false,
                        );
                    }
                    $targetOffer = $candidate;
                }
            }

            if ($targetOffer !== null) {
                $targetCheck['offer'] = $targetOffer;
                $targetCheck['fits_budget'] = $this->fitsBudget($intent, $targetOffer);
                $targetCheck['affiliate_links'] = $this->linkBuilder->buildLinks($targetOffer, "v1_{$subIdBase}_{$targetIata}", $intent->passengers);
            }
        }

        $bestPick = null;
        if (($recommendations[0]->fitsBudget ?? null) === true) {
            $top = $recommendations[0];
            $bestPick = [
                'city' => $top->offer->destinationCity,
                'country' => $top->offer->destinationCountry,
                'iata' => $top->offer->destinationIata,
                'flag' => (string) ($top->destinationMeta['flag'] ?? '✈️'),
                'match_score' => $top->matchScore,
                'reason' => $top->matchReason,
                'flight_price' => $top->offer->price,
                'currency' => $top->offer->currency,
                'provider' => $top->offer->provider,
                'checked_ago' => $top->offer->checkedAgoLabel(),
                'visa_status' => (string) ($top->visaRule['status'] ?? 'visa_free'),
                'unlocked_by' => $top->visaRule['unlocked_by'] ?? null,
                'conditions' => $top->visaRule['conditions'] ?? [],
            ];
        }

        $latencyMs = max(1, (int) round((microtime(true) - $startedAt) * 1000));
        $fetchedAt = $offers[0]->fetchedAt ?? now()->toIso8601String();
        $providerUsed = $offers[0]->provider ?? $this->flightProvider->name();
        $errorCode = $this->resolveErrorCode($intent, count($recommendations));

        $searchLog = SearchLog::query()->create([
            'raw_query' => $intent->rawQuery,
            'parser_used' => $intent->parserUsed,
            'ai_parsed_json' => $intent->parserUsed === 'gemini' ? $intent->toArray() : null,
            'validated_json' => $intent->toArray(),
            'latency_ms' => $latencyMs,
            'prompt_tokens' => $intent->promptTokens,
            'output_tokens' => $intent->outputTokens,
            'provider_used' => $providerUsed,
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
            'provider_used' => $providerUsed,
            'eligible_count' => count($eligibleIatas),
            'fetched_at' => $fetchedAt,
            'target_check' => $targetCheck,
            'best_pick' => $bestPick,
        ];
    }

    /**
     * Rank eligible destinations before live Duffel pricing so the top 6 slots go to the best candidates.
     *
     * @param  array<int, string>  $eligibleIatas
     * @param  array<string, array<string, mixed>>  $rulesByIata
     * @param  array<string, array<string, mixed>>  $destinationsMeta
     * @return array<int, string>
     */
    private function prioritizeDestinationsForPricing(
        string $originIata,
        array $eligibleIatas,
        array $rulesByIata,
        array $destinationsMeta,
        ?string $targetIata,
        ?string $requestedVibe,
    ): array {
        if ($eligibleIatas === []) {
            return [];
        }

        $originAirport = Airport::query()->where('iata', strtoupper($originIata))->first();
        $originLat = $originAirport?->lat;
        $originLon = $originAirport?->lon;

        $destAirports = Airport::query()
            ->whereIn('iata', $eligibleIatas)
            ->get()
            ->keyBy('iata');

        $visaRank = static fn (string $status): int => match ($status) {
            'visa_free' => 0,
            'visa_on_arrival' => 1,
            'evisa' => 2,
            default => 3,
        };

        $distanceKm = static function (?float $lat1, ?float $lon1, ?float $lat2, ?float $lon2): float {
            if ($lat1 === null || $lon1 === null || $lat2 === null || $lon2 === null) {
                return 99999.0;
            }
            $rad = M_PI / 180.0;
            $dLat = ($lat2 - $lat1) * $rad;
            $dLon = ($lon2 - $lon1) * $rad;
            $a = sin($dLat / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin($dLon / 2) ** 2;

            return 12742.0 * asin(min(1.0, sqrt($a)));
        };

        $sorted = array_values(array_unique(array_map('strtoupper', $eligibleIatas)));

        usort($sorted, function (string $a, string $b) use ($targetIata, $requestedVibe, $destinationsMeta, $rulesByIata, $visaRank, $destAirports, $originLat, $originLon, $distanceKm): int {
            if ($targetIata !== null) {
                $aTarget = $a === $targetIata;
                $bTarget = $b === $targetIata;
                if ($aTarget !== $bTarget) {
                    return $aTarget ? -1 : 1;
                }
            }

            if ($requestedVibe !== null) {
                $aVibe = in_array($requestedVibe, (array) ($destinationsMeta[$a]['vibes'] ?? []), true);
                $bVibe = in_array($requestedVibe, (array) ($destinationsMeta[$b]['vibes'] ?? []), true);
                if ($aVibe !== $bVibe) {
                    return $aVibe ? -1 : 1;
                }
            }

            $aVisa = $visaRank((string) ($rulesByIata[$a]['status'] ?? ''));
            $bVisa = $visaRank((string) ($rulesByIata[$b]['status'] ?? ''));
            if ($aVisa !== $bVisa) {
                return $aVisa <=> $bVisa;
            }

            $aAp = $destAirports[$a] ?? null;
            $bAp = $destAirports[$b] ?? null;
            $aDist = $distanceKm($originLat, $originLon, $aAp?->lat, $aAp?->lon);
            $bDist = $distanceKm($originLat, $originLon, $bAp?->lat, $bAp?->lon);

            return $aDist <=> $bDist;
        });

        return $sorted;
    }

    /**
     * Deterministically score a weekend recommendation (74–99) and generate a human-readable rationale.
     *
     * @param  array<string, mixed>  $rule
     * @param  array<string, mixed>  $meta
     * @return array{0: int, 1: string}
     */
    private function scoreRecommendation(
        SearchIntentDTO $intent,
        FlightOfferDTO $offer,
        array $rule,
        array $meta,
        ?bool $fitsBudget,
    ): array {
        $score = 76;
        $reasons = [];

        if ($rule['status'] === 'visa_free') {
            $score += 8;
            $reasons[] = 'Visa-free entry';
        } elseif ($rule['status'] === 'visa_on_arrival') {
            $score += 5;
            $reasons[] = 'Visa on Arrival';
        } else {
            $score += 3;
            $reasons[] = 'eVisa';
        }

        if (($rule['unlocked_by'] ?? null) === 'gcc_residency') {
            $reasons[0] = 'Depends on your UAE/GCC residency';
        } elseif (($rule['unlocked_by'] ?? null) === 'us_uk_schengen') {
            $reasons[0] = 'Depends on your US/UK/Schengen visa';
        } elseif (($rule['unlocked_by'] ?? null) === 'citizenship') {
            $reasons[0] = 'Citizen entry (no visa needed)';
        }

        if (($rule['unlocked_by'] ?? null) === null && ($rule['conditions'] ?? []) !== []) {
            $reasons[0] = 'Entry has conditions';
        }

        if ($offer->price === null) {
            return [72, $reasons[0].' · Fare not checked yet'];
        }

        if ($offer->transfers === 0) {
            $score += 6;
            $reasons[] = trim('Non-stop '.$offer->durationLabel());
        } else {
            $reasons[] = rtrim($offer->transfers.' stop · '.$offer->durationLabel(), ' ·');
        }

        if ($fitsBudget) {
            $score += 5;
            if ($intent->budgetAmount !== null && $intent->budgetAmount > 0) {
                $pctSaved = (int) round((1 - ($offer->price / $intent->budgetAmount)) * 100);
                if ($pctSaved >= 15) {
                    $score += 2;
                    $reasons[] = "{$pctSaved}% under flight budget";
                } else {
                    $reasons[] = 'Within budget';
                }
            }
        } else {
            $score -= 4;
            $reasons[] = 'Above flight budget';
        }

        if ($intent->vibe !== null && in_array($intent->vibe, (array) ($meta['vibes'] ?? []), true)) {
            $score += 2;
            $reasons[] = ucfirst($intent->vibe).' match';
        }

        return [max(72, min(99, $score)), implode(' · ', array_slice($reasons, 0, 3))];
    }

    /** Null when there is no fare to compare against the budget. */
    private function fitsBudget(SearchIntentDTO $intent, FlightOfferDTO $offer): ?bool
    {
        if ($offer->price === null) {
            return null;
        }

        return $intent->budgetAmount === null || $offer->price <= $intent->budgetAmount;
    }

    private function resolveErrorCode(SearchIntentDTO $intent, int $resultsCount): ?string
    {
        if ($intent->hadFallback) {
            $notes = strtolower(implode(' ', $intent->notes));

            return match (true) {
                str_contains($notes, 'quota paused') => 'gemini_quota_paused',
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

        return 'travel:offers:v3:'.md5(json_encode([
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
