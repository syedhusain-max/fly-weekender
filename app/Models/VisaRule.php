<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisaRule extends Model
{
    public const STATUS_VISA_FREE = 'visa_free';
    public const STATUS_VISA_ON_ARRIVAL = 'visa_on_arrival';
    public const STATUS_EVISA = 'evisa';
    public const STATUS_VISA_REQUIRED = 'visa_required';

    protected $fillable = [
        'passport_country',
        'destination_country',
        'destination_iata',
        'status',
        'max_stay_days',
        'official_fee_amount',
        'official_fee_currency',
        'fee_source_url',
        'fee_verified_at',
        'notes',
        'source_url',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'max_stay_days' => 'integer',
            'official_fee_amount' => 'float',
            'verified_at' => 'date',
            'fee_verified_at' => 'date',
        ];
    }
}

