<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use Carbon\CarbonImmutable;

/**
 * Lists destinations without a fare, so travelers can check the price with the booking partner.
 */
class FixtureFlightProvider implements FlightProviderInterface
{
    public function name(): string
    {
        return 'fixture';
    }

    public function search(SearchIntentDTO $intent, array $destinationIatas): array
    {
        if ($destinationIatas === []) {
            return [];
        }

        $airports = Airport::query()
            ->whereIn('iata', $destinationIatas)
            ->get()
            ->keyBy('iata');

        $fetchedAt = CarbonImmutable::now()->toIso8601String();
        $offers = [];

        foreach ($destinationIatas as $iata) {
            $dest = strtoupper($iata);
            $airport = $airports[$dest] ?? null;
            if ($airport === null) {
                continue;
            }

            $offers[] = new FlightOfferDTO(
                originIata: $intent->originIata,
                destinationIata: $dest,
                destinationCity: $airport->city,
                destinationCountry: $airport->country_name,
                departDate: $intent->departDate,
                returnDate: $intent->returnDate,
                price: null,
                currency: $intent->budgetCurrency,
                airline: '',
                transfers: 0,
                durationMinutes: 0,
                providerLink: null,
                provider: $this->name(),
                fetchedAt: $fetchedAt,
                isLive: false,
            );
        }

        return $offers;
    }
}
