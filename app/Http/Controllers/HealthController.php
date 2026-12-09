<?php

namespace App\Http\Controllers;

use App\Models\Airport;
use App\Models\VisaRule;
use App\Services\AI\GeminiIntentParser;
use App\Services\Flights\TravelpayoutsFlightProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $airports = Airport::query()->count();
            $visaRules = VisaRule::query()->count();
            $ok = $airports > 0 && $visaRules > 0;

            return response()->json([
                'status' => $ok ? 'ok' : 'degraded',
                'app' => (string) config('app.name', 'Fly-Weekender'),
                'airports' => $airports,
                'visa_rules' => $visaRules,
                'daily_gemini_calls' => GeminiIntentParser::dailyCallCount(),
                'daily_gemini_cap' => (int) config('travel.gemini.daily_call_cap', 50),
                'gemini_status' => trim((string) config('travel.gemini.api_key', '')) === ''
                    ? 'no_key'
                    : Cache::get(GeminiIntentParser::STATUS_CACHE_KEY, 'not_called_yet'),
                'fare_partner' => trim((string) config('travel.travelpayouts.api_token', '')) === ''
                    ? 'no_token'
                    : Cache::get(TravelpayoutsFlightProvider::STATUS_CACHE_KEY, 'not_called_yet'),
                'timestamp' => now()->toIso8601String(),
            ], $ok ? 200 : 503);
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'app' => (string) config('app.name', 'Fly-Weekender'),
                'timestamp' => now()->toIso8601String(),
            ], 503);
        }
    }
}
