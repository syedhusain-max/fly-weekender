<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Adapter Selection ("auto" picks live when API key/token is present)
    |--------------------------------------------------------------------------
    */
    'flight_provider' => env('TRAVEL_FLIGHT_PROVIDER', 'auto'),
    'ai_parser' => env('TRAVEL_AI_PARSER', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | Google Gemini Intent Parser Settings
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'timeout' => (int) env('GEMINI_TIMEOUT_SECONDS', 8),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 1024),
        'daily_call_cap' => (int) env('GEMINI_DAILY_CALL_CAP', 50),
        'cache_parses' => filter_var(env('GEMINI_CACHE_PARSES', true), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Travelpayouts Flight Data & Affiliate Settings
    |--------------------------------------------------------------------------
    */
    'travelpayouts' => [
        'api_token' => env('TRAVELPAYOUTS_API_TOKEN', ''),
        'marker' => env('TRAVELPAYOUTS_MARKER', 'dev-marker'),
        'timeout' => (int) env('TRAVELPAYOUTS_TIMEOUT_SECONDS', 6),
        'base_url' => env('TRAVELPAYOUTS_BASE_URL', 'https://api.travelpayouts.com'),
        'drive_script_url' => env('TRAVELPAYOUTS_DRIVE_SCRIPT_URL', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching & Defaults
    |--------------------------------------------------------------------------
    */
    'cache_ttl_seconds' => (int) env('TRAVEL_CACHE_TTL_SECONDS', 900),
    'default_currency' => env('TRAVEL_DEFAULT_CURRENCY', 'AED'),
    // Approximate rates, used only for hotel and visa estimates. Fares come priced from the partner.
    'fx_from_aed' => [
        'AED' => 1.0, 'USD' => 0.2723, 'EUR' => 0.252, 'GBP' => 0.214, 'INR' => 22.9,
        'SAR' => 1.021, 'QAR' => 0.991, 'KWD' => 0.084, 'BHD' => 0.1024, 'OMR' => 0.1048,
    ],
    'rate_limit_per_minute' => (int) env('TRAVEL_RATE_LIMIT_PER_MINUTE', 30),
    'max_query_length' => 500,
    'telemetry_token' => env('TELEMETRY_ACCESS_TOKEN', ''),
];
