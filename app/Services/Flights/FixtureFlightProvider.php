<?php

namespace App\Services\Flights;

use App\Contracts\FlightProviderInterface;
use App\Data\FlightOfferDTO;
use App\Data\SearchIntentDTO;
use App\Models\Airport;
use Carbon\CarbonImmutable;

class FixtureFlightProvider implements FlightProviderInterface
{
    /** Base round-trip price per passenger in AED from GCC/regional hubs. */
    private const ROUTE_CATALOG = [
        'MCT' => ['price_aed' => 420, 'airline' => 'SalamAir', 'transfers' => 0, 'duration' => 70],
        'BAH' => ['price_aed' => 490, 'airline' => 'Gulf Air', 'transfers' => 0, 'duration' => 75],
        'AMM' => ['price_aed' => 860, 'airline' => 'Royal Jordanian', 'transfers' => 0, 'duration' => 205],
        'TBS' => ['price_aed' => 980, 'airline' => 'flydubai', 'transfers' => 0, 'duration' => 210],
        'EVN' => ['price_aed' => 920, 'airline' => 'Air Arabia', 'transfers' => 0, 'duration' => 195],
        'ALA' => ['price_aed' => 1190, 'airline' => 'Air Astana', 'transfers' => 0, 'duration' => 260],
        'CAI' => ['price_aed' => 1040, 'airline' => 'EgyptAir', 'transfers' => 0, 'duration' => 235],
        'CMB' => ['price_aed' => 1150, 'airline' => 'SriLankan Airlines', 'transfers' => 0, 'duration' => 265],
        'MLE' => ['price_aed' => 1390, 'airline' => 'Wizz Air / flydubai', 'transfers' => 0, 'duration' => 255],
        'BKK' => ['price_aed' => 1440, 'airline' => 'Emirates', 'transfers' => 0, 'duration' => 380],
        'KUL' => ['price_aed' => 1680, 'airline' => 'Batik Air', 'transfers' => 1, 'duration' => 465],
        'DPS' => ['price_aed' => 2190, 'airline' => 'Emirates', 'transfers' => 1, 'duration' => 560],
        'IST' => ['price_aed' => 1290, 'airline' => 'Turkish Airlines', 'transfers' => 0, 'duration' => 280],
        'LCA' => ['price_aed' => 1120, 'airline' => 'Wizz Air', 'transfers' => 0, 'duration' => 240],
        'TIA' => ['price_aed' => 1340, 'airline' => 'Wizz Air', 'transfers' => 0, 'duration' => 320],
        'BEG' => ['price_aed' => 1490, 'airline' => 'flydubai', 'transfers' => 0, 'duration' => 340],
        'PRG' => ['price_aed' => 1850, 'airline' => 'Smartwings', 'transfers' => 0, 'duration' => 390],
        'LHR' => ['price_aed' => 2350, 'airline' => 'British Airways', 'transfers' => 0, 'duration' => 445],
        'CDG' => ['price_aed' => 2280, 'airline' => 'Air France', 'transfers' => 0, 'duration' => 435],
        'SIN' => ['price_aed' => 1950, 'airline' => 'Singapore Airlines', 'transfers' => 0, 'duration' => 440],
        'DOH' => ['price_aed' => 540, 'airline' => 'Qatar Airways', 'transfers' => 0, 'duration' => 75],
        'JED' => ['price_aed' => 690, 'airline' => 'Saudia / flydubai', 'transfers' => 0, 'duration' => 175],
        'RUH' => ['price_aed' => 640, 'airline' => 'flynas / Emirates', 'transfers' => 0, 'duration' => 130],
        'DXB' => ['price_aed' => 620, 'airline' => 'Emirates', 'transfers' => 0, 'duration' => 130],
        'AUH' => ['price_aed' => 590, 'airline' => 'Etihad Airways', 'transfers' => 0, 'duration' => 125],
        'BOM' => ['price_aed' => 680, 'airline' => 'Emirates / IndiGo', 'transfers' => 0, 'duration' => 190],
        'DEL' => ['price_aed' => 740, 'airline' => 'Emirates / Air India', 'transfers' => 0, 'duration' => 215],
        'GYD' => ['price_aed' => 890, 'airline' => 'Azerbaijan Airlines', 'transfers' => 0, 'duration' => 185],
        'TAS' => ['price_aed' => 1080, 'airline' => 'Centrum Air', 'transfers' => 0, 'duration' => 215],
        'SGN' => ['price_aed' => 1590, 'airline' => 'Vietjet / Emirates', 'transfers' => 0, 'duration' => 410],
        'SYD' => ['price_aed' => 3890, 'airline' => 'Emirates', 'transfers' => 0, 'duration' => 840],
        'MEL' => ['price_aed' => 3790, 'airline' => 'Emirates', 'transfers' => 0, 'duration' => 820],
    ];

    private const FX_FROM_AED = [
        'AED' => 1.0,
        'USD' => 0.2723,
        'INR' => 22.9,
        'GBP' => 0.214,
        'EUR' => 0.252,
    ];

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

        $fx = self::FX_FROM_AED[$intent->budgetCurrency] ?? 1.0;
        $originMultiplier = in_array($intent->originIata, ['DXB', 'AUH', 'SHJ', 'DOH'], true) ? 1.0 : 1.15;
        $fetchedAt = CarbonImmutable::now()->toIso8601String();
        $offers = [];

        foreach ($destinationIatas as $iata) {
            $dest = strtoupper($iata);
            if (! isset($airports[$dest])) {
                continue;
            }

            $meta = self::ROUTE_CATALOG[$dest] ?? [
                'price_aed' => 1450,
                'airline' => 'Partner Airline',
                'transfers' => 1,
                'duration' => 300,
            ];

            if ($intent->directOnly && $meta['transfers'] > 0) {
                continue;
            }

            $totalPrice = round($meta['price_aed'] * $originMultiplier * $intent->passengers * $fx, 2);
            $airport = $airports[$dest];

            $offers[] = new FlightOfferDTO(
                originIata: $intent->originIata,
                destinationIata: $dest,
                destinationCity: $airport->city,
                destinationCountry: $airport->country_name,
                departDate: $intent->departDate,
                returnDate: $intent->returnDate,
                price: $totalPrice,
                currency: $intent->budgetCurrency,
                airline: $meta['airline'],
                transfers: $meta['transfers'],
                durationMinutes: $meta['duration'],
                providerLink: null,
                provider: $this->name(),
                fetchedAt: $fetchedAt,
                isLive: false,
            );
        }

        usort($offers, fn (FlightOfferDTO $a, FlightOfferDTO $b): int => $a->price <=> $b->price);

        return $offers;
    }
}

