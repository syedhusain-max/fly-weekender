<?php

namespace App\Data;

readonly class FlightOfferDTO
{
    public function __construct(
        public string $originIata,
        public string $destinationIata,
        public string $destinationCity,
        public string $destinationCountry,
        public string $departDate,
        public string $returnDate,
        public ?float $price,
        public string $currency,
        public string $airline,
        public int $transfers,
        public int $durationMinutes,
        public ?string $providerLink,
        public string $provider,
        public string $fetchedAt,
        public bool $isLive,
    ) {}

    public function priceLabel(): string
    {
        return $this->price === null ? 'Check price' : number_format($this->price, 0).' '.$this->currency;
    }

    public function durationLabel(): string
    {
        if ($this->durationMinutes <= 0) {
            return '';
        }

        $hours = intdiv($this->durationMinutes, 60);
        $mins = $this->durationMinutes % 60;

        if ($hours <= 0) {
            return "{$mins}m";
        }

        return $mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'origin_iata' => $this->originIata,
            'destination_iata' => $this->destinationIata,
            'destination_city' => $this->destinationCity,
            'destination_country' => $this->destinationCountry,
            'depart_date' => $this->departDate,
            'return_date' => $this->returnDate,
            'price' => $this->price,
            'currency' => $this->currency,
            'airline' => $this->airline,
            'transfers' => $this->transfers,
            'duration_minutes' => $this->durationMinutes,
            'provider_link' => $this->providerLink,
            'provider' => $this->provider,
            'fetched_at' => $this->fetchedAt,
            'is_live' => $this->isLive,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            originIata: (string) $data['origin_iata'],
            destinationIata: (string) $data['destination_iata'],
            destinationCity: (string) $data['destination_city'],
            destinationCountry: (string) $data['destination_country'],
            departDate: (string) $data['depart_date'],
            returnDate: (string) $data['return_date'],
            price: isset($data['price']) ? (float) $data['price'] : null,
            currency: (string) $data['currency'],
            airline: (string) $data['airline'],
            transfers: (int) $data['transfers'],
            durationMinutes: (int) $data['duration_minutes'],
            providerLink: isset($data['provider_link']) ? (string) $data['provider_link'] : null,
            provider: (string) $data['provider'],
            fetchedAt: (string) $data['fetched_at'],
            isLive: (bool) $data['is_live'],
        );
    }
}
