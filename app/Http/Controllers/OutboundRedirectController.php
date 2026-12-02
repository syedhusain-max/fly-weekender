<?php

namespace App\Http\Controllers;

use App\Models\OutboundClick;
use App\Models\SearchLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OutboundRedirectController extends Controller
{
    private const ALLOWED_HOSTS = [
        'aviasales.com',
        'www.aviasales.com',
        'search.hotellook.com',
        'www.airalo.com',
        'www.viator.com',
    ];

    private const ALLOWED_VERTICALS = ['flight', 'hotel', 'esim', 'activity'];

    public function __invoke(Request $request): RedirectResponse
    {
        $targetUrl = (string) $request->query('target', '');
        $parsed = parse_url($targetUrl);

        if (
            ! is_array($parsed)
            || ($parsed['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower((string) ($parsed['host'] ?? '')), self::ALLOWED_HOSTS, true)
        ) {
            abort(400, 'Invalid outbound partner host.');
        }

        $vertical = strtolower((string) $request->query('vertical', 'flight'));
        if (! in_array($vertical, self::ALLOWED_VERTICALS, true)) {
            $vertical = 'flight';
        }

        $rawLogId = $request->query('log_id');
        $searchLogId = is_numeric($rawLogId) && SearchLog::query()->whereKey((int) $rawLogId)->exists()
            ? (int) $rawLogId
            : null;

        OutboundClick::query()->create([
            'click_id' => Str::uuid()->toString(),
            'search_log_id' => $searchLogId,
            'partner' => substr((string) $request->query('partner', 'travelpayouts'), 0, 64),
            'vertical' => $vertical,
            'origin_iata' => strtoupper(substr((string) $request->query('origin', ''), 0, 3)) ?: null,
            'destination_iata' => strtoupper(substr((string) $request->query('dest', ''), 0, 3)) ?: null,
            'target_url' => $targetUrl,
            'marker' => substr((string) config('travel.travelpayouts.marker', 'dev-marker'), 0, 64),
            'sub_id' => substr((string) $request->query('sub_id', 'v1_direct'), 0, 128),
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'user_agent' => substr((string) $request->userAgent(), 0, 512) ?: null,
            'clicked_at' => now(),
        ]);

        return redirect()->away($targetUrl);
    }
}

