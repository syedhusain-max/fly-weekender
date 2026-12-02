<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundClick extends Model
{
    protected $fillable = [
        'click_id',
        'search_log_id',
        'partner',
        'vertical',
        'origin_iata',
        'destination_iata',
        'target_url',
        'marker',
        'sub_id',
        'ip_hash',
        'user_agent',
        'clicked_at',
    ];

    protected function casts(): array
    {
        return [
            'clicked_at' => 'datetime',
        ];
    }

    public function searchLog(): BelongsTo
    {
        return $this->belongsTo(SearchLog::class);
    }
}

