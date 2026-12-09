<?php

namespace App\Services\Affiliate;

use App\Contracts\AffiliateLinkBuilderInterface;
use App\Data\FlightOfferDTO;
use Carbon\CarbonImmutable;

class TravelpayoutsLinkBuilder implements AffiliateLinkBuilderInterface
{
    /** Most travelers a single partner search accepts. */
    public const MAX_PASSENGERS = 9;

    public function buildLinks(FlightOfferDTO $offer, string $subId, int $passengers = 1): array
    {
        $marker = trim((string) config('travel.travelpayouts.marker', 'dev-marker'), " \t\n\r\0\x0B\"'") ?: 'dev-marker';

        $departCompact = CarbonImmutable::parse($offer->departDate)->format('dm');
        $returnCompact = CarbonImmutable::parse($offer->returnDate)->format('dm');

        // Partner links are for one traveler, so a group always gets a fresh search for its size
        $flightBase = $passengers === 1 && $offer->providerLink
            ? $offer->providerLink
            : sprintf(
                'https://www.aviasales.com/search/%s%s%s%s%d',
                $offer->originIata,
                $departCompact,
                $offer->destinationIata,
                $returnCompact,
                max(1, min(self::MAX_PASSENGERS, $passengers))
            );

        $flightUrl = $this->appendQueryParams($flightBase, [
            'marker' => $marker,
            'sub_id' => $subId,
        ]);

        // Plain search link: there is no hotel partner, so it carries no affiliate marker
        $hotelUrl = $this->appendQueryParams('https://www.booking.com/searchresults.html', [
            'ss' => $offer->destinationCity.', '.$offer->destinationCountry,
            'checkin' => $offer->departDate,
            'checkout' => $offer->returnDate,
            'group_adults' => (string) max(1, $passengers),
            'no_rooms' => (string) max(1, (int) ceil($passengers / 2)),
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

        return $baseUrl.$separator.http_build_query($params);
    }
}
