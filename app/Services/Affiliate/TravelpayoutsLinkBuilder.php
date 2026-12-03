<?php

namespace App\Services\Affiliate;

use App\Contracts\AffiliateLinkBuilderInterface;
use App\Data\FlightOfferDTO;
use Carbon\CarbonImmutable;

class TravelpayoutsLinkBuilder implements AffiliateLinkBuilderInterface
{
    public function buildLinks(FlightOfferDTO $offer, string $subId): array
    {
        $marker = trim((string) config('travel.travelpayouts.marker', 'dev-marker'), " \t\n\r\0\x0B\"'") ?: 'dev-marker';

        $departCompact = CarbonImmutable::parse($offer->departDate)->format('dm');
        $returnCompact = CarbonImmutable::parse($offer->returnDate)->format('dm');

        $flightBase = $offer->providerLink
            ?: sprintf(
                'https://www.aviasales.com/search/%s%s%s%s1',
                $offer->originIata,
                $departCompact,
                $offer->destinationIata,
                $returnCompact
            );

        $flightUrl = $this->appendQueryParams($flightBase, [
            'marker' => $marker,
            'sub_id' => $subId,
        ]);

        $hotelUrl = $this->appendQueryParams('https://search.hotellook.com/', [
            'destination' => $offer->destinationCity,
            'checkIn' => $offer->departDate,
            'checkOut' => $offer->returnDate,
            'marker' => $marker,
            'sub_id' => $subId,
        ]);

        $esimUrl = $this->appendQueryParams('https://www.airalo.com/', [
            'utm_source' => 'travelpayouts',
            'country' => $offer->destinationCountry,
            'marker' => $marker,
            'sub_id' => $subId,
        ]);

        $activityUrl = $this->appendQueryParams('https://www.viator.com/searchResults/all', [
            'text' => $offer->destinationCity,
            'marker' => $marker,
            'sub_id' => $subId,
        ]);

        return [
            'flight' => $flightUrl,
            'hotel' => $hotelUrl,
            'esim' => $esimUrl,
            'activity' => $activityUrl,
        ];
    }

    /**
     * @param  array<string, string>  $params
     */
    private function appendQueryParams(string $baseUrl, array $params): string
    {
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl . $separator . http_build_query($params);
    }
}

