<?php

namespace App\Http\Controllers;

use App\Models\Airport;
use App\Models\VisaRule;
use App\Services\AI\GeminiIntentParser;
use App\Services\Flights\DuffelFlightProvider;
use Illuminate\Http\JsonResponse;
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
            $marker = trim((string) config('travel.travelpayouts.marker', ''), " \t\n\r\0\x0B\"'");

            return response()->json([
                'status' => $ok ? 'ok' : 'degraded',
                'app' => (string) config('app.name', 'Fly-Weekender'),
                'airports' => $airports,
                'visa_rules' => $visaRules,
                'daily_gemini_calls' => GeminiIntentParser::dailyCallCount(),
                'daily_gemini_cap' => (int) config('travel.gemini.daily_call_cap', 50),
                'gemini_status' => GeminiIntentParser::healthStatus(),
                'fare_status' => [
                    'duffel' => DuffelFlightProvider::healthStatus(),
                    'travelpayouts_links' => [
                        'marker_configured' => $marker !== '' && $marker !== 'dev-marker',
                    ],
                ],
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
