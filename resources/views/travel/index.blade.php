@extends('layouts.app')

@section('title', $seoTitle ?? 'Fly-Weekender: Visa-Aware Weekend Trip Finder')
@if (!empty($seoDescription))
    @section('meta_description', $seoDescription)
@endif

@section('content')
@php
    $intent = $result['intent'] ?? null;
    $recommendations = $result['recommendations'] ?? [];
    $targetCheck = $result['target_check'] ?? null;
    $bestPick = $result['best_pick'] ?? null;

    $activeOrigin = $intent?->originIata ?? strtoupper((string) request('origin_iata', 'DXB'));
    $activePassport = $intent?->passportCountry ?? strtoupper((string) request('passport_country', 'IN'));
    $activeDepart = $intent?->departDate ?? (string) request('depart_date', now()->next(\Carbon\CarbonInterface::FRIDAY)->toDateString());
    $activeDays = $intent?->tripDays ?? (int) request('trip_days', 3);
    $activeBudget = $intent?->budgetAmount ?? (request('budget_amount') !== null && request('budget_amount') !== '' ? (float) request('budget_amount') : null);
    $activeCurrency = $intent?->budgetCurrency ?? strtoupper((string) request('budget_currency', 'AED'));
    $activeVisaPref = $intent?->visaPreference ?? (string) request('visa_preference', 'any_eligible');
    $activeDirect = $intent?->directOnly ?? request()->boolean('direct_only');
    $activePassengers = $intent?->passengers ?? (int) request('passengers', 1);
    $activeGccResidency = $intent?->hasGccResidency ?? request()->boolean('has_gcc_residency');
    $activeUsUkSchengen = $intent?->hasUsUkSchengenVisa ?? request()->boolean('has_us_uk_schengen');
    $activeCompanions = $intent?->companionPassports ?? (array) request('companion_passports', []);
    $activeVibe = $intent?->vibe ?? (trim((string) request('vibe', '')) ?: null);
    $selectedHoliday = null;
    if ($intent && request('holiday') === '1') {
        foreach ($holidays as $holiday) {
            if ($holiday['origin_iata'] === $activeOrigin && $holiday['depart_date'] === $activeDepart && $holiday['trip_days'] === $activeDays) {
                $selectedHoliday = $holiday;
                break;
            }
        }
    }

    $baseManualParams = [
        'mode' => 'manual',
        'target_country' => $intent?->targetCountry,
        'target_iata' => $intent?->targetIata,
        'origin_iata' => $activeOrigin,
        'passport_country' => $activePassport,
        'depart_date' => $activeDepart,
        'trip_days' => $activeDays,
        'budget_amount' => $activeBudget,
        'budget_currency' => $activeCurrency,
        'visa_preference' => $activeVisaPref,
        'direct_only' => $activeDirect ? 1 : 0,
        'passengers' => $activePassengers,
        'has_gcc_residency' => $activeGccResidency ? 1 : 0,
        'has_us_uk_schengen' => $activeUsUkSchengen ? 1 : 0,
        'companion_passports' => $activeCompanions,
        'vibe' => $activeVibe,
    ];

    $buildFilterUrl = static function (array $overrides) use ($baseManualParams): string {
        $params = array_merge($baseManualParams, $overrides);
        $params = array_filter($params, static fn ($v) => $v !== null && $v !== '' && $v !== []);
        return route('home', $params);
    };

    $visaLabels = [
        'visa_free' => 'Visa-Free',
        'visa_on_arrival' => 'Visa on Arrival',
        'evisa' => 'eVisa',
        'visa_required' => 'Visa Required',
    ];
@endphp

<div
    x-data="{
        query: @js($rawQuery),
        isSearching: false,
        hasGccResidency: @js($activeGccResidency),
        hasUsUkSchengen: @js($activeUsUkSchengen),
        companions: @js($activeCompanions),
        mobileView: 'list',
        searching: false,
        toggleCompanion(code) {
            if (this.companions.includes(code)) {
                this.companions = this.companions.filter(c => c !== code);
            } else if (this.companions.length < 3) {
                this.companions.push(code);
            }
        },
        useSample(text) {
            this.query = text;
            this.$nextTick(() => {
                if (this.$refs.nlForm) this.$refs.nlForm.requestSubmit();
            });
        },
        setMobileView(v) {
            this.mobileView = v;
            if (v === 'map' && window.fwInvalidateMap) {
                window.fwInvalidateMap();
            }
        }
    }"
    @submit="searching = true"
    @pageshow.window="if ($event.persisted) searching = false"
>
    <div
        x-show="searching"
        x-cloak
        x-effect="document.documentElement.classList.toggle('overflow-hidden', searching)"
        role="status"
        aria-live="polite"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-paper/92 backdrop-blur-sm"
    >
        <template x-if="searching">
            <x-skipvisa-loader />
        </template>
    </div>

    {{-- ===================================================================== --}}
    {{-- EXPLORE TAB VIEW (LANDING SEARCH + RESULTS SPLIT EXPLORER)            --}}
    {{-- ===================================================================== --}}
    <div :class="$store.ui.tab === 'holidays' ? 'hidden md:block' : 'block'">
        @if ($result === null)
            {{-- LANDING HERO & CONCENTRIC SEARCH COMPOSER --}}
            <section class="pt-6 pb-8 sm:pt-12 sm:pb-12 border-b border-rule">
                <div class="app-container space-y-8 sm:space-y-10">
                    <div class="max-w-3xl space-y-4">
                        <h1 class="text-[1.7rem] sm:text-4xl lg:text-[2.65rem] font-bold tracking-[-0.03em] leading-[1.1] text-ink text-balance">
                            Find where your passport can fly this weekend.
                        </h1>

                        <p class="hidden sm:block text-base text-ink-2 leading-relaxed max-w-[60ch]">
                            Visa-free, VOA, and eVisa weekend trips from Dubai, Abu Dhabi, Riyadh, and Doha.
                        </p>

                        {{-- Concentric Search Composer --}}
                        <form x-ref="nlForm" method="GET" action="{{ route('home') }}" @submit="isSearching = true" class="fw-composer">
                            <input type="hidden" name="origin_iata" value="{{ $activeOrigin }}">
                            <input type="hidden" name="passport_country" value="{{ $activePassport }}">
                            <input type="hidden" name="has_gcc_residency" :value="hasGccResidency ? 1 : 0">
                            <input type="hidden" name="has_us_uk_schengen" :value="hasUsUkSchengen ? 1 : 0">
                            <template x-for="cp in companions" :key="'nl-' + cp">
                                <input type="hidden" name="companion_passports[]" :value="cp">
                            </template>

                            {{-- Compact Tactile Passport & Residency Controls --}}
                            <div class="flex items-center gap-1.5 overflow-x-auto fw-scroll-x px-2 pt-1 pb-2.5 border-b border-rule">
                                <button
                                    type="button"
                                    @click="$store.ui.openFilters()"
                                    class="fw-chip shrink-0 text-xs font-semibold text-ink"
                                >
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M20 7h-9"/><path d="M14 17H5"/><circle cx="17" cy="17" r="3"/><circle cx="7" cy="7" r="3"/>
                                    </svg>
                                    <span>{{ $activeOrigin }} &middot; Passport {{ $activePassport }}</span>
                                    <span x-show="companions.length > 0" x-text="'+' + companions.length" x-cloak class="text-accent"></span>
                                </button>

                                <button
                                    type="button"
                                    @click="hasGccResidency = !hasGccResidency"
                                    :class="hasGccResidency ? 'fw-chip fw-chip-amber is-active shrink-0 text-xs' : 'fw-chip shrink-0 text-xs'"
                                    :aria-pressed="hasGccResidency.toString()"
                                >
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect width="18" height="14" x="3" y="5" rx="2"/><path d="M7 15h4"/><path d="M15 11h2"/><path d="M7 11h4"/>
                                    </svg>
                                    <span>UAE / GCC Residency</span>
                                </button>

                                <button
                                    type="button"
                                    @click="hasUsUkSchengen = !hasUsUkSchengen"
                                    :class="hasUsUkSchengen ? 'fw-chip is-active shrink-0 text-xs' : 'fw-chip shrink-0 text-xs'"
                                    :aria-pressed="hasUsUkSchengen.toString()"
                                >
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>
                                    </svg>
                                    <span>US / UK / Schengen Visa</span>
                                </button>
                            </div>

                            <div class="fw-composer-inner flex flex-col sm:flex-row sm:items-center gap-2 pt-2.5 px-1.5 pb-1">
                                <div class="flex items-start gap-2.5 flex-1 min-w-0 px-1">
                                    <svg class="w-5 h-5 text-muted shrink-0 mt-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                    </svg>
                                    <textarea
                                        name="q"
                                        rows="2"
                                        data-spotlight-input
                                        autocomplete="off"
                                        x-model="query"
                                        @keydown.enter.prevent="if (!$event.shiftKey && query.trim()) $refs.nlForm.requestSubmit()"
                                        placeholder="Dubai with Indian passport, 3 days off, budget 1500 AED…"
                                        aria-label="Describe your weekend trip"
                                        class="w-full resize-none bg-transparent text-base text-ink placeholder:text-muted focus:outline-none leading-snug"
                                    ></textarea>
                                </div>
                                <button type="submit" :disabled="isSearching" class="btn-primary shrink-0 w-full sm:w-auto min-h-[46px] disabled:opacity-75">
                                    <span x-show="!isSearching">Find Trips</span>
                                    <span x-show="isSearching" x-cloak>Checking live fares…</span>
                                    <svg x-show="!isSearching" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                                    </svg>
                                </button>
                            </div>
                            <div x-show="isSearching" x-cloak class="px-2.5 pt-2 pb-1 text-xs text-ink-2 flex items-center gap-2">
                                <span class="inline-block w-2 h-2 rounded-full bg-accent animate-pulse"></span>
                                <span>Parsing with Gemini &rarr; Checking visa rules &rarr; Fetching live Duffel fares…</span>
                            </div>
                        </form>

                        {{-- Quick Prompt Suggestions --}}
                        <div class="flex gap-2 overflow-x-auto sm:flex-wrap fw-scroll-x pb-1">
                            @foreach ($sampleQueries as $sample)
                                <button
                                    type="button"
                                    @click="useSample(@js($sample))"
                                    class="fw-prompt-chip shrink-0 sm:shrink max-w-[270px] sm:max-w-none"
                                >
                                    <svg class="w-3.5 h-3.5 text-accent shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                                    </svg>
                                    <span class="line-clamp-2 sm:line-clamp-none">{{ $sample }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Popular Weekend Destinations (Concentric 16px/8px Photo Cards) --}}
                    <div class="space-y-3.5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-lg sm:text-xl font-bold tracking-[-0.02em] text-ink">
                                Popular from Middle East hubs
                            </h2>
                            <button
                                type="button"
                                @click="$store.ui.openFilters()"
                                class="text-xs font-semibold text-accent hover:underline cursor-pointer min-h-[36px] px-1"
                            >
                                All filters
                            </button>
                        </div>

                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            @foreach ($featuredShowcase as $iata => $spot)
                                <a
                                    href="{{ route('home', array_filter(['mode' => 'manual', 'origin_iata' => 'DXB', 'passport_country' => $activePassport, 'trip_days' => 3, 'has_gcc_residency' => 1, 'target_iata' => $iata, 'target_country' => $spot['country_code'] ?? null], fn ($value) => $value !== null)) }}"
                                    class="fw-photo-card group no-underline"
                                >
                                    <div class="fw-card-media" style="background: {{ $spot['gradient'] }};">
                                        <img
                                            src="{{ $spot['photo'] }}"
                                            alt="{{ $spot['city'] }}, {{ $spot['country'] }}"
                                            width="640"
                                            height="400"
                                            class="w-full h-full object-cover"
                                            loading="eager"
                                            onerror="this.style.display='none'"
                                        >
                                        <div class="absolute top-2 left-2">
                                            <span class="fw-media-badge fw-badge-unlock mono-code">{{ $iata }}</span>
                                        </div>
                                    </div>
                                    <div class="p-2 pt-2.5 space-y-0.5">
                                        <div class="flex items-center justify-between gap-1.5">
                                            <h3 class="text-sm sm:text-base font-bold text-ink truncate">{{ $spot['city'] }}</h3>
                                            <span class="text-[11px] font-medium text-muted shrink-0">{{ $spot['country'] }}</span>
                                        </div>
                                        <p class="text-xs text-ink-2 line-clamp-1">{{ $spot['tagline'] }}</p>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>
        @else
            {{-- COMPACT STICKY SEARCH / TRIP SUMMARY HEADER (RESULTS MODE) --}}
            <section class="bg-paper-2 border-b border-rule py-3 sm:py-4">
                <div class="app-container-wide space-y-3">
                    <div class="flex flex-col lg:flex-row lg:items-center gap-2.5">
                        {{-- Responsive Inline Search Input (Visible on BOTH Mobile & Desktop) --}}
                        <form x-ref="nlForm" method="GET" action="{{ route('home') }}" class="flex flex-1 items-center gap-2 rounded-[12px] bg-paper px-3 sm:px-3.5 py-1.5 focus-within:ring-2 focus-within:ring-accent" style="box-shadow: var(--shadow-border);">
                            <input type="hidden" name="origin_iata" value="{{ $activeOrigin }}">
                            <input type="hidden" name="passport_country" value="{{ $activePassport }}">
                            <input type="hidden" name="has_gcc_residency" :value="hasGccResidency ? 1 : 0">
                            <input type="hidden" name="has_us_uk_schengen" :value="hasUsUkSchengen ? 1 : 0">
                            <template x-for="cp in companions" :key="'top-' + cp">
                                <input type="hidden" name="companion_passports[]" :value="cp">
                            </template>
                            <svg class="w-4 h-4 text-muted shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                            </svg>
                            <input
                                type="text"
                                name="q"
                                data-spotlight-input
                                autocomplete="off"
                                x-model="query"
                                placeholder="Search city, passport, days, or budget…"
                                aria-label="Search weekend trips"
                                class="w-full min-w-0 bg-transparent text-base sm:text-sm text-ink placeholder:text-muted focus:outline-none py-1.5"
                            >
                            <button
                                type="button"
                                x-show="query.length > 0"
                                x-cloak
                                @click="query = ''; $nextTick(() => $el.previousElementSibling.focus())"
                                aria-label="Clear search query"
                                class="w-7 h-7 rounded-full inline-flex items-center justify-center text-muted hover:text-ink hover:bg-paper-2 shrink-0 cursor-pointer"
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                                </svg>
                            </button>
                            <button type="submit" class="btn-primary py-2 px-3.5 sm:py-1.5 sm:px-4 text-xs shrink-0 min-h-[38px]">Search</button>
                        </form>

                        {{-- Mobile Native Summary Pill (taps open Passport/Filter bottom sheet) --}}
                        <div class="flex lg:hidden items-center gap-2">
                            <button
                                type="button"
                                @click="$store.ui.openFilters()"
                                class="flex-1 min-w-0 min-h-[44px] rounded-[12px] bg-paper px-3.5 py-2 flex items-center justify-between gap-2 text-left cursor-pointer"
                                style="box-shadow: var(--shadow-border);"
                            >
                                <span class="min-w-0 truncate text-sm font-semibold text-ink">
                                    From: {{ $intent->originIata }} &middot; Passport: {{ $intent->passportCountry }}
                                    @if ($intent->budgetAmount !== null)
                                        &middot; {{ number_format($intent->budgetAmount, 0) }} {{ $intent->budgetCurrency }}
                                    @endif
                                </span>
                                <span class="text-xs font-semibold text-accent shrink-0">Edit</span>
                            </button>
                            <button
                                type="button"
                                @click="$store.ui.openFilters()"
                                aria-label="Edit trip filters"
                                class="w-11 h-11 rounded-[12px] bg-paper inline-flex items-center justify-center text-ink shrink-0 cursor-pointer"
                                style="box-shadow: var(--shadow-border);"
                            >
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 7h-9"/><path d="M14 17H5"/><circle cx="17" cy="17" r="3"/><circle cx="7" cy="7" r="3"/>
                                </svg>
                            </button>
                        </div>

                        {{-- Desktop Summary Chips & Filter Sheet Trigger --}}
                        <div class="hidden lg:flex flex-wrap items-center gap-1.5 text-xs shrink-0">
                            <span class="inline-flex items-center rounded-[10px] bg-paper px-3 py-2 font-semibold text-ink" style="box-shadow: var(--shadow-border);">
                                From: {{ $intent->originIata }}
                            </span>
                            <span class="inline-flex items-center gap-1 rounded-[10px] bg-paper px-3 py-2 font-semibold text-ink" style="box-shadow: var(--shadow-border);">
                                Passport: {{ $intent->passportCountry }}
                                @if (!empty($intent->companionPassports))
                                    <span class="text-accent">+ {{ implode(', ', $intent->companionPassports) }}</span>
                                @endif
                            </span>
                            <span class="inline-flex items-center rounded-[10px] bg-paper px-3 py-2 font-medium text-ink-2 tabular-nums" style="box-shadow: var(--shadow-border);">
                                {{ $intent->departDate }} &middot; {{ $intent->tripDays }}d &middot; {{ $intent->passengers }} pax
                            </span>
                            @if ($intent->budgetAmount !== null)
                                <span class="inline-flex items-center rounded-[10px] bg-accent/12 text-accent px-3 py-2 font-bold tabular-nums">
                                    {{ number_format($intent->budgetAmount, 0) }} {{ $intent->budgetCurrency }}
                                </span>
                            @endif
                            <button
                                type="button"
                                @click="$store.ui.openFilters()"
                                class="btn-quiet py-2 px-3 text-xs"
                            >
                                Edit filters
                            </button>
                        </div>
                    </div>

                    {{-- Horizontal 1-Tap Refinement Pills --}}
                    <div class="flex items-center gap-2 overflow-x-auto fw-scroll-x pb-0.5">
                        <a href="{{ $buildFilterUrl(['visa_preference' => $activeVisaPref === 'visa_free' ? 'any_eligible' : 'visa_free']) }}"
                           class="fw-chip shrink-0 {{ $activeVisaPref === 'visa_free' ? 'is-active' : '' }}">
                            Visa-free only
                        </a>
                        <a href="{{ $buildFilterUrl(['direct_only' => $activeDirect ? 0 : 1]) }}"
                           class="fw-chip shrink-0 {{ $activeDirect ? 'is-active' : '' }}">
                            Non-stop only
                        </a>
                        <a href="{{ $buildFilterUrl(['has_gcc_residency' => $activeGccResidency ? 0 : 1]) }}"
                           class="fw-chip fw-chip-amber shrink-0 {{ $activeGccResidency ? 'is-active' : '' }}">
                            UAE / GCC Residency
                        </a>
                        <a href="{{ $buildFilterUrl(['has_us_uk_schengen' => $activeUsUkSchengen ? 0 : 1]) }}"
                           class="fw-chip shrink-0 {{ $activeUsUkSchengen ? 'is-active' : '' }}">
                            US / UK / Schengen Visa
                        </a>
                        <a href="{{ $buildFilterUrl(['budget_amount' => $activeBudget == 1000 ? null : 1000]) }}"
                           class="fw-chip shrink-0 {{ $activeBudget == 1000 ? 'is-active' : '' }}">
                            Under 1,000 {{ $activeCurrency }}
                        </a>
                        @foreach (['beach' => 'Beach', 'mountains' => 'Mountains', 'city' => 'City', 'family' => 'Family', 'halal' => 'Halal'] as $vibeKey => $vibeLabel)
                            <a href="{{ $buildFilterUrl(['vibe' => $activeVibe === $vibeKey ? null : $vibeKey]) }}"
                               class="fw-chip shrink-0 {{ $activeVibe === $vibeKey ? 'is-active' : '' }}">
                                {{ $vibeLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- RESULTS SPLIT-SCREEN EXPLORER --}}
            @php
                $mapDestinations = [];
                foreach ($recommendations as $idx => $rec) {
                    $m = $rec->destinationMeta;
                    $iata = $rec->offer->destinationIata;
                    if (isset($m['lat'], $m['lon'])) {
                        $mapDestinations[] = [
                            'iata' => $iata,
                            'city' => $rec->offer->destinationCity,
                            'country' => $rec->offer->destinationCountry,
                            'lat' => (float) $m['lat'],
                            'lon' => (float) $m['lon'],
                            'price_label' => $rec->offer->priceLabel(),
                            'visa_status' => (string) ($rec->visaRule['status'] ?? 'visa_free'),
                            'visa_label' => (empty($rec->visaRule['conditions']) ? '' : 'Conditional: ') . ($visaLabels[$rec->visaRule['status'] ?? 'visa_free'] ?? 'Eligible'),
                            'stops_label' => $rec->offer->price === null ? 'Stops not checked' : ($rec->offer->transfers === 0 ? 'Non-stop' : $rec->offer->transfers . ' stop'),
                            'duration' => $rec->offer->durationLabel(),
                            'match_score' => $rec->offer->price === null ? null : $rec->matchScore,
                            'is_best' => $bestPick !== null && $idx === 0,
                            'flight_url' => $signedLinksByIata[$iata]['flight'] ?? '#',
                        ];
                    }
                }
                $mapPayload = [
                    'origin' => [
                        'iata' => $intent->originIata,
                        'city' => $activeOriginMeta['city'] ?? $intent->originIata,
                        'lat' => (float) ($activeOriginMeta['lat'] ?? 25.2532),
                        'lon' => (float) ($activeOriginMeta['lon'] ?? 55.3657),
                    ],
                    'target_iata' => $targetCheck['destination_iata'] ?? null,
                    'destinations' => $mapDestinations,
                ];
            @endphp

            <section id="trip-results" class="app-container-wide py-5 sm:py-7 space-y-5 scroll-mt-20">
                @if ($selectedHoliday)
                    <header>
                        <h2 class="text-xl font-bold">Trips for {{ $selectedHoliday['name'] }}</h2>
                        <p>{{ $activeOrigin }} · {{ $activeDepart }} · {{ $activeDays }} days · {{ $activePassengers }} travelers</p>
                        <a href="#gcc-holidays" @click="$store.ui.setTab('holidays')" class="text-accent underline">Choose another holiday</a>
                    </header>
                @endif
                @foreach ($intent->notes as $note)
                    @if (str_starts_with($note, 'Heads up:'))
                        <p class="rounded-[10px] bg-warning-tint text-warning px-3 py-2 text-sm font-semibold">{{ $note }}</p>
                    @endif
                @endforeach
                @if ($intent->passengers > \App\Services\Affiliate\TravelpayoutsLinkBuilder::MAX_PASSENGERS)
                    <p class="rounded-[10px] bg-warning-tint text-warning px-3 py-2 text-sm font-semibold">Heads up: the booking partner searches up to {{ \App\Services\Affiliate\TravelpayoutsLinkBuilder::MAX_PASSENGERS }} travelers at a time. You will need to split your group.</p>
                @endif
                {{-- Direct Target Country Answer Banner --}}
                @if ($targetCheck !== null)
                    @php
                        $tcEligible = (bool) ($targetCheck['eligible'] ?? false);
                        $tcConditions = (array) ($targetCheck['conditions'] ?? []);
                        $tcName = (string) ($targetCheck['country_name'] ?? $targetCheck['country_code']);
                        $tcCode = (string) ($targetCheck['country_code'] ?? '');
                        $tcStatus = (string) ($targetCheck['status'] ?? 'unknown');
                        $tcStatusLabel = $visaLabels[$tcStatus] ?? ucfirst(str_replace('_', ' ', $tcStatus));
                        $tcUnlockedBy = $targetCheck['unlocked_by'] ?? null;
                        $tcCanUnlockGcc = (bool) ($targetCheck['can_unlock_with_gcc'] ?? false);
                        $tcCanUnlockVisa = (bool) ($targetCheck['can_unlock_with_visa'] ?? false);
                        $tcDestCity = (string) ($targetCheck['destination_city'] ?? $tcName);
                        $gccUnlockHref = $rawQuery !== ''
                            ? route('home', ['q' => $rawQuery, 'origin_iata' => $activeOrigin, 'passport_country' => $activePassport, 'has_gcc_residency' => 1, 'has_us_uk_schengen' => $activeUsUkSchengen ? 1 : 0])
                            : $buildFilterUrl(['has_gcc_residency' => 1]);
                        $visaUnlockHref = $rawQuery !== ''
                            ? route('home', ['q' => $rawQuery, 'origin_iata' => $activeOrigin, 'passport_country' => $activePassport, 'has_gcc_residency' => $activeGccResidency ? 1 : 0, 'has_us_uk_schengen' => 1])
                            : $buildFilterUrl(['has_us_uk_schengen' => 1]);
                    @endphp
                    <div class="rounded-[16px] border {{ $tcEligible && $tcConditions !== [] ? 'bg-warning-tint border-warning/30' : ($tcEligible ? 'bg-success-tint border-success/30' : 'bg-danger-tint border-danger/30') }} p-4 sm:p-5 space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="space-y-1.5">
                                @if ($tcEligible)
                                    <h2 class="text-lg sm:text-xl font-bold text-ink tracking-[-0.02em]">
                                        @if ($tcUnlockedBy === 'citizenship')
                                            Yes &mdash; {{ $tcName }} ({{ $tcCode }}) is Citizen Entry for {{ $intent->passportCountry }} Passports
                                        @elseif ($tcConditions !== [])
                                            Maybe &mdash; {{ $tcName }} ({{ $tcCode }}) offers {{ $tcStatusLabel }} to {{ $intent->passportCountry }} Passports if you meet the conditions
                                        @else
                                            Yes &mdash; {{ $tcName }} ({{ $tcCode }}) is {{ $tcStatusLabel }} for {{ $intent->passportCountry }} Passports
                                        @endif
                                    </h2>
                                @elseif (! $targetCheck['known'])
                                    <h2 class="text-lg font-bold">Entry requirements not verified for {{ $tcName }} ({{ $tcCode }})</h2>
                                    <p>Check the official entry requirements for your {{ $intent->passportCountry }} passport before booking.</p>
                                @else
                                    <h2 class="text-lg sm:text-xl font-bold text-ink tracking-[-0.02em]">
                                        Advance Visa Required for {{ $tcName }} ({{ $tcCode }})
                                    </h2>
                                @endif

                                @if ($tcUnlockedBy === 'gcc_residency')
                                    <span class="inline-flex items-center rounded-full bg-warning-tint text-warning px-2.5 py-0.5 text-xs font-semibold">
                                        Needs GCC residency
                                    </span>
                                @elseif ($tcUnlockedBy === 'us_uk_schengen')
                                    <span class="inline-flex items-center rounded-full bg-accent/15 text-accent px-2.5 py-0.5 text-xs font-semibold">
                                        Needs US/UK/Schengen visa
                                    </span>
                                @elseif ($tcUnlockedBy === 'citizenship')
                                    <span class="inline-flex items-center rounded-full bg-success-tint text-success px-2.5 py-0.5 text-xs font-semibold">
                                        Home Country &middot; Citizen Entry
                                    </span>
                                @endif

                                @if (!empty($targetCheck['notes']))
                                    <p class="text-sm text-ink-2 max-w-[76ch] leading-relaxed">{{ $targetCheck['notes'] }}</p>
                                @endif

                                @if ($tcEligible && $tcConditions !== [])
                                    <ul class="list-disc pl-5 text-sm text-ink-2 max-w-[76ch]">
                                        @foreach ($tcConditions as $condition)
                                            <li>{{ $condition }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                @if (! $tcEligible)
                                    <button type="button" @click="$store.ui.openFilters()" class="btn-quiet py-2 px-3.5 text-xs">
                                        Change filters
                                    </button>
                                @endif

                                @if (!$tcEligible && ($tcCanUnlockGcc || $tcCanUnlockVisa))
                                    <div class="flex flex-wrap items-center gap-2 pt-1">
                                        @if ($tcCanUnlockGcc)
                                            <a href="{{ $gccUnlockHref }}" class="btn-primary py-2 px-3.5 text-xs">
                                                I hold UAE / GCC Residency &mdash; Check {{ $tcDestCity }}
                                            </a>
                                        @endif
                                        @if ($tcCanUnlockVisa)
                                            <a href="{{ $visaUnlockHref }}" class="btn-quiet py-2 px-3.5 text-xs">
                                                I hold US / UK / Schengen Visa &mdash; Check {{ $tcDestCity }}
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                @if (!empty($targetCheck['source_url']))
                                    <p class="text-xs text-muted">
                                        Official source:
                                        <a href="{{ $targetCheck['source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline text-ink-2 hover:text-accent">
                                            {{ $targetCheck['source_url'] }}
                                        </a>
                                        @if (!empty($targetCheck['verified_at']))
                                            &middot; Rule last reviewed {{ $targetCheck['verified_at'] }}
                                        @endif
                                    </p>
                                @endif
                            </div>

                            @if (isset($targetCheck['offer'], $targetCheck['signed_links']))
                                <div class="fw-surface-card px-4 py-3 text-right shrink-0">
                                    @if ($targetCheck['offer']->price === null)
                                        <p class="text-xs text-muted">Flight price unavailable for {{ $tcName }}.</p>
                                    @else
                                        <p class="text-xs text-muted">Recently found fare to {{ $targetCheck['destination_city'] ?? $tcName }}, confirm before booking</p>
                                    <p class="text-xl font-bold text-ink tabular-nums mt-0.5">
                                        {{ $targetCheck['offer']->priceLabel() }}
                                    </p>
                                    @endif
                                    <a href="{{ $targetCheck['signed_links']['flight'] }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-accent hover:underline">
                                        Check flight
                                    </a>
                                </div>
                            @else
                                <p>Flight price unavailable for {{ $tcName }}.</p>
                            @endif
                        </div>

                        @if (!$tcEligible && !empty($recommendations))
                            <p class="text-xs sm:text-sm font-semibold text-ink pt-2.5 border-t border-rule">
                                Visa-Free, VOA &amp; eVisa Alternatives
                            </p>
                        @endif
                    </div>
                @endif

                {{-- Restrained Top Pick Callout --}}
                @if ($bestPick !== null)
                    <div class="fw-surface-card p-4 sm:p-5 flex flex-col md:flex-row md:items-center justify-between gap-3.5">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full bg-accent/12 text-accent px-2.5 py-0.5 text-[11px] font-bold tracking-wide uppercase tabular-nums">
                                    Best Match &middot; {{ $bestPick['match_score'] }}%
                                </span>
                                @if (($bestPick['unlocked_by'] ?? null) === 'gcc_residency')
                                    <span class="rounded-full bg-warning-tint text-warning px-2.5 py-0.5 text-[11px] font-semibold">Needs GCC residency</span>
                                @elseif (($bestPick['unlocked_by'] ?? null) === 'us_uk_schengen')
                                    <span class="rounded-full bg-accent/12 text-accent px-2.5 py-0.5 text-[11px] font-semibold">Needs US/UK/Schengen visa</span>
                                @endif
                            </div>
                            <p class="text-base sm:text-lg font-bold text-ink tracking-[-0.02em]">
                                {{ $bestPick['city'] }} <span class="mono-code text-xs font-medium text-muted">({{ $bestPick['iata'] }})</span> &mdash; {{ $bestPick['reason'] }}
                            </p>
                            @if ($bestPick['conditions'] !== [])
                                <p class="text-xs font-semibold text-warning">Entry has conditions. Check them before booking.</p>
                            @endif
                            <p class="text-xs text-ink-2 tabular-nums">
                                Live fare <strong class="text-ink">{{ number_format($bestPick['flight_price'], 0) }} {{ $bestPick['currency'] }}</strong>
                                &middot; Duffel &middot; {{ $bestPick['checked_ago'] ?? 'Checked recently' }}
                            </p>
                        </div>
                        <a href="#card-{{ $bestPick['iata'] }}" class="btn-quiet shrink-0 self-start md:self-center">
                            View trip
                        </a>
                    </div>
                @endif

                {{-- Results Heading & Mobile Segmented Control --}}
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg sm:text-xl font-bold text-ink tracking-[-0.02em]">
                            {{ count($recommendations) }} Possible Trips
                            @if (!empty($intent->companionPassports))
                                <span class="text-sm font-medium text-accent">
                                    (Shared by {{ implode(' + ', $intent->allPassports()) }})
                                </span>
                            @endif
                        </h2>
                        <p class="text-xs text-ink-2 mt-0.5">
                            These are the cities a {{ $intent->passportCountry }} passport can enter from {{ $intent->originIata }}@if ($intent->hasGccResidency) with GCC residency @endif @if ($intent->hasUsUkSchengenVisa) and a US/UK/Schengen visa @endif for these dates, based on current entry rules.
                        </p>
                        <p class="text-xs text-muted tabular-nums mt-0.5">
                            Live fares checked via Duffel for up to 6 top visa-eligible routes per search (cached 15 min). Confirm final price and entry rules before booking.
                        </p>
                    </div>
                </div>

                {{-- Split Explorer: Destination Cards Left + Sticky Leaflet Map Right --}}
                @if (empty($recommendations))
                    <div class="fw-surface-card p-8 sm:p-12 text-center space-y-3">
                        <h3 class="text-lg font-bold text-ink">No matching flights found for those exact filters</h3>
                        <p class="text-sm text-ink-2 max-w-[52ch] mx-auto">
                            Try enabling UAE / GCC Residency or US / UK / Schengen Visa unlocks, switching to Any Eligible, or widening your flight budget.
                        </p>
                        <div class="pt-2 flex flex-wrap justify-center gap-2">
                            <a href="{{ $buildFilterUrl(['visa_preference' => 'any_eligible', 'direct_only' => 0, 'budget_amount' => null]) }}" class="btn-primary text-xs py-2.5 px-5">
                                Broaden search filters
                            </a>
                            <a href="{{ route('home') }}" class="btn-quiet text-xs py-2.5 px-5">Start over</a>
                        </div>
                    </div>
                @else
                    <div class="fw-split-explorer">
                        <div :class="mobileView === 'map' ? 'hidden lg:grid' : 'grid'" class="grid-cols-1 sm:grid-cols-2 gap-4">
                            @foreach ($recommendations as $rec)
                                @php
                                    $offer = $rec->offer;
                                    $iata = $offer->destinationIata;
                                    $meta = $rec->destinationMeta;
                                    $rule = $rec->visaRule;
                                    $status = (string) ($rule['status'] ?? 'visa_free');
                                    $statusLabel = $visaLabels[$status] ?? 'Eligible';
                                    $conditions = (array) ($rule['conditions'] ?? []);
                                    $badgeClass = $conditions !== [] ? 'fw-badge-evisa' : match ($status) {
                                        'visa_free' => 'fw-badge-vf',
                                        'visa_on_arrival' => 'fw-badge-voa',
                                        default => 'fw-badge-evisa',
                                    };
                                    $links = $signedLinksByIata[$iata] ?? $rec->affiliateLinks;
                                    $photo = (string) ($meta['photo'] ?? '');
                                    $gradient = (string) ($meta['gradient'] ?? 'linear-gradient(135deg, #0f766e 0%, #1e293b 100%)');
                                    $checklist = (array) ($meta['checklist'] ?? []);
                                    $unlockedBy = $rule['unlocked_by'] ?? null;
                                    $cardKey = $offer->originIata . '-' . $iata . '-' . $intent->departDate;
                                    $waText = sprintf(
                                        "Trip from %s: %s (%s) - %s%s. Flight: %s (%d days, %s to %s). %s",
                                        $offer->originIata,
                                        $offer->destinationCity,
                                        $iata,
                                        $statusLabel,
                                        $conditions !== [] ? ' (conditions apply)' : '',
                                        $offer->priceLabel(),
                                        $intent->tripDays,
                                        $intent->departDate,
                                        $intent->returnDate,
                                        url()->full()
                                    );
                                    $saveItem = [
                                        'key' => $cardKey,
                                        'iata' => $iata,
                                        'city' => $offer->destinationCity,
                                        'photo' => $photo,
                                        'visaLabel' => ($conditions !== [] ? 'Conditional: ' : '') . $statusLabel,
                                        'dates' => $intent->departDate . ' (' . $intent->tripDays . 'd)',
                                        'priceLabel' => $offer->priceLabel(),
                                        'flightUrl' => $links['flight'] ?? '#',
                                    ];
                                @endphp

                                <article
                                    id="card-{{ $iata }}"
                                    data-trip-card="{{ $iata }}"
                                    class="fw-photo-card"
                                >
                                    {{-- Concentric 8px Media Frame (Zero muddy text overlays on photo) --}}
                                    <div class="fw-card-media" style="background: {{ $gradient }};">
                                        @if ($photo !== '')
                                            <img
                                                src="{{ $photo }}"
                                                alt="{{ $offer->destinationCity }}, {{ $offer->destinationCountry }}"
                                                width="640"
                                                height="400"
                                                loading="lazy"
                                                onerror="this.style.display='none'"
                                            >
                                        @endif

                                        <div class="absolute top-2.5 left-2.5 right-14 flex flex-wrap gap-1.5">
                                            <span class="fw-media-badge {{ $badgeClass }}">
                                                {{ $conditions !== [] ? 'Conditional: ' : '' }}{{ $statusLabel }}@if(!empty($rule['max_stay_days'])) &middot; {{ $rule['max_stay_days'] }}d @endif
                                            </span>
                                            @if ($unlockedBy === 'gcc_residency')
                                                <span class="fw-media-badge fw-badge-unlock">Needs GCC residency</span>
                                            @elseif ($unlockedBy === 'us_uk_schengen')
                                                <span class="fw-media-badge fw-badge-unlock">Needs US/UK/Schengen visa</span>
                                            @endif
                                        </div>

                                        <button
                                            type="button"
                                            @click="$store.saved.toggle(@js($saveItem))"
                                            :aria-pressed="$store.saved.has('{{ $cardKey }}').toString()"
                                            aria-label="Save {{ $offer->destinationCity }} trip"
                                            class="absolute top-1.5 right-1.5 w-11 h-11 rounded-full bg-black/50 backdrop-blur-md text-white inline-flex items-center justify-center cursor-pointer border border-white/15 transition-transform active:scale-95"
                                        >
                                            <svg class="w-4 h-4" :fill="$store.saved.has('{{ $cardKey }}') ? '#fb7185' : 'none'" :stroke="$store.saved.has('{{ $cardKey }}') ? '#fb7185' : 'currentColor'" viewBox="0 0 24 24" stroke-width="1.75" aria-hidden="true">
                                                <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                                            </svg>
                                        </button>
                                    </div>

                                    {{-- Clean Content Surface Below Photo --}}
                                    <div class="p-2 pt-3 flex-1 flex flex-col gap-2.5">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <h3 class="text-base font-bold text-ink leading-tight truncate">
                                                    {{ $offer->destinationCity }}
                                                    <span class="mono-code text-xs font-medium text-muted">({{ $iata }})</span>
                                                </h3>
                                                <p class="text-xs text-muted mt-0.5 truncate">{{ $offer->destinationCountry }}{{ $offer->airline !== '' ? ' · ' . $offer->airline : '' }}</p>
                                            </div>
                                            @if ($offer->price !== null)
                                                <span class="rounded-md bg-paper-3 px-2 py-0.5 text-[11px] font-bold text-ink tabular-nums shrink-0">
                                                    {{ $rec->matchScore }}% match
                                                </span>
                                            @endif
                                        </div>

                                        <p class="text-xs text-ink-2 leading-snug">{{ $rec->matchReason }}</p>

                                        @if ($conditions !== [])
                                            <ul class="rounded-[10px] bg-warning-tint px-3 py-2 pl-6 list-disc text-[11px] text-ink-2 space-y-0.5">
                                                @foreach ($conditions as $condition)
                                                    <li>{{ $condition }}</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        {{-- Flight Fare (Live Duffel Only — Never Estimated) --}}
                                        <div class="rounded-[10px] bg-paper-3 p-2.5 tabular-nums space-y-1">
                                            <div>
                                                <span class="block text-[11px] font-medium text-muted">Flight ({{ $intent->passengers }} pax)</span>
                                                <p class="text-lg font-bold text-ink mt-0.5 leading-tight">
                                                    {{ $offer->priceLabel() }}
                                                </p>
                                                @if ($offer->price === null)
                                                    <span class="inline-block mt-0.5 text-[11px] text-muted">Check live fare with airline or booking partner</span>
                                                @else
                                                    @if ($intent->budgetAmount !== null && $rec->fitsBudget !== null)
                                                        <span class="block mt-0.5 text-[11px] font-semibold {{ $rec->fitsBudget ? 'text-success' : 'text-warning' }}">
                                                            {{ $rec->fitsBudget ? 'Within flight budget' : 'Above flight budget' }}
                                                        </span>
                                                    @endif
                                                    <span class="block mt-0.5 text-[11px] text-muted">Live &middot; Duffel &middot; {{ $offer->checkedAgoLabel() }}</span>
                                                @endif
                                            </div>
                                            @php
                                                $hasOfficialFee = isset($rule['official_fee_amount'], $rule['official_fee_currency'], $rule['fee_source_url'], $rule['fee_verified_at'])
                                                    && $rule['official_fee_amount'] !== null
                                                    && $rule['official_fee_currency'] !== ''
                                                    && $rule['fee_source_url'] !== ''
                                                    && $rule['fee_verified_at'] !== '';
                                            @endphp
                                            <div class="pt-1.5 border-t border-rule text-[11px] text-ink-2">
                                                @if (($rule['status'] ?? '') === 'visa_free')
                                                    <span>Visa fee: None (visa-free entry)</span>
                                                @elseif ($hasOfficialFee)
                                                    <span>
                                                        Visa fee: <strong class="text-ink">{{ number_format((float) $rule['official_fee_amount'], 0) }} {{ $rule['official_fee_currency'] }}</strong>
                                                        &middot; <a href="{{ $rule['fee_source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-accent">Official source</a> (verified {{ $rule['fee_verified_at'] }})
                                                    </span>
                                                @elseif (!empty($rule['source_url']))
                                                    <span>Visa fee: <a href="{{ $rule['source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-accent">check the official site</a></span>
                                                @else
                                                    <span>Fee: check the official site</span>
                                                @endif
                                            </div>
                                        </div>

                                        {{-- Group Intersection Breakdown --}}
                                        @if (!empty($rec->groupVisaBreakdown))
                                            <div class="rounded-[10px] bg-accent/8 px-2.5 py-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span class="font-bold text-ink">Entry by passport:</span>
                                                @foreach ($rec->groupVisaBreakdown as $pCode => $pRule)
                                                    <span class="rounded-md bg-paper px-2 py-0.5 font-semibold text-ink mono-code" style="box-shadow: var(--shadow-border);">
                                                        {{ $pCode }}: {{ empty($pRule['conditions']) ? '' : 'Conditional ' }}{{ $visaLabels[$pRule['status'] ?? ''] ?? 'Check' }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif

                                        {{-- Pre-Flight Checklist --}}
                                        <details class="group rounded-[10px] border border-rule bg-paper px-3 py-2 text-xs">
                                            <summary class="cursor-pointer list-none flex items-center justify-between font-semibold text-ink-2 hover:text-ink min-h-[28px]">
                                                <span>Pre-flight entry checklist</span>
                                                <svg class="w-4 h-4 text-muted group-open:rotate-180 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="m6 9 6 6 6-6"/>
                                                </svg>
                                            </summary>
                                            <div class="mt-2 pt-2 border-t border-rule space-y-2 text-ink-2">
                                                @if (!empty($rule['notes']))
                                                    <p class="leading-relaxed">{{ $rule['notes'] }}</p>
                                                @endif
                                                @if (!empty($checklist))
                                                    <ul class="space-y-1">
                                                        @foreach ($checklist as $step)
                                                            <li class="flex items-start gap-1.5">
                                                                <svg class="w-3.5 h-3.5 text-success shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                                    <path d="M20 6 9 17l-5-5"/>
                                                                </svg>
                                                                <span>{{ $step }}</span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                                @if (!empty($rule['source_url']))
                                                    <p class="text-[11px] text-muted">
                                                        Source:
                                                        <a href="{{ $rule['source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-accent">
                                                            Official source
                                                        </a>
                                                        @if (!empty($rule['verified_at']))
                                                            &middot; Rule last reviewed {{ $rule['verified_at'] }}
                                                        @endif
                                                    </p>
                                                @endif
                                            </div>
                                        </details>

                                        {{-- Actions Row --}}
                                        <div class="mt-auto pt-1 space-y-2">
                                            <div class="flex items-center gap-2">
                                                <a
                                                    href="{{ $links['flight'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="btn-primary flex-1 min-h-[44px] text-xs sm:text-sm"
                                                >
                                                    <span>{{ $offer->price === null ? 'Check price' : 'View flight' }}</span>
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                        <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                                                    </svg>
                                                </a>
                                                <a
                                                    href="https://wa.me/?text={{ rawurlencode($waText) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="btn-quiet min-h-[44px] px-3 text-xs shrink-0"
                                                    aria-label="Share {{ $offer->destinationCity }} on WhatsApp"
                                                >
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                        <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.59 13.51 6.83 3.98"/><path d="m15.41 6.51-6.82 3.98"/>
                                                    </svg>
                                                    <span>Share</span>
                                                </a>
                                            </div>
                                            <div class="grid grid-cols-3 gap-1.5 text-center">
                                                <a href="{{ $links['hotel'] }}" target="_blank" rel="noopener noreferrer" class="rounded-[10px] bg-paper-3 hover:bg-paper-2 border border-rule min-h-[38px] inline-flex items-center justify-center text-xs font-semibold text-ink-2 hover:text-ink no-underline">
                                                    Check hotels
                                                </a>
                                                <a href="{{ $links['esim'] }}" target="_blank" rel="noopener noreferrer" class="rounded-[10px] bg-paper-3 hover:bg-paper-2 border border-rule min-h-[38px] inline-flex items-center justify-center text-xs font-semibold text-ink-2 hover:text-ink no-underline">
                                                    eSIM
                                                </a>
                                                <a href="{{ $links['activity'] }}" target="_blank" rel="noopener noreferrer" class="rounded-[10px] bg-paper-3 hover:bg-paper-2 border border-rule min-h-[38px] inline-flex items-center justify-center text-xs font-semibold text-ink-2 hover:text-ink no-underline">
                                                    Tours
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        {{-- Sticky Interactive Leaflet Map --}}
                        <aside :class="mobileView === 'map' ? 'block' : 'hidden lg:block'" aria-label="Interactive flight and visa map">
                            <div class="fw-map-shell relative">
                                <div
                                    id="fw-results-map"
                                    class="w-full h-full z-10"
                                    data-map-payload="{{ json_encode($mapPayload, JSON_UNESCAPED_UNICODE) }}"
                                ></div>
                                <div class="pointer-events-none absolute bottom-3 left-3 z-20 rounded-full bg-paper-2/92 backdrop-blur-md px-3 py-1.5 text-[11px] font-semibold text-ink flex items-center gap-3" style="box-shadow: var(--shadow-border);">
                                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-600"></span> Visa-Free</span>
                                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-blue-600"></span> VOA</span>
                                    <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-600"></span> eVisa</span>
                                </div>
                            </div>
                        </aside>
                    </div>

                    {{-- Airbnb-Style Floating Map / List Switcher on Mobile Results --}}
                    <div class="lg:hidden fixed left-1/2 -translate-x-1/2 z-40" style="bottom: calc(4.6rem + env(safe-area-inset-bottom));">
                        <button
                            type="button"
                            @click="setMobileView(mobileView === 'list' ? 'map' : 'list')"
                            class="inline-flex items-center gap-2 rounded-full px-4 py-2.5 text-xs font-bold shadow-lg cursor-pointer min-h-[42px]"
                            style="background: var(--fw-ink); color: var(--fw-canvas);"
                        >
                            <template x-if="mobileView === 'list'">
                                <span class="inline-flex items-center gap-1.5">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" x2="9" y1="3" y2="18"/><line x1="15" x2="15" y1="6" y2="21"/>
                                    </svg>
                                    <span>Map</span>
                                </span>
                            </template>
                            <template x-if="mobileView === 'map'">
                                <span class="inline-flex items-center gap-1.5">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>
                                    </svg>
                                    <span>List</span>
                                </span>
                            </template>
                        </button>
                    </div>
                @endif
            </section>
        @endif

        {{-- UPCOMING WEEKENDS --}}
        <section class="app-container py-7 sm:py-9">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
                <h2 class="text-lg sm:text-xl font-bold text-ink tracking-[-0.02em]">Upcoming weekends</h2>
            </div>

            <div class="flex gap-3 overflow-x-auto fw-scroll-x pb-2">
                @foreach ($weekendCalendar as $wk)
                    <a
                        href="{{ route('home', [
                            'mode' => 'manual',
                            'origin_iata' => $activeOrigin,
                            'passport_country' => $activePassport,
                            'depart_date' => $wk['depart_date'],
                            'trip_days' => 3,
                            'budget_currency' => $activeCurrency,
                            'has_gcc_residency' => $activeGccResidency ? 1 : 0,
                            'has_us_uk_schengen' => $activeUsUkSchengen ? 1 : 0,
                        ]) }}"
                        class="fw-weekend-pill shrink-0"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-sm text-ink">{{ $wk['label'] }}</span>
                        </div>
                        <span class="text-xs text-muted">{{ $wk['sublabel'] }} &middot; 3 days</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>

    {{-- ===================================================================== --}}
    {{-- HOLIDAYS & PASSPORT GUIDES TAB VIEW                                   --}}
    {{-- ===================================================================== --}}
    <div id="gcc-holidays" :class="$store.ui.tab === 'holidays' ? 'block' : 'hidden md:block'">
        <section class="app-container py-7 sm:py-9 border-t border-rule">
            <div class="mb-5">
                <h2 class="text-lg sm:text-xl font-bold text-ink tracking-[-0.02em]">2026&ndash;2027 GCC public holiday escapes</h2>
                <p class="text-sm text-ink-2 mt-1">Pick a break to see trips for your passport. Official dates and time off can change, so check before you book.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5 sm:gap-4">
                @foreach ($holidays as $hol)
                    <a
                        href="{{ $buildFilterUrl([
                            'holiday' => '1',
                            'target_country' => null,
                            'target_iata' => null,
                            'origin_iata' => $hol['origin_iata'],
                            'depart_date' => $hol['depart_date'],
                            'trip_days' => $hol['trip_days'],
                        ]) }}#trip-results"
                        class="fw-holiday-card"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted">
                                <span class="mono-code text-[11px] font-semibold px-1.5 py-0.5 rounded bg-paper-3 text-ink-2">{{ $hol['origin_iata'] }}</span>
                                <span>{{ $hol['country'] }}</span>
                            </span>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-ink">{{ $hol['name'] }}</h3>
                            <p class="text-xs font-semibold text-accent mt-0.5">{{ $hol['date_label'] }} &middot; {{ $hol['trip_days'] }} days</p>
                        </div>
                        <div class="pt-2 border-t border-rule flex items-center justify-between gap-2 text-xs">
                            <span class="text-ink-2">{{ $hol['leave_tip'] }}</span>
                            <span class="font-semibold text-accent shrink-0">Explore</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="app-container py-7 border-t border-rule">
            <div class="mb-4">
                <h2 class="text-base sm:text-lg font-bold text-ink tracking-[-0.02em]">Popular Middle East &amp; global passport guides</h2>
                <p class="text-xs sm:text-sm text-ink-2 mt-0.5">Weekend trips by departure city and passport.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($popularLandingRoutes as $routeItem)
                    <a
                        href="{{ route('landing.route', ['origin' => $routeItem['origin'], 'passport' => $routeItem['passport']]) }}"
                        class="fw-chip text-xs"
                    >
                        <span class="mono-code text-[11px] font-semibold text-accent">{{ strtoupper($routeItem['passport']) }}</span>
                        <span>{{ $routeItem['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>

    {{-- ===================================================================== --}}
    {{-- NATIVE PASSPORT, RESIDENCY & TRIP FILTERS BOTTOM SHEET                --}}
    {{-- ===================================================================== --}}
    <div
        x-show="$store.ui.filterSheetOpen"
        x-cloak
        @keydown.escape.window="$store.ui.closeFilters()"
        class="fw-sheet-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Passport and trip filters"
    >
        <div class="fixed inset-0 bg-black/45 backdrop-blur-xs" @click="$store.ui.closeFilters()"></div>

        <form
            method="GET"
            action="{{ route('home') }}"
            class="fw-bottom-sheet"
        >
            <input type="hidden" name="mode" value="manual">
            @if ($intent?->targetCountry)
                <input type="hidden" name="target_country" value="{{ $intent->targetCountry }}">
                <input type="hidden" name="target_iata" value="{{ $intent->targetIata }}">
            @endif

            <div class="sm:hidden flex justify-center pt-2.5 pb-1">
                <span class="w-9 h-1 rounded-full bg-paper-3"></span>
            </div>

            <div class="px-5 py-3.5 sm:py-4 border-b border-rule flex items-center justify-between gap-3 shrink-0">
                <div>
                    <h2 class="text-base font-bold text-ink tracking-[-0.02em]">Passport &amp; Trip Filters</h2>
                    <p class="text-xs text-muted">Configure departure hub, residency perks, and group passports.</p>
                </div>
                <button
                    type="button"
                    @click="$store.ui.closeFilters()"
                    class="w-11 h-11 rounded-full bg-paper-3 text-ink-2 hover:text-ink inline-flex items-center justify-center cursor-pointer"
                    aria-label="Close filters sheet"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                    </svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-5 space-y-5" style="overscroll-behavior: contain;">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="origin_iata" class="block text-xs font-semibold text-muted mb-1.5">Origin Airport</label>
                        <select id="origin_iata" name="origin_iata" class="fw-input">
                            @foreach ($airports as $airport)
                                <option value="{{ $airport->iata }}" @selected($activeOrigin === $airport->iata)>
                                    {{ $airport->city }} ({{ $airport->iata }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="passport_country" class="block text-xs font-semibold text-muted mb-1.5">Primary Passport</label>
                        <select id="passport_country" name="passport_country" class="fw-input">
                            @foreach ($passports as $code => $label)
                                <option value="{{ $code }}" @selected($activePassport === $code)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="depart_date" class="block text-xs font-semibold text-muted mb-1.5">Departure Date</label>
                        <input id="depart_date" type="date" name="depart_date" value="{{ $activeDepart }}" class="fw-input">
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="trip_days" class="block text-xs font-semibold text-muted mb-1.5">Trip Days</label>
                            <input id="trip_days" type="number" inputmode="numeric" min="1" max="30" name="trip_days" value="{{ $activeDays }}" class="fw-input">
                        </div>
                        <div>
                            <label for="passengers" class="block text-xs font-semibold text-muted mb-1.5">Travelers</label>
                            <input id="passengers" type="number" inputmode="numeric" min="1" name="passengers" value="{{ $activePassengers }}" class="fw-input">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="budget_amount" class="block text-xs font-semibold text-muted mb-1.5">Flight Budget</label>
                            <input id="budget_amount" type="number" inputmode="numeric" min="100" step="50" name="budget_amount" value="{{ $activeBudget }}" placeholder="Any…" class="fw-input">
                        </div>
                        <div>
                            <label for="budget_currency" class="block text-xs font-semibold text-muted mb-1.5">Currency</label>
                            <select id="budget_currency" name="budget_currency" class="fw-input">
                                @foreach (['AED', 'USD', 'EUR', 'GBP', 'INR', 'SAR', 'QAR', 'KWD', 'BHD', 'OMR'] as $curr)
                                    <option value="{{ $curr }}" @selected($activeCurrency === $curr)>{{ $curr }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="visa_preference" class="block text-xs font-semibold text-muted mb-1.5">Visa Filter</label>
                            <select id="visa_preference" name="visa_preference" class="fw-input">
                                <option value="any_eligible" @selected($activeVisaPref === 'any_eligible')>Any Eligible</option>
                                <option value="visa_free" @selected($activeVisaPref === 'visa_free')>Visa-Free Only</option>
                                <option value="visa_on_arrival" @selected($activeVisaPref === 'visa_on_arrival')>Visa on Arrival</option>
                                <option value="evisa" @selected($activeVisaPref === 'evisa')>eVisa Only</option>
                            </select>
                        </div>

                        <div>
                            <label for="vibe" class="block text-xs font-semibold text-muted mb-1.5">Trip Vibe</label>
                            <select id="vibe" name="vibe" class="fw-input">
                                <option value="">Any vibe</option>
                                @foreach (['beach' => 'Beach', 'mountains' => 'Mountains', 'city' => 'City', 'family' => 'Family', 'halal' => 'Halal Friendly'] as $vk => $vl)
                                    <option value="{{ $vk }}" @selected($activeVibe === $vk)>{{ $vl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Dual-Eligibility Toggles (Full Hit-Target Rows) --}}
                <div class="rounded-[12px] border border-rule bg-paper-3/60 divide-y divide-rule">
                    <label class="flex items-center justify-between gap-3 px-3.5 py-3 cursor-pointer min-h-[48px]">
                        <div>
                            <span class="block text-sm font-semibold text-ink">UAE / GCC Residency Permit</span>
                            <span class="block text-xs text-muted">Unlocks Georgia, Armenia, Baku, Oman, Bahrain, Jordan</span>
                        </div>
                        <input type="checkbox" name="has_gcc_residency" value="1" x-model="hasGccResidency" class="w-5 h-5 accent-teal-600 rounded shrink-0">
                    </label>

                    <label class="flex items-center justify-between gap-3 px-3.5 py-3 cursor-pointer min-h-[48px]">
                        <div>
                            <span class="block text-sm font-semibold text-ink">Valid US / UK / Schengen Visa</span>
                            <span class="block text-xs text-muted">Unlocks Turkey eVisa, Georgia, Albania, Serbia</span>
                        </div>
                        <input type="checkbox" name="has_us_uk_schengen" value="1" x-model="hasUsUkSchengen" class="w-5 h-5 accent-teal-600 rounded shrink-0">
                    </label>

                    <label class="flex items-center justify-between gap-3 px-3.5 py-3 cursor-pointer min-h-[48px]">
                        <div>
                            <span class="block text-sm font-semibold text-ink">Non-stop flights only</span>
                            <span class="block text-xs text-muted">Exclude itineraries with layovers</span>
                        </div>
                        <input type="checkbox" name="direct_only" value="1" @checked($activeDirect) class="w-5 h-5 accent-teal-600 rounded shrink-0">
                    </label>
                </div>

                {{-- Multi-Passport Group Intersection --}}
                <div class="space-y-2">
                    <span class="block text-xs font-semibold text-muted">Travel Together (optional companion passports — intersects shared access)</span>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach (array_keys($companionOptions) as $cCode)
                            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border border-rule bg-paper cursor-pointer min-h-[36px]">
                                <input
                                    type="checkbox"
                                    name="companion_passports[]"
                                    value="{{ $cCode }}"
                                    :checked="companions.includes('{{ $cCode }}')"
                                    @change="toggleCompanion('{{ $cCode }}')"
                                    class="accent-teal-600"
                                >
                                <span class="mono-code">{{ $cCode }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-rule bg-paper-2 flex items-center justify-between gap-3 shrink-0" style="padding-bottom: max(0.875rem, env(safe-area-inset-bottom));">
                <a href="{{ route('home') }}" class="text-xs font-semibold text-muted hover:text-ink px-2 py-2">Reset</a>
                <button type="submit" class="btn-primary flex-1 sm:flex-none min-h-[46px] px-6 text-sm">
                    Show Eligible Trips
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
