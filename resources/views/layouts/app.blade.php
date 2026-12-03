<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>document.documentElement.classList.add('js');</script>
    <title>@yield('title', 'Fly-Weekender: Visa-Aware Weekend Trip Finder')</title>
    @php
        $metaDescription = trim((string) View::yieldContent('meta_description', 'Find visa-free, visa-on-arrival, and eVisa weekend flight deals tailored to your passport and budget.'));
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="@yield('title', 'Fly-Weekender: Visa-Aware Weekend Trip Finder')">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Albert+Sans:wght@400;500;600&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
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
<body class="min-h-screen bg-paper text-ink antialiased flex flex-col">
    @php
        $liveMode = $isLiveMode ?? (
            trim((string) config('travel.gemini.api_key', '')) !== ''
            && trim((string) config('travel.travelpayouts.api_token', '')) !== ''
        );
    @endphp

    <header class="apple-nav">
        <div class="app-container h-14 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" aria-label="Fly-Weekender home" class="inline-flex items-center gap-2.5 text-ink no-underline">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="text-ink shrink-0">
                    <circle cx="12" cy="12" r="9.5" />
                    <path d="M12 2.5c2.6 2.5 4 5.8 4 9.5s-1.4 7-4 9.5c-2.6-2.5-4-5.8-4-9.5s1.4-7 4-9.5Z" />
                    <path d="M3 12h18" />
                </svg>
                <span class="font-display text-base font-semibold tracking-tight whitespace-nowrap">Fly-Weekender</span>
            </a>

            <nav aria-label="Primary navigation" class="flex items-center gap-4 sm:gap-6">
                <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'is-active' : '' }}">Finder</a>
                <a href="{{ route('telemetry') }}" class="nav-link hidden sm:inline-flex {{ request()->routeIs('telemetry') ? 'is-active' : '' }}">Telemetry</a>
                <a href="{{ route('disclosure') }}" class="nav-link {{ request()->routeIs('disclosure') ? 'is-active' : '' }}">Disclosure</a>

                <span role="status" class="hidden md:inline-flex items-center rounded-pill bg-paper-3 px-3 py-1 text-xs font-medium text-ink-2 whitespace-nowrap">
                    {{ $liveMode ? 'Live API Mode' : 'Dev Fixture Mode' }}
                </span>
            </nav>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="border-t border-rule mt-16">
        <div class="app-container py-6 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 text-xs text-muted">
            <p class="max-w-[65ch]">
                <strong class="font-semibold text-ink-2">Visa notice:</strong> Visa rules change frequently. Always verify entry requirements with the destination embassy or IATA Timatic before booking.
            </p>
            <div class="shrink-0 flex items-center gap-4">
                <a href="{{ route('telemetry') }}" class="sm:hidden text-ink-2 underline underline-offset-4 hover:text-ink whitespace-nowrap">
                    Telemetry
                </a>
                <a href="{{ route('disclosure') }}" class="text-ink-2 underline underline-offset-4 hover:text-ink whitespace-nowrap">
                    Privacy, Terms &amp; Affiliate Disclosure
                </a>
            </div>
        </div>
    </footer>
</body>
</html>
