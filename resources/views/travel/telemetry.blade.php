@extends('layouts.app')

@section('title', 'Telemetry & Attribution: Fly-Weekender')

@section('content')
<div class="app-container py-10">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-[clamp(1.75rem,3vw,2.35rem)] leading-tight tracking-[-0.025em] font-semibold text-ink">
                Observability &amp; Attribution Telemetry
            </h1>
            <p class="mt-2 text-sm sm:text-base text-ink-2">
                Live search logs, parser fallback rate, latency, and signed outbound partner clicks.
            </p>
        </div>
        <a href="{{ route('home') }}" class="btn-quiet self-start sm:self-auto">Back to finder</a>
    </div>

    {{-- Hairline KPI Ledger (Real-Data Animated Counters) --}}
    <dl class="stat-ledger mb-8">
        <div class="stat-cell">
            <dt class="text-xs font-medium text-muted">Total searches</dt>
            <dd class="mt-1 text-3xl font-semibold text-ink tabular-nums" data-count-up="{{ $totalSearches }}">
                {{ $totalSearches }}
            </dd>
            <dd class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-2 tabular-nums">
                <span>AI {{ $geminiCount }}</span>
                <span>Fallback {{ $fallbackCount }}</span>
                <span>Manual {{ $manualCount }}</span>
            </dd>
        </div>

        <div class="stat-cell">
            <dt class="text-xs font-medium text-muted">Average latency</dt>
            <dd class="mt-1 text-3xl font-semibold text-ink tabular-nums" data-count-up="{{ $avgLatencyMs }}" data-count-suffix=" ms">
                {{ $avgLatencyMs }} ms
            </dd>
            <dd class="mt-2 text-xs text-ink-2">Parse, visa filter, and flight lookup</dd>
        </div>

        <div class="stat-cell">
            <dt class="text-xs font-medium text-muted">AI fallbacks</dt>
            <dd class="mt-1 text-3xl font-semibold text-ink tabular-nums" data-count-up="{{ $hadFallbackCount }}">
                {{ $hadFallbackCount }}
            </dd>
            <dd class="mt-2 text-xs text-ink-2 tabular-nums">
                Daily cap {{ $dailyGeminiCalls }} of {{ $dailyGeminiCap }} calls
            </dd>
        </div>

        <div class="stat-cell">
            <dt class="text-xs font-medium text-muted">Outbound clicks</dt>
            <dd class="mt-1 text-3xl font-semibold text-ink tabular-nums" data-count-up="{{ $totalClicks }}">
                {{ $totalClicks }}
            </dd>
            <dd class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-ink-2 tabular-nums">
                <span>Flight {{ $clicksByVertical['flight'] ?? 0 }}</span>
                <span>Hotel {{ $clicksByVertical['hotel'] ?? 0 }}</span>
                <span>eSIM {{ $clicksByVertical['esim'] ?? 0 }}</span>
                <span>Tour {{ $clicksByVertical['activity'] ?? 0 }}</span>
            </dd>
        </div>
    </dl>

    {{-- Alerts & Conversion Funnel Bar --}}
    @if (!empty($alerts))
        <div class="mb-6 rounded-control bg-warning-tint px-5 py-3.5 text-xs sm:text-sm text-warning space-y-1">
            @foreach ($alerts as $alert)
                <p><strong class="font-semibold">Alert:</strong> {{ $alert }}</p>
            @endforeach
        </div>
    @endif

    <div class="bg-paper-3 rounded-tray px-5 py-4 mb-10 flex flex-wrap items-center justify-between gap-4 text-xs">
        <dl class="flex flex-wrap items-center gap-x-6 gap-y-2 tabular-nums">
            <div class="flex items-center gap-1.5">
                <dt class="font-semibold text-ink">Searches</dt>
                <dd class="text-ink-2">{{ $totalSearches }}</dd>
            </div>
            <div class="flex items-center gap-1.5">
                <dt class="font-semibold text-ink">With offers</dt>
                <dd class="text-ink-2">{{ $searchesWithResults }}</dd>
            </div>
            <div class="flex items-center gap-1.5">
                <dt class="font-semibold text-ink">Partner clicks</dt>
                <dd class="text-ink-2">{{ $totalClicks }}</dd>
            </div>
            <div class="flex items-center gap-1.5">
                <dt class="font-semibold text-ink">Click-through rate</dt>
                <dd class="font-semibold text-accent">{{ $clickThroughRate }}%</dd>
            </div>
            <div class="flex items-center gap-1.5">
                <dt class="font-semibold text-ink">Fallback rate</dt>
                <dd class="font-semibold {{ $fallbackRate > 20 ? 'text-warning' : 'text-success' }}">{{ $fallbackRate }}%</dd>
            </div>
        </dl>
        <span class="text-muted tabular-nums">Updated {{ now()->format('H:i:s') }}</span>
    </div>

    {{-- Recent Searches Table (Hairline Full-Width) --}}
    <section class="mb-12" data-scroll-item>
        <h2 class="text-lg font-semibold text-ink mb-3">Recent searches (latest 15)</h2>
        <div class="overflow-x-auto border-t border-rule">
            <table class="apple-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Raw query</th>
                        <th>Parser</th>
                        <th>Provider</th>
                        <th>Results</th>
                        <th>Latency</th>
                        <th>Fallback</th>
                        <th>Error code</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentSearches as $log)
                        <tr>
                            <td class="mono-code text-xs text-muted tabular-nums">#{{ $log->id }}</td>
                            <td class="text-ink max-w-md truncate">{{ $log->raw_query }}</td>
                            <td class="font-medium text-ink-2">{{ $log->parser_used }}</td>
                            <td class="text-muted">{{ $log->provider_used }}</td>
                            <td class="text-ink tabular-nums">{{ $log->results_count }}</td>
                            <td class="text-ink tabular-nums">{{ $log->latency_ms }} ms</td>
                            <td>
                                @if ($log->had_fallback)
                                    <span class="rounded-pill bg-warning-tint px-2.5 py-0.5 text-xs font-medium text-warning">Yes</span>
                                @else
                                    <span class="text-muted">No</span>
                                @endif
                            </td>
                            <td class="mono-code text-xs text-muted">{{ $log->error_code ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-muted">No searches logged yet. Run a search on the Finder page.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Recent Outbound Clicks Table (Hairline Full-Width) --}}
    <section data-scroll-item>
        <h2 class="text-lg font-semibold text-ink mb-3">Recent outbound affiliate clicks (latest 15)</h2>
        <div class="overflow-x-auto border-t border-rule">
            <table class="apple-table">
                <thead>
                    <tr>
                        <th>Route</th>
                        <th>Vertical</th>
                        <th>Partner</th>
                        <th>Marker</th>
                        <th>Sub ID</th>
                        <th>Clicked at</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentClicks as $click)
                        <tr>
                            <td class="mono-code text-xs font-medium text-ink">{{ $click->origin_iata }} to {{ $click->destination_iata }}</td>
                            <td class="font-medium text-accent">{{ ucfirst($click->vertical) }}</td>
                            <td class="text-ink-2">{{ $click->partner }}</td>
                            <td class="mono-code text-xs text-muted">{{ $click->marker }}</td>
                            <td class="mono-code text-xs text-muted">{{ $click->sub_id }}</td>
                            <td class="text-muted tabular-nums">{{ $click->clicked_at?->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-muted">No outbound clicks recorded yet. Click any flight, hotel, eSIM, or tour button on a result card.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
