<?php

namespace App\Data;

readonly class TripRecommendationDTO
{
    /**
     * @param  array<string, mixed>  $visaRule
     * @param  array{flight: string, hotel: string, esim: string, activity: string}  $affiliateLinks
     * @param  array<string, mixed>  $destinationMeta
     * @param  array<string, array<string, mixed>>  $groupVisaBreakdown
     */
    public function __construct(
        public FlightOfferDTO $offer,
        public array $visaRule,
        public ?bool $fitsBudget,
        public array $affiliateLinks,
        public float $estimatedHotelTotal = 0.0,
        public float $estimatedVisaFee = 0.0,
        public ?float $estimatedTripTotal = null,
        public int $matchScore = 88,
        public string $matchReason = '',
        public array $destinationMeta = [],
        public array $groupVisaBreakdown = [],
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
            'estimated_hotel_total' => $this->estimatedHotelTotal,
            'estimated_visa_fee' => $this->estimatedVisaFee,
            'estimated_trip_total' => $this->estimatedTripTotal,
            'match_score' => $this->matchScore,
            'match_reason' => $this->matchReason,
            'destination_meta' => $this->destinationMeta,
            'group_visa_breakdown' => $this->groupVisaBreakdown,
        ];
    }
}
