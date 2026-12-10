<?php

namespace App\Data;

use Carbon\CarbonImmutable;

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
        public ?string $departAt = null,
        public ?string $returnAt = null,
        public int $durationBackMinutes = 0,
    ) {}

    public function priceLabel(): string
    {
        return $this->price === null ? 'No live price' : number_format($this->price, 0).' '.$this->currency;
    }

    public function checkedAgoLabel(): string
    {
        if ($this->fetchedAt === '') {
            return 'Checked recently';
        }

        try {
            $mins = max(0, (int) floor(CarbonImmutable::parse($this->fetchedAt)->diffInSeconds(CarbonImmutable::now()) / 60));

            return $mins < 1 ? 'Checked just now' : "Price checked {$mins} min ago";
        } catch (\Throwable) {
            return 'Checked recently';
        }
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
     * Outbound landing time, in the offset the provider reported for departure.
     */
    public function outboundArrivalAt(): ?CarbonImmutable
    {
        $departure = $this->parseTimestamp($this->departAt);

        if ($departure === null || $this->durationMinutes <= 0) {
            return null;
        }

        return $departure->addMinutes($this->durationMinutes);
    }

    public function returnDepartureAt(): ?CarbonImmutable
    {
        return $this->parseTimestamp($this->returnAt);
    }

    private function parseTimestamp(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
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
            'depart_at' => $this->departAt,
            'return_at' => $this->returnAt,
            'duration_back_minutes' => $this->durationBackMinutes,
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
            departAt: isset($data['depart_at']) ? (string) $data['depart_at'] : null,
            returnAt: isset($data['return_at']) ? (string) $data['return_at'] : null,
            durationBackMinutes: (int) ($data['duration_back_minutes'] ?? 0),
        );
    }
}
