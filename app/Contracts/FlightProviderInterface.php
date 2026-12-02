<?php

namespace App\Contracts;

use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;

interface FlightProviderInterface
{
    /**
     * Search flight offers for a validated intent and eligible destination IATA codes.
     *
     * @param  array<int, string>  $destinationIatas
     * @return array<int, FlightOfferDTO>
     */
    public function search(SearchIntentDTO $intent, array $destinationIatas): array;

    public function name(): string;
}

