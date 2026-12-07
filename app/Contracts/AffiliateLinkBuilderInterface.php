<?php

namespace App\Contracts;

use App\Data\FlightOfferDTO;

interface AffiliateLinkBuilderInterface
{
    /**
     * Build server-side tracked partner links across supported verticals.
     *
     * @return array{flight: string, hotel: string, esim: string, activity: string}
     */
    public function buildLinks(FlightOfferDTO $offer, string $subId, int $passengers = 1): array;
}
