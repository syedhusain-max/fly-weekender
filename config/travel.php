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
        'retry_model' => env('GEMINI_RETRY_MODEL', 'gemini-3.1-flash-lite'),
        'timeout' => (int) env('GEMINI_TIMEOUT_SECONDS', 8),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 1024),
        'daily_call_cap' => (int) env('GEMINI_DAILY_CALL_CAP', 50),
        'cache_parses' => filter_var(env('GEMINI_CACHE_PARSES', true), FILTER_VALIDATE_BOOL),
    ],

    /*
    |--------------------------------------------------------------------------
    | Duffel Live Flights API Settings (Only Live Price Source)
    |--------------------------------------------------------------------------
    */
    'duffel' => [
        'access_token' => env('DUFFEL_ACCESS_TOKEN', ''),
        'base_url' => env('DUFFEL_BASE_URL', 'https://api.duffel.com'),
        'version' => env('DUFFEL_API_VERSION', 'v2'),
        'supplier_timeout_ms' => (int) env('DUFFEL_SUPPLIER_TIMEOUT_MS', 4500),
        'timeout_seconds' => (float) env('DUFFEL_TIMEOUT_SECONDS', 6.5),
        'max_destinations_per_search' => max(1, min(10, (int) env('DUFFEL_MAX_DESTINATIONS_PER_SEARCH', 6))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Travelpayouts Affiliate Booking Link Settings (Links Only — Not Fares)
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
    'fare_cache_ttl_seconds' => max(600, min(900, (int) env('TRAVEL_FARE_CACHE_TTL_SECONDS', 900))),
    'default_currency' => env('TRAVEL_DEFAULT_CURRENCY', 'AED'),
    'rate_limit_per_minute' => (int) env('TRAVEL_RATE_LIMIT_PER_MINUTE', 30),
    'max_query_length' => 500,
    'telemetry_token' => env('TELEMETRY_ACCESS_TOKEN', ''),

    /*
    |--------------------------------------------------------------------------
    | Launch Gate Attestation
    |--------------------------------------------------------------------------
    | Date (YYYY-MM-DD) a human last ran the manual mobile + desktop end-to-end test.
    | Read by travel:preflight; counts as READY for 30 days.
    */
    'e2e_attested_at' => env('TRAVEL_E2E_ATTESTED_AT'),
];
