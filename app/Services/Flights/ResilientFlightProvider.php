<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use Illuminate\Support\Facades\Log;

class ResilientFlightProvider implements FlightProviderInterface
{
    private string $lastProviderUsed = 'travelpayouts';

    public function __construct(
        private readonly TravelpayoutsFlightProvider $primary,
        private readonly FixtureFlightProvider $fallback,
    ) {}

    public function name(): string
    {
        return $this->lastProviderUsed;
    }

    public function search(SearchIntentDTO $intent, array $destinationIatas): array
    {
        $offers = $this->primary->search($intent, $destinationIatas);
        $this->lastProviderUsed = $offers === [] && $destinationIatas !== [] ? $this->fallback->name() : $this->primary->name();

        $pricedIatas = array_map(static fn (FlightOfferDTO $offer): string => $offer->destinationIata, $offers);
        $unpricedIatas = array_values(array_diff($destinationIatas, $pricedIatas));
        if ($unpricedIatas !== []) {
            Log::info('travel.provider.unpriced_destinations', [
                'origin' => $intent->originIata,
                'destinations' => count($unpricedIatas),
            ]);
        }

        return [...$offers, ...$this->fallback->search($intent, $unpricedIatas)];
    }
}
