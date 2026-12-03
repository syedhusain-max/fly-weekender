<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0d9488">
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
    <link rel="preconnect" href="https://api.fontshare.com" crossorigin>
    <link href="https://api.fontshare.com/v2/css?f[]=satoshi@500,700,900&display=swap" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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

    <header class="fw-header">
        <div class="app-container-wide h-16 flex items-center justify-between gap-3">
            <a href="{{ route('home') }}" aria-label="Fly-Weekender home" class="inline-flex items-center gap-2.5 text-ink no-underline shrink-0">
                <span class="w-8 h-8 rounded-xl bg-accent/15 text-accent inline-flex items-center justify-center shrink-0">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/>
                    </svg>
                </span>
                <span class="font-display text-base sm:text-lg font-bold tracking-tight whitespace-nowrap">Fly-Weekender</span>
            </a>

            <nav aria-label="Primary navigation" class="flex items-center gap-1.5 sm:gap-2.5">
                <a href="{{ route('home') }}" class="nav-link hidden md:inline-flex {{ request()->routeIs('home') ? 'is-active' : '' }}">Explore</a>
                <a href="{{ route('home') }}#gcc-holidays" class="nav-link hidden lg:inline-flex">GCC Holidays</a>
                <a href="{{ route('telemetry') }}" class="nav-link hidden sm:inline-flex {{ request()->routeIs('telemetry') ? 'is-active' : '' }}">Telemetry</a>
                <a href="{{ route('disclosure') }}" class="nav-link hidden md:inline-flex {{ request()->routeIs('disclosure') ? 'is-active' : '' }}">Disclosure</a>

                <button
                    type="button"
                    @click="$store.saved.drawerOpen = true"
                    class="btn-quiet py-1.5 px-3 text-xs relative"
                    aria-label="Open saved trips"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                    </svg>
                    <span class="hidden sm:inline">Saved</span>
                    <span
                        x-show="$store.saved.count > 0"
                        x-text="$store.saved.count"
                        x-cloak
                        class="inline-flex items-center justify-center min-w-4 h-4 px-1 rounded-full bg-accent text-white dark:text-slate-950 text-[10px] font-bold tabular-nums"
                    ></span>
                </button>

                <button
                    type="button"
                    data-theme-toggle
                    aria-label="Toggle dark mode"
                    aria-pressed="false"
                    class="w-9 h-9 rounded-full bg-paper-3 border border-rule inline-flex items-center justify-center text-ink-2 hover:text-ink cursor-pointer transition-colors"
                    title="Switch Daylight / Dark theme"
                >
                    <svg class="w-4 h-4 block dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
                    </svg>
                    <svg class="w-4 h-4 hidden dark:block text-amber-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
                    </svg>
                </button>

                <span role="status" class="hidden xl:inline-flex items-center gap-1.5 rounded-pill bg-paper-3 border border-rule px-3 py-1 text-xs font-medium text-ink-2 whitespace-nowrap">
                    <span class="w-1.5 h-1.5 rounded-full {{ $liveMode ? 'bg-success' : 'bg-warning' }}"></span>
                    {{ $liveMode ? 'Live API Mode' : 'Dev Fixture Mode' }}
                </span>
            </nav>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-rule mt-16 pb-24 md:pb-8">
        <div class="app-container py-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 text-xs text-muted">
            <p class="max-w-[68ch]">
                <strong class="font-semibold text-ink-2">Visa notice:</strong> Visa &amp; GCC residency unlock rules change frequently. Always verify entry requirements with the destination embassy or IATA Timatic before booking.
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

    {{-- Saved Trips Slide-Over Shortlist Drawer --}}
    <div
        x-show="$store.saved.drawerOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end"
        role="dialog"
        aria-modal="true"
        aria-label="Saved weekend trips"
    >
        <div class="fixed inset-0 bg-slate-950/50 backdrop-blur-xs" @click="$store.saved.drawerOpen = false"></div>
        <div class="relative z-10 w-full max-w-md bg-paper-2 border-l border-rule h-full flex flex-col shadow-2xl">
            <div class="px-5 py-4 border-b border-rule flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-lg font-bold text-ink">Saved Shortlist</h2>
                    <p class="text-xs text-muted">Stored locally on your device for quick comparison.</p>
                </div>
                <button
                    type="button"
                    @click="$store.saved.drawerOpen = false"
                    class="w-8 h-8 rounded-full bg-paper-3 text-ink-2 hover:text-ink inline-flex items-center justify-center cursor-pointer"
                    aria-label="Close saved drawer"
                >&times;</button>
            </div>

            <div class="flex-1 overflow-y-auto p-5 space-y-3">
                <template x-if="$store.saved.items.length === 0">
                    <div class="text-center py-12 px-4 rounded-2xl bg-paper-3/60 border border-rule">
                        <p class="text-sm font-semibold text-ink">No trips shortlisted yet</p>
                        <p class="mt-1 text-xs text-muted">Tap the heart icon on any weekend destination card to save it here and share with friends.</p>
                    </div>
                </template>

                <template x-for="item in $store.saved.items" :key="item.key">
                    <div class="rounded-2xl border border-rule bg-paper p-3.5 flex gap-3 items-start">
                        <div class="w-16 h-16 rounded-xl overflow-hidden bg-paper-3 shrink-0">
                            <img :src="item.photo" :alt="item.city" class="w-full h-full object-cover" loading="lazy">
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="font-display font-bold text-sm text-ink truncate">
                                    <span x-text="item.flag"></span>
                                    <span x-text="item.city"></span>
                                    <span class="mono-code text-xs text-muted" x-text="'(' + item.iata + ')'"></span>
                                </p>
                                <button
                                    type="button"
                                    @click="$store.saved.remove(item.key)"
                                    class="text-xs text-muted hover:text-danger cursor-pointer"
                                    aria-label="Remove trip"
                                >&times;</button>
                            </div>
                            <p class="text-xs text-muted mt-0.5" x-text="item.visaLabel + ' · ' + item.dates"></p>
                            <div class="mt-2 flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-accent tabular-nums" x-text="item.priceLabel"></span>
                                <a :href="item.flightUrl" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-ink underline underline-offset-2 hover:text-accent">
                                    View flight &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="p-4 border-t border-rule flex items-center justify-between gap-3" x-show="$store.saved.items.length > 0">
                <button
                    type="button"
                    @click="$store.saved.clear()"
                    class="text-xs font-medium text-muted hover:text-danger cursor-pointer"
                >Clear all</button>
                <a
                    :href="'https://wa.me/?text=' + encodeURIComponent('My Fly-Weekender Shortlist:\n' + $store.saved.items.map(i => '• ' + i.flag + ' ' + i.city + ' (' + i.visaLabel + ') — ' + i.priceLabel + ' (' + i.dates + ')').join('\n') + '\nExplore at ' + window.location.origin)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-primary py-2 px-4 text-xs"
                >
                    Share shortlist on WhatsApp
                </a>
            </div>
        </div>
    </div>

    {{-- Mobile Floating Bottom Navigation Dock (Native PWA feel) --}}
    <nav aria-label="Mobile navigation" class="fw-mobile-dock">
        <a href="{{ route('home') }}" class="fw-dock-item {{ request()->routeIs('home') ? 'is-active' : '' }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
            </svg>
            <span>Explore</span>
        </a>
        <a href="{{ route('home') }}#gcc-holidays" class="fw-dock-item">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>
            </svg>
            <span>Holidays</span>
        </a>
        <button type="button" @click="$store.saved.drawerOpen = true" class="fw-dock-item">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
            </svg>
            <span>Saved <span x-show="$store.saved.count > 0" x-text="'(' + $store.saved.count + ')'" x-cloak></span></span>
        </button>
        <a href="{{ route('home') }}#passport-settings" class="fw-dock-item">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect width="14" height="20" x="5" y="2" rx="2"/><circle cx="12" cy="11" r="3"/><path d="M9 17h6"/>
            </svg>
            <span>Passport</span>
        </a>
    </nav>
</body>
</html>
