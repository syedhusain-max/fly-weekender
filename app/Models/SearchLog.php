<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SearchLog extends Model
{
    protected $fillable = [
        'raw_query',
        'parser_used',
        'ai_parsed_json',
        'validated_json',
        'latency_ms',
        'prompt_tokens',
        'output_tokens',
        'provider_used',
        'results_count',
        'had_fallback',
        'error_code',
    ];

    protected function casts(): array
    {
        return [
            'ai_parsed_json' => 'array',
            'validated_json' => 'array',
            'latency_ms' => 'integer',
            'prompt_tokens' => 'integer',
            'output_tokens' => 'integer',
            'results_count' => 'integer',
            'had_fallback' => 'boolean',
        ];
    }

    public function outboundClicks(): HasMany
    {
        return $this->hasMany(OutboundClick::class);
    }
}

