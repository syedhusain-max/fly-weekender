<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Airport extends Model
{
    protected $fillable = [
        'iata',
        'city',
        'country_code',
        'country_name',
        'name',
        'is_popular_origin',
        'lat',
        'lon',
        'airport_type',
    ];

    protected function casts(): array
    {
        return [
            'is_popular_origin' => 'boolean',
            'lat' => 'float',
            'lon' => 'float',
        ];
    }
}
