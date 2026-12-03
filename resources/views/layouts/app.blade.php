<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f7f7f5">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <script>
        (function () {
            document.documentElement.classList.add('js');
            try {
                var saved = localStorage.getItem('fw_theme_v1');
                if (saved === 'dark') {
                    document.documentElement.classList.add('dark');
                    var meta = document.querySelector('meta[name="theme-color"]');
                    if (meta) meta.setAttribute('content', '#0a0b0d');
                }
            } catch (e) {}
        })();
    </script>
    <title>@yield('title', 'Fly-Weekender: Visa-Aware Weekend Trip Finder')</title>
    @php
        $metaDescription = trim((string) View::yieldContent('meta_description', 'Find visa-free, visa-on-arrival, and eVisa weekend flight deals tailored to your passport, GCC residency, and budget.'));
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="@yield('title', 'Fly-Weekender: Visa-Aware Weekend Trip Finder')">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (trim((string) config('travel.travelpayouts.drive_script_url', '')) !== '')
        <script nowprocket data-noptimize="1" data-cfasync="false" data-wpfc-render="false" seraph-accel-crit="1" data-no-defer="1" data-cmp-ab="2">
            (function () {
                var script = document.createElement("script");
                script.async = 1;
                script.setAttribute("data-cmp-ab", "2");
                script.src = @js((string) config('travel.travelpayouts.drive_script_url'));
                document.head.appendChild(script);
            })();
        </script>
    @endif
</head>
<body class="min-h-screen bg-paper text-ink antialiased flex flex-col" x-data>
    @php
        $liveMode = $isLiveMode ?? (
            trim((string) config('travel.gemini.api_key', '')) !== ''
            && trim((string) config('travel.travelpayouts.api_token', '')) !== ''
        );
    @endphp

    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 btn-primary text-xs">
        Skip to content
    </a>

    <header class="fw-header">
        <div class="app-container-wide h-14 flex items-center justify-between gap-3">
            <a href="{{ route('home') }}" aria-label="Fly-Weekender home" class="inline-flex items-center gap-2.5 text-ink no-underline shrink-0 min-h-[44px]">
                <span class="w-8 h-8 rounded-[10px] bg-accent/12 text-accent inline-flex items-center justify-center shrink-0">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9.5"/>
                        <path d="M12 2.5a14.5 14.5 0 0 0 0 19 14.5 14.5 0 0 0 0-19"/>
                        <path d="M2.5 12h19"/>
                    </svg>
                </span>
                <span translate="no" class="text-[15px] sm:text-base font-bold tracking-[-0.02em] whitespace-nowrap">Fly-Weekender</span>
            </a>

            <nav aria-label="Primary navigation" class="hidden md:flex items-center gap-1">
                <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'is-active' : '' }}">Explore</a>
                <a href="{{ route('home') }}#gcc-holidays" class="nav-link">Holidays</a>
                <a href="{{ route('telemetry') }}" class="nav-link {{ request()->routeIs('telemetry') ? 'is-active' : '' }}">Telemetry</a>
                <a href="{{ route('disclosure') }}" class="nav-link {{ request()->routeIs('disclosure') ? 'is-active' : '' }}">Disclosure</a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="$store.saved.drawerOpen = true"
                    class="btn-quiet hidden sm:inline-flex min-h-[40px] py-1.5 px-3 text-xs relative"
                    aria-label="Open saved trips"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                    </svg>
                    <span>Saved</span>
                    <span
                        x-show="$store.saved.count > 0"
                        x-text="$store.saved.count"
                        x-cloak
                        class="inline-flex items-center justify-center min-w-4 h-4 px-1 rounded-full bg-accent text-[10px] font-bold tabular-nums"
                        style="color: var(--fw-accent-ink);"
                    ></span>
                </button>

                <button
                    type="button"
                    data-theme-toggle
                    aria-label="Toggle dark mode"
                    aria-pressed="false"
                    class="w-11 h-11 sm:w-9 sm:h-9 rounded-[10px] bg-paper-2 border border-transparent inline-flex items-center justify-center text-ink-2 hover:text-ink cursor-pointer transition-colors"
                    style="box-shadow: var(--shadow-border);"
                    title="Switch light or dark theme"
                >
                    <svg class="w-4 h-4 block dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
                    </svg>
                    <svg class="w-4 h-4 hidden dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
                    </svg>
                </button>

                <span role="status" class="hidden xl:inline-flex items-center gap-1.5 rounded-full bg-paper-2 px-3 py-1.5 text-xs font-medium text-ink-2 whitespace-nowrap" style="box-shadow: var(--shadow-border);">
                    <span class="w-1.5 h-1.5 rounded-full {{ $liveMode ? 'bg-success' : 'bg-warning' }}"></span>
                    {{ $liveMode ? 'Live API Mode' : 'Dev Fixture Mode' }}
                </span>
            </div>
        </div>
    </header>

    <main id="main-content" class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-rule mt-12 pb-24 md:pb-8">
        <div class="app-container py-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs text-muted">
            <p class="max-w-[68ch] leading-relaxed">
                <strong class="font-semibold text-ink-2">Visa notice:</strong> Entry &amp; GCC residency unlock rules change frequently. Always verify requirements with the destination embassy or IATA Timatic before booking.
            </p>
            <div class="shrink-0 flex items-center gap-4">
                <a href="{{ route('telemetry') }}" class="text-ink-2 underline underline-offset-4 hover:text-ink whitespace-nowrap">
                    Telemetry
                </a>
                <a href="{{ route('disclosure') }}" class="text-ink-2 underline underline-offset-4 hover:text-ink whitespace-nowrap">
                    Privacy, Terms &amp; Affiliate Disclosure
                </a>
            </div>
        </div>
    </footer>

    {{-- Saved Shortlist Drawer (Mobile Bottom Sheet -> Desktop Side Panel) --}}
    <div
        x-show="$store.saved.drawerOpen"
        x-cloak
        @keydown.escape.window="$store.saved.drawerOpen = false"
        class="fixed inset-0 z-50 flex items-end sm:items-stretch sm:justify-end"
        role="dialog"
        aria-modal="true"
        aria-label="Saved weekend trips"
    >
        <div class="fixed inset-0 bg-black/45 backdrop-blur-xs" @click="$store.saved.drawerOpen = false"></div>
        <div class="relative z-10 w-full max-h-[86dvh] sm:max-h-none sm:h-full sm:max-w-md bg-paper-2 rounded-t-[24px] sm:rounded-none sm:border-l border-rule flex flex-col shadow-2xl overflow-hidden" style="overscroll-behavior: contain;">
            <div class="sm:hidden flex justify-center pt-2.5 pb-1">
                <span class="w-9 h-1 rounded-full bg-paper-3"></span>
            </div>

            <div class="px-5 py-3.5 sm:py-4 border-b border-rule flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-ink tracking-[-0.02em]">Saved Shortlist</h2>
                    <p class="text-xs text-muted">Stored on this device for quick comparison.</p>
                </div>
                <button
                    type="button"
                    @click="$store.saved.drawerOpen = false"
                    class="w-11 h-11 rounded-full bg-paper-3 text-ink-2 hover:text-ink inline-flex items-center justify-center cursor-pointer"
                    aria-label="Close saved drawer"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                    </svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-3" style="overscroll-behavior: contain;">
                <template x-if="$store.saved.items.length === 0">
                    <div class="text-center py-10 px-4 rounded-[14px] bg-paper-3/60 border border-rule">
                        <p class="text-sm font-semibold text-ink">No trips saved yet</p>
                        <p class="mt-1 text-xs text-muted leading-relaxed">Tap the heart icon on any weekend destination card to save it here.</p>
                    </div>
                </template>

                <template x-for="item in $store.saved.items" :key="item.key">
                    <div class="fw-surface-card p-2.5 flex gap-3 items-start">
                        <div class="w-16 h-16 rounded-[8px] overflow-hidden bg-paper-3 shrink-0 content-image">
                            <img :src="item.photo" :alt="item.city" width="64" height="64" class="w-full h-full object-cover" loading="lazy">
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-bold text-sm text-ink truncate">
                                    <span x-text="item.city"></span>
                                    <span class="mono-code text-xs font-medium text-muted" x-text="'(' + item.iata + ')'"></span>
                                </p>
                                <button
                                    type="button"
                                    @click="$store.saved.remove(item.key)"
                                    class="w-8 h-8 -mt-1 -mr-1 rounded-lg text-muted hover:text-danger inline-flex items-center justify-center cursor-pointer shrink-0"
                                    aria-label="Remove trip"
                                >
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                                    </svg>
                                </button>
                            </div>
                            <p class="text-xs text-muted mt-0.5 truncate" x-text="item.visaLabel + ' · ' + item.dates"></p>
                            <div class="mt-2 flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-accent tabular-nums" x-text="item.priceLabel"></span>
                                <a :href="item.flightUrl" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-ink underline underline-offset-2 hover:text-accent">
                                    View flight
                                </a>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="p-4 border-t border-rule flex items-center justify-between gap-3 bg-paper-2" style="padding-bottom: max(1rem, env(safe-area-inset-bottom));" x-show="$store.saved.items.length > 0">
                <button
                    type="button"
                    @click="$store.saved.clear()"
                    class="min-h-[40px] px-2 text-xs font-medium text-muted hover:text-danger cursor-pointer"
                >Clear all</button>
                <a
                    :href="'https://wa.me/?text=' + encodeURIComponent('Fly-Weekender Shortlist:\n' + $store.saved.items.map(i => '- ' + i.city + ' (' + i.iata + ', ' + i.visaLabel + ') - ' + i.priceLabel + ' (' + i.dates + ')').join('\n') + '\n' + window.location.origin)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-primary py-2.5 px-4 text-xs"
                >
                    Share on WhatsApp
                </a>
            </div>
        </div>
    </div>

    {{-- Native Mobile Bottom Tab Bar (Zero Horizontal Overflow, 4 Tabs Max) --}}
    <nav aria-label="App navigation" class="fw-mobile-tabbar md:hidden">
        <button
            type="button"
            @click="if (window.location.pathname !== '/') { window.location.href = '{{ route('home') }}'; } else { $store.ui.setTab('explore'); }"
            :class="$store.ui.tab === 'explore' && {{ request()->routeIs('home') ? 'true' : 'false' }} ? 'fw-tab-item is-active' : 'fw-tab-item'"
        >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
            </svg>
            <span>Explore</span>
        </button>

        <button
            type="button"
            @click="if (window.location.pathname !== '/') { window.location.href = '{{ route('home') }}#gcc-holidays'; } else { $store.ui.setTab('holidays'); }"
            :class="$store.ui.tab === 'holidays' && {{ request()->routeIs('home') ? 'true' : 'false' }} ? 'fw-tab-item is-active' : 'fw-tab-item'"
        >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>
            </svg>
            <span>Holidays</span>
        </button>

        <button
            type="button"
            @click="$store.saved.drawerOpen = true"
            :class="$store.saved.drawerOpen ? 'fw-tab-item is-active' : 'fw-tab-item'"
        >
            <span class="relative inline-flex">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                </svg>
                <span
                    x-show="$store.saved.count > 0"
                    x-text="$store.saved.count"
                    x-cloak
                    class="absolute -top-1.5 -right-2.5 min-w-4 h-4 px-1 rounded-full bg-accent text-[10px] font-bold inline-flex items-center justify-center tabular-nums"
                    style="color: var(--fw-accent-ink);"
                ></span>
            </span>
            <span>Saved</span>
        </button>

        <button
            type="button"
            @click="if (window.location.pathname !== '/') { window.location.href = '{{ route('home') }}?mode=manual'; } else { $store.ui.openFilters(); }"
            :class="$store.ui.filterSheetOpen ? 'fw-tab-item is-active' : 'fw-tab-item'"
        >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 7h-9"/><path d="M14 17H5"/><circle cx="17" cy="17" r="3"/><circle cx="7" cy="7" r="3"/>
            </svg>
            <span>Passport</span>
        </button>
    </nav>
</body>
</html>
