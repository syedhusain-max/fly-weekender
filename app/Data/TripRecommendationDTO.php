<?php

namespace App\Data;

readonly class TripRecommendationDTO
{
    /**
     * @param  array<string, mixed>  $visaRule
     * @param  array{flight: string, hotel: string, esim: string, activity: string}  $affiliateLinks
     */
    public function __construct(
        public FlightOfferDTO $offer,
        public array $visaRule,
        public bool $fitsBudget,
        public array $affiliateLinks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'offer' => $this->offer->toArray(),
            'visa_rule' => $this->visaRule,
            'fits_budget' => $this->fitsBudget,
            'affiliate_links' => $this->affiliateLinks,
        ];
    }
}

