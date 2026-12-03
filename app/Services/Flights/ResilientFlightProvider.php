<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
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
        if ($offers !== []) {
            $this->lastProviderUsed = 'travelpayouts';

            return $offers;
        }

        if ($destinationIatas === []) {
            $this->lastProviderUsed = 'travelpayouts';

            return [];
        }

        Log::info('travel.provider.resilient_fallback', [
            'origin' => $intent->originIata,
            'destinations' => count($destinationIatas),
        ]);

        $this->lastProviderUsed = 'fixture';

        return $this->fallback->search($intent, $destinationIatas);
    }
}
