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

    $baseManualParams = [
        'mode' => 'manual',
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
        showFilters: @js(request('mode') === 'manual' && $result === null),
        showGroupBuilder: @js(!empty($activeCompanions)),
        hasGccResidency: @js($activeGccResidency),
        hasUsUkSchengen: @js($activeUsUkSchengen),
        companions: @js($activeCompanions),
        mobileView: 'list',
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
                if (this.$refs.nlForm) this.$refs.nlForm.submit();
            });
        },
        setMobileView(v) {
            this.mobileView = v;
            if (v === 'map' && window.fwInvalidateMap) {
                window.fwInvalidateMap();
            }
        }
    }"
>
    {{-- ===================================================================== --}}
    {{-- HERO / COMPACT TOP TRIP BAR                                           --}}
    {{-- ===================================================================== --}}
    <section class="{{ $result === null ? 'fw-hero-surface pt-8 pb-12 sm:pt-12 sm:pb-16 border-b border-rule' : 'bg-paper-2/70 border-b border-rule py-4 sm:py-5' }}">
        <div class="{{ $result === null ? 'app-container' : 'app-container-wide' }}">
            @if ($result === null)
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-center">
                    {{-- Left Editorial Hero & AI Command Bar --}}
                    <div class="lg:col-span-7 space-y-5">
                        <div class="inline-flex flex-wrap items-center gap-2 rounded-full bg-paper-2 border border-rule px-3.5 py-1.5 text-xs font-semibold text-ink-2 shadow-xs">
                            <span class="w-2 h-2 rounded-full bg-accent"></span>
                            <span>18+ Nationalities · GCC Residency &amp; US/UK/Schengen Visa Unlocks</span>
                        </div>

                        <h1 class="font-display text-[clamp(2.1rem,4.4vw,3.45rem)] leading-[1.06] tracking-[-0.03em] font-black text-ink">
                            Find where your passport can fly this weekend.
                        </h1>

                        <p class="text-base sm:text-lg text-ink-2 leading-relaxed max-w-[58ch]">
                            Built for expats and travelers across the Middle East. Type your passport, city, days off, and budget — we verify visa rules, unlock GCC residency perks, and surface live weekend deals.
                        </p>

                        {{-- AI Spotlight Form --}}
                        <form x-ref="nlForm" method="GET" action="{{ route('home') }}" class="fw-spotlight">
                            <input type="hidden" name="has_gcc_residency" :value="hasGccResidency ? 1 : 0">
                            <input type="hidden" name="has_us_uk_schengen" :value="hasUsUkSchengen ? 1 : 0">
                            <template x-for="cp in companions" :key="'nl-' + cp">
                                <input type="hidden" name="companion_passports[]" :value="cp">
                            </template>

                            <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                                <div class="flex items-start gap-2.5 flex-1 px-2 pt-1 sm:pt-0">
                                    <svg class="w-5 h-5 text-accent shrink-0 mt-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                    </svg>
                                    <textarea
                                        name="q"
                                        rows="2"
                                        x-model="query"
                                        @keydown.enter.prevent="if (!$event.shiftKey && query.trim()) $refs.nlForm.submit()"
                                        placeholder="e.g. Dubai with Indian passport + UAE residency, 3 days off, under 1500 AED, 2 adults..."
                                        aria-label="Describe your weekend trip"
                                        class="w-full resize-none bg-transparent text-sm sm:text-base text-ink placeholder:text-muted focus:outline-none leading-snug"
                                    ></textarea>
                                </div>
                                <button type="submit" class="btn-primary shrink-0 w-full sm:w-auto py-3 px-6">
                                    <span>Find Trips</span>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                                    </svg>
                                </button>
                            </div>

                            {{-- Dual-Eligibility Quick Unlocks + Group Builder Row --}}
                            <div id="passport-settings" class="mt-3 pt-3 border-t border-rule flex flex-wrap items-center gap-2 px-1">
                                <button
                                    type="button"
                                    @click="hasGccResidency = !hasGccResidency"
                                    :class="hasGccResidency ? 'fw-chip fw-chip-amber is-active' : 'fw-chip'"
                                    aria-pressed="false"
                                    :aria-pressed="hasGccResidency.toString()"
                                >
                                    <span>🪪</span>
                                    <span>I hold UAE / GCC Residency</span>
                                </button>

                                <button
                                    type="button"
                                    @click="hasUsUkSchengen = !hasUsUkSchengen"
                                    :class="hasUsUkSchengen ? 'fw-chip is-active' : 'fw-chip'"
                                    :aria-pressed="hasUsUkSchengen.toString()"
                                >
                                    <span>🛂</span>
                                    <span>Valid US / UK / Schengen Visa</span>
                                </button>

                                <button
                                    type="button"
                                    @click="showGroupBuilder = !showGroupBuilder"
                                    :class="companions.length > 0 || showGroupBuilder ? 'fw-chip is-active' : 'fw-chip'"
                                >
                                    <span>👥</span>
                                    <span>Travel Together <span x-show="companions.length > 0" x-text="'(+' + companions.length + ')'" x-cloak></span></span>
                                </button>

                                <button
                                    type="button"
                                    @click="showFilters = !showFilters"
                                    class="ml-auto text-xs font-semibold text-accent hover:underline cursor-pointer px-2 py-1"
                                >
                                    <span x-text="showFilters ? 'Hide manual filters' : 'Manual filters'"></span>
                                </button>
                            </div>

                            {{-- Multi-Passport Companion Selector --}}
                            <div x-show="showGroupBuilder" x-cloak class="mt-3 p-3 rounded-2xl bg-paper-3/70 border border-rule space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-semibold text-ink">Add companion passports (up to 3) — we’ll show destinations everyone can enter:</p>
                                    <button type="button" x-show="companions.length > 0" @click="companions = []" class="text-[11px] font-semibold text-muted hover:text-danger cursor-pointer">Clear</button>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($passports as $code => $label)
                                        <button
                                            type="button"
                                            @click="toggleCompanion('{{ $code }}')"
                                            :class="companions.includes('{{ $code }}') ? 'fw-chip is-active text-xs py-1 px-2.5' : 'fw-chip text-xs py-1 px-2.5'"
                                        >
                                            <span>{{ $passportFlags[$code] ?? '' }}</span>
                                            <span>{{ $code }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </form>

                        {{-- Wrapped Natural-Language Sample Prompts --}}
                        <div class="space-y-2">
                            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Try asking</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($sampleQueries as $sample)
                                    <button
                                        type="button"
                                        @click="useSample(@js($sample))"
                                        class="fw-prompt-chip"
                                    >
                                        <span class="text-accent font-bold shrink-0">✦</span>
                                        <span>{{ $sample }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Right Photo Mosaic (Muscat, Tbilisi, Maldives, Bangkok — Zero Ineligible Cities) --}}
                    <div class="lg:col-span-5 grid grid-cols-2 gap-3 sm:gap-4">
                        @foreach ($featuredShowcase as $iata => $spot)
                            <a
                                href="{{ route('home', ['mode' => 'manual', 'origin_iata' => 'DXB', 'passport_country' => 'IN', 'trip_days' => 3, 'has_gcc_residency' => 1]) }}"
                                class="group relative rounded-3xl overflow-hidden aspect-[4/4.6] border border-rule shadow-md block"
                                style="background: {{ $spot['gradient'] }};"
                            >
                                <img
                                    src="{{ $spot['photo'] }}"
                                    alt="{{ $spot['city'] }}, {{ $spot['country'] }}"
                                    class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                                    loading="lazy"
                                    onerror="this.style.display='none'"
                                >
                                <div class="fw-card-media-scrim"></div>
                                <div class="absolute top-3 left-3">
                                    <span class="fw-glass-pill fw-glass-dark">{{ $spot['flag'] }} {{ $iata }}</span>
                                </div>
                                <div class="absolute inset-x-3 bottom-3 text-white">
                                    <p class="font-display font-bold text-base sm:text-lg leading-tight">{{ $spot['city'] }}</p>
                                    <p class="text-[11px] text-white/80 line-clamp-1 mt-0.5">{{ $spot['tagline'] }}</p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                {{-- COMPACT PERSISTENT TOP TRIP BAR (RESULTS MODE) --}}
                <div class="space-y-3">
                    <div class="flex flex-col lg:flex-row lg:items-center gap-3">
                        <form x-ref="nlForm" method="GET" action="{{ route('home') }}" class="flex-1 flex items-center gap-2 rounded-full bg-paper border border-rule px-3.5 py-2 shadow-xs focus-within:border-accent">
                            <input type="hidden" name="has_gcc_residency" :value="hasGccResidency ? 1 : 0">
                            <input type="hidden" name="has_us_uk_schengen" :value="hasUsUkSchengen ? 1 : 0">
                            <template x-for="cp in companions" :key="'top-' + cp">
                                <input type="hidden" name="companion_passports[]" :value="cp">
                            </template>
                            <svg class="w-4 h-4 text-accent shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                            </svg>
                            <input
                                type="text"
                                name="q"
                                x-model="query"
                                placeholder="Refine by passport, city, days, or budget..."
                                aria-label="Search weekend trips"
                                class="w-full bg-transparent text-sm text-ink placeholder:text-muted focus:outline-none"
                            >
                            <button type="submit" class="btn-primary py-1.5 px-4 text-xs shrink-0">Search</button>
                        </form>

                        {{-- Parsed Active Trip Summary Chips (Preserves required test strings!) --}}
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            <span class="inline-flex items-center gap-1 rounded-full bg-paper border border-rule px-3 py-1.5 font-semibold text-ink">
                                From: {{ $intent->originIata }}
                            </span>
                            <span class="inline-flex items-center gap-1 rounded-full bg-paper border border-rule px-3 py-1.5 font-semibold text-ink">
                                {{ $passportFlags[$intent->passportCountry] ?? '' }} Passport: {{ $intent->passportCountry }}
                                @if (!empty($intent->companionPassports))
                                    <span class="text-accent">+ {{ implode(', ', $intent->companionPassports) }}</span>
                                @endif
                            </span>
                            <span class="inline-flex items-center gap-1 rounded-full bg-paper border border-rule px-3 py-1.5 font-medium text-ink-2 tabular-nums">
                                {{ $intent->departDate }} · {{ $intent->tripDays }}d · {{ $intent->passengers }} pax
                            </span>
                            @if ($intent->budgetAmount !== null)
                                <span class="inline-flex items-center gap-1 rounded-full bg-accent/12 text-accent border border-accent/25 px-3 py-1.5 font-bold tabular-nums">
                                    {{ number_format($intent->budgetAmount, 0) }} {{ $intent->budgetCurrency }}
                                </span>
                            @endif
                            <button
                                type="button"
                                @click="showFilters = !showFilters"
                                class="btn-quiet py-1.5 px-3 text-xs"
                            >
                                <span x-text="showFilters ? 'Close filters' : 'Edit filters'"></span>
                            </button>
                        </div>
                    </div>

                    {{-- 1-Tap Refinement Chips (Nova + Wayfare style) --}}
                    <div class="flex items-center gap-2 overflow-x-auto fw-scroll-x pb-1">
                        <a href="{{ $buildFilterUrl(['visa_preference' => $activeVisaPref === 'visa_free' ? 'any_eligible' : 'visa_free']) }}"
                           class="fw-chip shrink-0 {{ $activeVisaPref === 'visa_free' ? 'is-active' : '' }}">
                            <span>🟢</span> Visa-free only
                        </a>
                        <a href="{{ $buildFilterUrl(['direct_only' => $activeDirect ? 0 : 1]) }}"
                           class="fw-chip shrink-0 {{ $activeDirect ? 'is-active' : '' }}">
                            <span>✈️</span> Non-stop only
                        </a>
                        <a href="{{ $buildFilterUrl(['has_gcc_residency' => $activeGccResidency ? 0 : 1]) }}"
                           class="fw-chip fw-chip-amber shrink-0 {{ $activeGccResidency ? 'is-active' : '' }}">
                            <span>🪪</span> UAE/GCC Residency
                        </a>
                        <a href="{{ $buildFilterUrl(['has_us_uk_schengen' => $activeUsUkSchengen ? 0 : 1]) }}"
                           class="fw-chip shrink-0 {{ $activeUsUkSchengen ? 'is-active' : '' }}">
                            <span>🛂</span> US/UK/Schengen Visa
                        </a>
                        <a href="{{ $buildFilterUrl(['budget_amount' => $activeBudget == 1000 ? null : 1000]) }}"
                           class="fw-chip shrink-0 {{ $activeBudget == 1000 ? 'is-active' : '' }}">
                            <span>💸</span> Under 1,000 {{ $activeCurrency }}
                        </a>
                        @foreach (['beach' => '🏖️ Beach', 'mountains' => '⛰️ Mountains', 'city' => '🏙️ City', 'family' => '👨‍👩‍👧 Family', 'halal' => '🌙 Halal'] as $vibeKey => $vibeLabel)
                            <a href="{{ $buildFilterUrl(['vibe' => $activeVibe === $vibeKey ? null : $vibeKey]) }}"
                               class="fw-chip shrink-0 {{ $activeVibe === $vibeKey ? 'is-active' : '' }}">
                                {{ $vibeLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- INLINE MANUAL FILTERS + DUAL UNLOCK + MULTI-PASSPORT DRAWER --}}
            <form
                x-show="showFilters"
                x-cloak
                method="GET"
                action="{{ route('home') }}"
                class="mt-5 rounded-3xl bg-paper-2 border border-rule p-5 shadow-md space-y-4"
            >
                <input type="hidden" name="mode" value="manual">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div>
                        <label for="origin_iata" class="block text-xs font-semibold text-muted mb-1">Origin Airport</label>
                        <select id="origin_iata" name="origin_iata" class="fw-input">
                            @foreach ($airports as $airport)
                                <option value="{{ $airport->iata }}" @selected($activeOrigin === $airport->iata)>
                                    {{ $airport->city }} ({{ $airport->iata }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="passport_country" class="block text-xs font-semibold text-muted mb-1">Primary Passport</label>
                        <select id="passport_country" name="passport_country" class="fw-input">
                            @foreach ($passports as $code => $label)
                                <option value="{{ $code }}" @selected($activePassport === $code)>
                                    {{ $passportFlags[$code] ?? '' }} {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="depart_date" class="block text-xs font-semibold text-muted mb-1">Departure Date</label>
                        <input id="depart_date" type="date" name="depart_date" value="{{ $activeDepart }}" class="fw-input">
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="trip_days" class="block text-xs font-semibold text-muted mb-1">Trip Days</label>
                            <input id="trip_days" type="number" min="1" max="30" name="trip_days" value="{{ $activeDays }}" class="fw-input">
                        </div>
                        <div>
                            <label for="passengers" class="block text-xs font-semibold text-muted mb-1">Travelers</label>
                            <input id="passengers" type="number" min="1" max="9" name="passengers" value="{{ $activePassengers }}" class="fw-input">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="budget_amount" class="block text-xs font-semibold text-muted mb-1">Flight Budget</label>
                            <input id="budget_amount" type="number" min="100" step="50" name="budget_amount" value="{{ $activeBudget }}" placeholder="Any" class="fw-input">
                        </div>
                        <div>
                            <label for="budget_currency" class="block text-xs font-semibold text-muted mb-1">Currency</label>
                            <select id="budget_currency" name="budget_currency" class="fw-input">
                                @foreach (['AED', 'USD', 'EUR', 'GBP', 'INR'] as $curr)
                                    <option value="{{ $curr }}" @selected($activeCurrency === $curr)>{{ $curr }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="visa_preference" class="block text-xs font-semibold text-muted mb-1">Visa Filter</label>
                        <select id="visa_preference" name="visa_preference" class="fw-input">
                            <option value="any_eligible" @selected($activeVisaPref === 'any_eligible')>Any Eligible (Visa-Free / VOA / eVisa)</option>
                            <option value="visa_free" @selected($activeVisaPref === 'visa_free')>Visa-Free Only</option>
                            <option value="visa_on_arrival" @selected($activeVisaPref === 'visa_on_arrival')>Visa on Arrival Only</option>
                            <option value="evisa" @selected($activeVisaPref === 'evisa')>eVisa Only</option>
                        </select>
                    </div>

                    <div>
                        <label for="vibe" class="block text-xs font-semibold text-muted mb-1">Trip Vibe</label>
                        <select id="vibe" name="vibe" class="fw-input">
                            <option value="">Any vibe</option>
                            @foreach (['beach' => 'Beach & Islands', 'mountains' => 'Mountains & Cool Air', 'city' => 'City & Culture', 'family' => 'Family Friendly', 'halal' => 'Halal Friendly'] as $vk => $vl)
                                <option value="{{ $vk }}" @selected($activeVibe === $vk)>{{ $vl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col justify-end gap-2">
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-ink cursor-pointer">
                            <input type="checkbox" name="direct_only" value="1" @checked($activeDirect) class="rounded border-rule accent-teal-600">
                            <span>Non-stop flights only</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-ink cursor-pointer">
                            <input type="checkbox" name="has_gcc_residency" value="1" x-model="hasGccResidency" class="rounded border-rule accent-amber-600">
                            <span>UAE / GCC Residency Permit</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-ink cursor-pointer">
                            <input type="checkbox" name="has_us_uk_schengen" value="1" x-model="hasUsUkSchengen" class="rounded border-rule accent-teal-600">
                            <span>Valid US / UK / Schengen Visa</span>
                        </label>
                    </div>
                </div>

                {{-- Multi-passport group selector inside manual filters --}}
                <div class="pt-3 border-t border-rule flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-1.5">
                        <span class="text-xs font-semibold text-muted block">Travel Together (add companion passports to intersect visa rules):</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (['IN', 'PK', 'PH', 'EG', 'JO', 'LB', 'SA', 'AE', 'GB', 'US', 'CA'] as $cCode)
                                <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs border border-rule bg-paper cursor-pointer">
                                    <input type="checkbox" name="companion_passports[]" value="{{ $cCode }}" @checked(in_array($cCode, $activeCompanions, true)) class="accent-teal-600">
                                    <span>{{ $passportFlags[$cCode] ?? '' }} {{ $cCode }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <button type="submit" class="btn-primary shrink-0 self-start sm:self-end">Apply Filters</button>
                </div>
            </form>
        </div>
    </section>

    {{-- ===================================================================== --}}
    {{-- RESULTS SPLIT-SCREEN EXPLORER (MINDTRIP + NOVA + WAYFARE)             --}}
    {{-- ===================================================================== --}}
    @if ($result !== null)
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
                        'flag' => (string) ($m['flag'] ?? ''),
                        'lat' => (float) $m['lat'],
                        'lon' => (float) $m['lon'],
                        'price_label' => number_format($rec->offer->price, 0) . ' ' . $rec->offer->currency,
                        'trip_total_label' => number_format($rec->estimatedTripTotal, 0) . ' ' . $rec->offer->currency,
                        'visa_status' => (string) ($rec->visaRule['status'] ?? 'visa_free'),
                        'visa_label' => $visaLabels[$rec->visaRule['status'] ?? 'visa_free'] ?? 'Eligible',
                        'stops_label' => $rec->offer->transfers === 0 ? 'Non-stop' : $rec->offer->transfers . ' stop',
                        'duration' => $rec->offer->durationLabel(),
                        'match_score' => $rec->matchScore,
                        'is_best' => $idx === 0,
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
                'destinations' => $mapDestinations,
            ];
        @endphp

        <section class="app-container-wide py-6 sm:py-8 space-y-5">
            {{-- Fallback Notice --}}
            @if ($intent->hadFallback)
                <div role="status" class="rounded-2xl bg-warning-tint border border-warning/30 px-4 py-3 text-xs sm:text-sm text-warning flex flex-wrap items-center gap-2">
                    <strong class="font-bold">Graceful Fallback Active:</strong>
                    <span>{{ implode(' ', $intent->notes) }}</span>
                </div>
            @endif

            {{-- Target Country Direct Answer Banner --}}
            @if ($targetCheck !== null)
                @php
                    $tcEligible = (bool) ($targetCheck['eligible'] ?? false);
                    $tcName = (string) ($targetCheck['country_name'] ?? $targetCheck['country_code']);
                    $tcCode = (string) ($targetCheck['country_code'] ?? '');
                    $tcStatus = (string) ($targetCheck['status'] ?? 'unknown');
                    $tcStatusLabel = $visaLabels[$tcStatus] ?? ucfirst(str_replace('_', ' ', $tcStatus));
                    $tcUnlockedBy = $targetCheck['unlocked_by'] ?? null;
                @endphp
                <div class="rounded-3xl border {{ $tcEligible ? 'bg-success-tint border-success/30' : 'bg-danger-tint border-danger/30' }} p-5 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1">
                            @if ($tcEligible)
                                <h2 class="font-display text-lg sm:text-xl font-bold text-ink">
                                    Yes &mdash; {{ $tcName }} ({{ $tcCode }}) is {{ $tcStatusLabel }} for {{ $intent->passportCountry }} Passports
                                </h2>
                            @else
                                <h2 class="font-display text-lg sm:text-xl font-bold text-ink">
                                    Advance Visa Required for {{ $tcName }} ({{ $tcCode }})
                                </h2>
                            @endif

                            @if ($tcUnlockedBy === 'gcc_residency')
                                <span class="inline-flex items-center gap-1 rounded-full bg-warning-tint text-warning px-2.5 py-0.5 text-xs font-bold">
                                    🪪 Unlocked by UAE / GCC Residency
                                </span>
                            @elseif ($tcUnlockedBy === 'us_uk_schengen')
                                <span class="inline-flex items-center gap-1 rounded-full bg-accent/15 text-accent px-2.5 py-0.5 text-xs font-bold">
                                    🛂 Unlocked by Valid US / UK / Schengen Visa
                                </span>
                            @endif

                            @if (!empty($targetCheck['notes']))
                                <p class="text-sm text-ink-2 max-w-[78ch]">{{ $targetCheck['notes'] }}</p>
                            @endif
                            @if (!empty($targetCheck['source_url']))
                                <p class="text-xs text-muted">
                                    Official source:
                                    <a href="{{ $targetCheck['source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline text-ink-2 hover:text-accent">
                                        {{ $targetCheck['source_url'] }}
                                    </a>
                                    @if (!empty($targetCheck['verified_at']))
                                        · Verified {{ $targetCheck['verified_at'] }}
                                    @endif
                                </p>
                            @endif
                        </div>

                        @if (isset($targetCheck['offer'], $targetCheck['signed_links']))
                            <div class="rounded-2xl bg-paper-2 border border-rule px-4 py-3 text-right shrink-0">
                                <p class="text-xs text-muted">Indicative flight to {{ $targetCheck['destination_city'] ?? $tcName }}</p>
                                <p class="font-display text-xl font-extrabold text-ink tabular-nums">
                                    {{ number_format($targetCheck['offer']->price, 0) }} {{ $targetCheck['offer']->currency }}
                                </p>
                                <a href="{{ $targetCheck['signed_links']['flight'] }}" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-accent hover:underline">
                                    Check flight &rarr;
                                </a>
                            </div>
                        @endif
                    </div>

                    @if (!$tcEligible && !empty($recommendations))
                        <p class="text-xs sm:text-sm font-semibold text-ink pt-2 border-t border-rule">
                            Visa-Free, VOA &amp; eVisa Alternatives You Can Book Right Now
                        </p>
                    @endif
                </div>
            @endif

            {{-- Nova-Style Best Pick Rationale Banner --}}
            @if ($bestPick !== null)
                <div class="fw-best-pick flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 rounded-full bg-accent text-white dark:text-slate-950 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide">
                                ✦ Best Pick · {{ $bestPick['match_score'] }}% Match
                            </span>
                            @if (($bestPick['unlocked_by'] ?? null) === 'gcc_residency')
                                <span class="rounded-full bg-warning-tint text-warning px-2.5 py-0.5 text-[11px] font-bold">🪪 Unlocked by UAE/GCC ID</span>
                            @elseif (($bestPick['unlocked_by'] ?? null) === 'us_uk_schengen')
                                <span class="rounded-full bg-accent/15 text-accent px-2.5 py-0.5 text-[11px] font-bold">🛂 Unlocked by US/UK/Schengen Visa</span>
                            @endif
                        </div>
                        <p class="font-display text-base sm:text-lg font-bold text-ink">
                            {{ $bestPick['flag'] }} {{ $bestPick['city'] }} ({{ $bestPick['iata'] }}) — {{ $bestPick['reason'] }}
                        </p>
                        <p class="text-xs text-ink-2 tabular-nums">
                            Flight from <strong class="text-ink">{{ number_format($bestPick['flight_price'], 0) }} {{ $bestPick['currency'] }}</strong>
                            · Est. total {{ $intent->tripDays }}-day trip (flight + hotel + visa):
                            <strong class="text-ink">{{ number_format($bestPick['trip_total'], 0) }} {{ $bestPick['currency'] }}</strong>
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="#card-{{ $bestPick['iata'] }}" class="btn-primary py-2 px-4 text-xs">Jump to deal &darr;</a>
                    </div>
                </div>
            @endif

            {{-- Results Metadata + Mobile List/Map Toggle --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-display text-lg sm:text-xl font-bold text-ink">
                        {{ count($recommendations) }} Eligible Weekend Trips
                        @if (!empty($intent->companionPassports))
                            <span class="text-sm font-medium text-accent">
                                (Shared by {{ implode(' + ', $intent->allPassports()) }})
                            </span>
                        @endif
                    </h2>
                    <p class="text-xs text-muted tabular-nums">
                        {{ $result['eligible_count'] }} verified visa-eligible hubs checked · {{ $result['latency_ms'] }} ms · {{ $result['cache_hit'] ? 'Cached' : 'Live' }} ({{ $result['provider_used'] }})
                    </p>
                </div>

                @if (!empty($recommendations))
                    <div class="inline-flex lg:hidden rounded-full bg-paper-3 border border-rule p-1" role="tablist" aria-label="View mode">
                        <button
                            type="button"
                            @click="setMobileView('list')"
                            :class="mobileView === 'list' ? 'bg-paper-2 text-ink shadow-xs' : 'text-muted'"
                            class="px-3.5 py-1.5 rounded-full text-xs font-bold cursor-pointer transition-colors"
                        >
                            Cards ({{ count($recommendations) }})
                        </button>
                        <button
                            type="button"
                            @click="setMobileView('map')"
                            :class="mobileView === 'map' ? 'bg-paper-2 text-ink shadow-xs' : 'text-muted'"
                            class="px-3.5 py-1.5 rounded-full text-xs font-bold cursor-pointer transition-colors"
                        >
                            Interactive Map
                        </button>
                    </div>
                @endif
            </div>

            {{-- MINDTRIP SPLIT-SCREEN EXPLORER --}}
            @if (empty($recommendations))
                <div class="rounded-3xl border border-rule bg-paper-2 p-8 sm:p-12 text-center space-y-3">
                    <h3 class="font-display text-xl font-bold text-ink">No matching flights found for those exact filters</h3>
                    <p class="text-sm text-ink-2 max-w-[52ch] mx-auto">
                        Try turning on UAE/GCC Residency or US/UK/Schengen Visa unlocks, switching to “Any Eligible” visa filter, or widening your flight budget.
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
                    {{-- LEFT PANE: PHOTO-FIRST DESTINATION CARDS --}}
                    <div :class="mobileView === 'map' ? 'hidden lg:grid' : 'grid'" class="grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                        @foreach ($recommendations as $rec)
                            @php
                                $offer = $rec->offer;
                                $iata = $offer->destinationIata;
                                $meta = $rec->destinationMeta;
                                $rule = $rec->visaRule;
                                $status = (string) ($rule['status'] ?? 'visa_free');
                                $statusLabel = $visaLabels[$status] ?? 'Eligible';
                                $glassClass = match ($status) {
                                    'visa_free' => 'fw-glass-vf',
                                    'visa_on_arrival' => 'fw-glass-voa',
                                    default => 'fw-glass-evisa',
                                };
                                $links = $signedLinksByIata[$iata] ?? $rec->affiliateLinks;
                                $flag = (string) ($meta['flag'] ?? '✈️');
                                $photo = (string) ($meta['photo'] ?? '');
                                $gradient = (string) ($meta['gradient'] ?? 'linear-gradient(135deg, #0f766e 0%, #1e293b 100%)');
                                $tagline = (string) ($meta['tagline'] ?? '');
                                $checklist = (array) ($meta['checklist'] ?? []);
                                $unlockedBy = $rule['unlocked_by'] ?? null;
                                $cardKey = $offer->originIata . '-' . $iata . '-' . $intent->departDate;
                                $waText = sprintf(
                                    "Weekend idea from %s: %s %s (%s) — %s! Flight from %s %s (est. total %s %s for %d days, %s to %s). Found on Fly-Weekender: %s",
                                    $offer->originIata,
                                    $flag,
                                    $offer->destinationCity,
                                    $iata,
                                    $statusLabel,
                                    number_format($offer->price, 0),
                                    $offer->currency,
                                    number_format($rec->estimatedTripTotal, 0),
                                    $offer->currency,
                                    $intent->tripDays,
                                    $intent->departDate,
                                    $intent->returnDate,
                                    url()->full()
                                );
                                $saveItem = [
                                    'key' => $cardKey,
                                    'iata' => $iata,
                                    'city' => $offer->destinationCity,
                                    'flag' => $flag,
                                    'photo' => $photo,
                                    'visaLabel' => $statusLabel,
                                    'dates' => $intent->departDate . ' (' . $intent->tripDays . 'd)',
                                    'priceLabel' => number_format($offer->price, 0) . ' ' . $offer->currency,
                                    'flightUrl' => $links['flight'] ?? '#',
                                ];
                            @endphp

                            <article
                                id="card-{{ $iata }}"
                                data-trip-card="{{ $iata }}"
                                class="fw-photo-card"
                            >
                                {{-- 16:10 Destination Photography Header --}}
                                <div class="fw-card-media" style="background: {{ $gradient }};">
                                    @if ($photo !== '')
                                        <img
                                            src="{{ $photo }}"
                                            alt="{{ $offer->destinationCity }}, {{ $offer->destinationCountry }}"
                                            loading="lazy"
                                            onerror="this.style.display='none'"
                                        >
                                    @endif
                                    <div class="fw-card-media-scrim"></div>

                                    {{-- Top-Left Visa & Unlock Badges --}}
                                    <div class="absolute top-3 left-3 right-14 flex flex-wrap gap-1.5">
                                        <span class="fw-glass-pill {{ $glassClass }}">
                                            {{ $statusLabel }}
                                            @if (!empty($rule['max_stay_days']))
                                                · {{ $rule['max_stay_days'] }}d
                                            @endif
                                        </span>
                                        @if ($unlockedBy === 'gcc_residency')
                                            <span class="fw-glass-pill fw-glass-dark">🪪 GCC ID Unlock</span>
                                        @elseif ($unlockedBy === 'us_uk_schengen')
                                            <span class="fw-glass-pill fw-glass-dark">🛂 Visa Unlock</span>
                                        @endif
                                    </div>

                                    {{-- Top-Right Heart Save Button --}}
                                    <button
                                        type="button"
                                        @click="$store.saved.toggle(@js($saveItem))"
                                        :aria-pressed="$store.saved.has('{{ $cardKey }}').toString()"
                                        aria-label="Save {{ $offer->destinationCity }} trip"
                                        class="absolute top-3 right-3 w-9 h-9 rounded-full bg-slate-950/60 backdrop-blur-md text-white hover:scale-105 inline-flex items-center justify-center cursor-pointer transition-transform border border-white/15"
                                    >
                                        <svg class="w-4 h-4" :fill="$store.saved.has('{{ $cardKey }}') ? '#fb7185' : 'none'" :stroke="$store.saved.has('{{ $cardKey }}') ? '#fb7185' : 'currentColor'" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                            <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                                        </svg>
                                    </button>

                                    {{-- Bottom Overlay: Destination Title & Match Score --}}
                                    <div class="absolute inset-x-3.5 bottom-3 flex items-end justify-between gap-2 text-white">
                                        <div class="min-w-0">
                                            <h3 class="font-display text-lg font-extrabold leading-tight truncate">
                                                {{ $flag }} {{ $offer->destinationCity }}
                                                <span class="mono-code text-xs font-semibold text-white/80">({{ $iata }})</span>
                                            </h3>
                                            <p class="text-xs text-white/85 truncate">{{ $offer->destinationCountry }}@if($tagline !== '') · {{ $tagline }}@endif</p>
                                        </div>
                                        <span class="fw-glass-pill fw-glass-dark shrink-0 tabular-nums">{{ $rec->matchScore }}%</span>
                                    </div>
                                </div>

                                {{-- Card Content Body --}}
                                <div class="p-4 flex-1 flex flex-col gap-3">
                                    {{-- Rationale + Route Metadata --}}
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-2">
                                        <span class="font-medium">{{ $rec->matchReason }}</span>
                                        <span class="mono-code text-[11px] text-muted">{{ $offer->airline }}</span>
                                    </div>

                                    {{-- Total Weekend Cost Breakdown Tray --}}
                                    <div class="rounded-2xl bg-paper-3/70 border border-rule p-3 grid grid-cols-2 gap-3">
                                        <div>
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[11px] font-semibold uppercase tracking-wide text-muted">Flight ({{ $intent->passengers }} pax)</span>
                                            </div>
                                            <p class="font-display text-xl font-extrabold text-ink tabular-nums mt-0.5">
                                                {{ number_format($offer->price, 0) }} <span class="text-xs font-bold">{{ $offer->currency }}</span>
                                            </p>
                                            <span class="inline-block mt-0.5 text-[11px] font-semibold {{ $rec->fitsBudget ? 'text-success' : 'text-warning' }}">
                                                {{ $rec->fitsBudget ? '✓ Fits flight budget' : 'Above flight cap' }}
                                            </span>
                                        </div>

                                        <div class="border-l border-rule pl-3">
                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-muted">Est. Total Trip</span>
                                            <p class="font-display text-xl font-extrabold text-accent tabular-nums mt-0.5">
                                                {{ number_format($rec->estimatedTripTotal, 0) }} <span class="text-xs font-bold">{{ $offer->currency }}</span>
                                            </p>
                                            <p class="text-[11px] text-muted tabular-nums mt-0.5">
                                                Hotel ~{{ number_format($rec->estimatedHotelTotal, 0) }}
                                                @if ($rec->estimatedVisaFee > 0)
                                                    · Visa ~{{ number_format($rec->estimatedVisaFee, 0) }}
                                                @else
                                                    · Free visa
                                                @endif
                                            </p>
                                        </div>
                                    </div>

                                    {{-- Multi-Passport Group Breakdown (only when 2+ passports active) --}}
                                    @if (!empty($rec->groupVisaBreakdown))
                                        <div class="rounded-xl bg-accent/8 border border-accent/20 px-3 py-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                                            <span class="font-bold text-ink">Group OK:</span>
                                            @foreach ($rec->groupVisaBreakdown as $pCode => $pRule)
                                                <span class="inline-flex items-center gap-1 rounded-full bg-paper-2 border border-rule px-2 py-0.5 font-semibold text-ink">
                                                    {{ $passportFlags[$pCode] ?? '' }} {{ $pCode }}: {{ $visaLabels[$pRule['status'] ?? ''] ?? 'OK' }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif

                                    {{-- Collapsible Pre-Flight Visa & Entry Checklist --}}
                                    <details class="group rounded-xl border border-rule bg-paper px-3 py-2 text-xs">
                                        <summary class="cursor-pointer list-none flex items-center justify-between font-semibold text-ink-2 hover:text-ink">
                                            <span>Pre-flight visa &amp; entry checklist</span>
                                            <span class="text-muted group-open:rotate-180 transition-transform">&#9662;</span>
                                        </summary>
                                        <div class="mt-2.5 pt-2 border-t border-rule space-y-2 text-ink-2">
                                            @if (!empty($rule['notes']))
                                                <p class="leading-relaxed">{{ $rule['notes'] }}</p>
                                            @endif
                                            @if (!empty($checklist))
                                                <ul class="space-y-1">
                                                    @foreach ($checklist as $step)
                                                        <li class="flex items-start gap-1.5">
                                                            <span class="text-success font-bold">✓</span>
                                                            <span>{{ $step }}</span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            @if (!empty($rule['source_url']))
                                                <p class="text-[11px] text-muted">
                                                    Source:
                                                    <a href="{{ $rule['source_url'] }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-accent">
                                                        Official Immigration Portal
                                                    </a>
                                                    @if (!empty($rule['verified_at']))
                                                        · Verified {{ $rule['verified_at'] }}
                                                    @endif
                                                </p>
                                            @endif
                                        </div>
                                    </details>

                                    {{-- Action Buttons + 1-Tap WhatsApp Share --}}
                                    <div class="mt-auto pt-1 space-y-2">
                                        <div class="flex items-center gap-2">
                                            <a
                                                href="{{ $links['flight'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn-primary flex-1 py-2.5 px-4 text-xs sm:text-sm"
                                            >
                                                Book Flight
                                            </a>
                                            <a
                                                href="https://wa.me/?text={{ rawurlencode($waText) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn-quiet py-2.5 px-3 text-xs shrink-0"
                                                title="Share this weekend trip on WhatsApp"
                                                aria-label="Share {{ $offer->destinationCity }} on WhatsApp"
                                            >
                                                WhatsApp
                                            </a>
                                        </div>
                                        <div class="grid grid-cols-3 gap-1.5 text-center">
                                            <a href="{{ $links['hotel'] }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-paper-3/80 hover:bg-paper-3 border border-rule py-1.5 text-[11px] font-semibold text-ink-2 hover:text-ink no-underline">
                                                Hotels
                                            </a>
                                            <a href="{{ $links['esim'] }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-paper-3/80 hover:bg-paper-3 border border-rule py-1.5 text-[11px] font-semibold text-ink-2 hover:text-ink no-underline">
                                                eSIM
                                            </a>
                                            <a href="{{ $links['activity'] }}" target="_blank" rel="noopener noreferrer" class="rounded-xl bg-paper-3/80 hover:bg-paper-3 border border-rule py-1.5 text-[11px] font-semibold text-ink-2 hover:text-ink no-underline">
                                                Tours
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    {{-- RIGHT PANE: STICKY LIVE INTERACTIVE LEAFLET MAP --}}
                    <aside :class="mobileView === 'map' ? 'block' : 'hidden lg:block'" aria-label="Interactive flight and visa map">
                        <div class="fw-map-shell relative">
                            <div
                                id="fw-results-map"
                                class="w-full h-full z-10"
                                data-map-payload="{{ e(json_encode($mapPayload, JSON_UNESCAPED_UNICODE)) }}"
                            ></div>
                            <div class="pointer-events-none absolute bottom-3 left-3 z-20 rounded-full bg-paper-2/90 backdrop-blur-md border border-rule px-3 py-1.5 text-[11px] font-semibold text-ink flex items-center gap-3 shadow-sm">
                                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500"></span> Visa-Free</span>
                                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-blue-500"></span> VOA</span>
                                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-500"></span> eVisa</span>
                            </div>
                        </div>
                    </aside>
                </div>
            @endif
        </section>
    @endif

    {{-- ===================================================================== --}}
    {{-- KAYAK-STYLE COLOR-CODED UPCOMING WEEKENDS STRIP                       --}}
    {{-- ===================================================================== --}}
    <section class="app-container py-8 sm:py-10">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-accent">Smart Date Picker</p>
                <h2 class="font-display text-xl sm:text-2xl font-bold text-ink mt-0.5">Upcoming Weekend Fare Windows</h2>
            </div>
            <div class="flex items-center gap-3 text-xs font-medium text-muted">
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span> Lowest</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span> Fair</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> Peak</span>
            </div>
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
                    class="fw-weekend-pill tier-{{ $wk['tier'] }} shrink-0"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-display font-bold text-sm text-ink">{{ $wk['label'] }}</span>
                        <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded-md {{ $wk['tier'] === 'cheapest' ? 'bg-success-tint text-success' : ($wk['tier'] === 'peak' ? 'bg-danger-tint text-danger' : 'bg-warning-tint text-warning') }}">
                            {{ $wk['tag'] }}
                        </span>
                    </div>
                    <span class="text-[11px] text-muted">{{ $wk['sublabel'] }} · 3 days</span>
                    <span class="text-xs font-bold text-ink-2 tabular-nums mt-1">{{ $wk['price_hint'] }}</span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- ===================================================================== --}}
    {{-- 2026–2027 GCC PUBLIC HOLIDAYS & LONG-WEEKEND MAXIMIZER                --}}
    {{-- ===================================================================== --}}
    <section id="gcc-holidays" class="app-container py-8 sm:py-10 border-t border-rule">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-warning">Middle East Leave Maximizer</p>
                <h2 class="font-display text-xl sm:text-2xl font-bold text-ink mt-0.5">2026–2027 GCC Public Holiday Escapes</h2>
                <p class="text-sm text-ink-2 mt-1">Tap any regional long weekend to instantly pull visa-eligible trips for your passport.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($holidays as $hol)
                <a
                    href="{{ route('home', [
                        'mode' => 'manual',
                        'origin_iata' => $hol['origin_iata'],
                        'passport_country' => $activePassport,
                        'depart_date' => $hol['depart_date'],
                        'trip_days' => $hol['trip_days'],
                        'budget_currency' => $activeCurrency,
                        'has_gcc_residency' => 1,
                    ]) }}"
                    class="fw-holiday-card"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted">
                            <span>{{ $hol['flag'] }}</span>
                            <span>{{ $hol['country'] }}</span>
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $hol['tier'] === 'cheapest' ? 'bg-success-tint text-success' : ($hol['tier'] === 'peak' ? 'bg-danger-tint text-danger' : 'bg-warning-tint text-warning') }}">
                            {{ $hol['tier_label'] }}
                        </span>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-bold text-ink">{{ $hol['name'] }}</h3>
                        <p class="text-xs font-semibold text-accent mt-0.5">{{ $hol['date_label'] }} · {{ $hol['trip_days'] }} days</p>
                    </div>
                    <div class="pt-2 border-t border-rule flex items-center justify-between gap-2 text-xs">
                        <span class="text-ink-2 font-medium">{{ $hol['leave_tip'] }}</span>
                        <span class="font-bold text-accent shrink-0">Explore &rarr;</span>
                    </div>
                </a>
            @endforeach
        </div>
    </section>

    {{-- ===================================================================== --}}
    {{-- POPULAR HUBS & PASSPORT QUICK ROUTES (SEO + 1-TAP EXPLORE)            --}}
    {{-- ===================================================================== --}}
    <section class="app-container py-8 border-t border-rule">
        <div class="mb-4">
            <h2 class="font-display text-lg font-bold text-ink">Popular Middle East &amp; Global Passport Guides</h2>
            <p class="text-xs sm:text-sm text-ink-2 mt-0.5">Direct visa-verified weekend flight boards for top expat corridors.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($popularLandingRoutes as $routeItem)
                <a
                    href="{{ route('landing.route', ['origin' => $routeItem['origin'], 'passport' => $routeItem['passport']]) }}"
                    class="fw-chip text-xs"
                >
                    <span>{{ $passportFlags[strtoupper($routeItem['passport'])] ?? '✈️' }}</span>
                    <span>{{ $routeItem['label'] }}</span>
                </a>
            @endforeach
        </div>
    </section>
</div>
@endsection
