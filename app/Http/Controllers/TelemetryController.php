<?php

namespace App\Http\Controllers;

use App\Models\OutboundClick;
use App\Models\SearchLog;
use App\Services\AI\GeminiIntentParser;
use Illuminate\View\View;

class TelemetryController extends Controller
{
    public function index(): View
    {
        $totalSearches = SearchLog::query()->count();
        $geminiCount = SearchLog::query()->where('parser_used', 'gemini')->count();
        $fallbackCount = SearchLog::query()->where('parser_used', 'rule_fallback')->count();
        $manualCount = SearchLog::query()->where('parser_used', 'manual')->count();
        $hadFallbackCount = SearchLog::query()->where('had_fallback', true)->count();
        $avgLatencyMs = (int) round((float) (SearchLog::query()->avg('latency_ms') ?? 0));

        $totalClicks = OutboundClick::query()->count();
        $clicksByVertical = OutboundClick::query()
            ->selectRaw('vertical, COUNT(*) as total')
            ->groupBy('vertical')
            ->pluck('total', 'vertical')
            ->all();

        $searchesWithResults = SearchLog::query()->where('results_count', '>', 0)->count();
        $clickThroughRate = $totalSearches > 0 ? round(($totalClicks / $totalSearches) * 100, 1) : 0.0;
        $fallbackRate = $totalSearches > 0 ? round(($hadFallbackCount / $totalSearches) * 100, 1) : 0.0;

        $dailyGeminiCalls = GeminiIntentParser::dailyCallCount();
        $dailyGeminiCap = (int) config('travel.gemini.daily_call_cap', 50);

        $alerts = [];
        if ($totalSearches >= 5 && $fallbackRate > 20.0) {
            $alerts[] = "High AI fallback rate ({$fallbackRate}%): inspect error codes below.";
        }
        if ($dailyGeminiCap > 0 && ($dailyGeminiCalls / $dailyGeminiCap) >= 0.8) {
            $alerts[] = "Gemini free-tier daily cap approaching ({$dailyGeminiCalls} / {$dailyGeminiCap} calls today).";
        }

        $recentSearches = SearchLog::query()->latest('id')->limit(15)->get();
        $recentClicks = OutboundClick::query()->latest('id')->limit(15)->get();

        return view('travel.telemetry', [
            'totalSearches' => $totalSearches,
            'geminiCount' => $geminiCount,
            'fallbackCount' => $fallbackCount,
            'manualCount' => $manualCount,
            'hadFallbackCount' => $hadFallbackCount,
            'avgLatencyMs' => $avgLatencyMs,
            'totalClicks' => $totalClicks,
            'clicksByVertical' => $clicksByVertical,
            'searchesWithResults' => $searchesWithResults,
            'clickThroughRate' => $clickThroughRate,
            'fallbackRate' => $fallbackRate,
            'alerts' => $alerts,
            'recentSearches' => $recentSearches,
            'recentClicks' => $recentClicks,
            'dailyGeminiCalls' => $dailyGeminiCalls,
            'dailyGeminiCap' => $dailyGeminiCap,
        ]);
    }
}

