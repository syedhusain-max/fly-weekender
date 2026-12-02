@extends('layouts.app')

@section('title', $seoTitle ?? 'Fly-Weekender: Where Can You Fly This Weekend?')
@if (!empty($seoDescription))
    @section('meta_description', $seoDescription)
@endif

@section('content')
@php
    $intent = $result['intent'] ?? null;
    $recommendations = $result['recommendations'] ?? [];
    $selectedOrigin = $intent?->originIata ?? strtoupper((string) request('origin_iata', 'DXB'));
    $selectedPassport = $intent?->passportCountry ?? strtoupper((string) request('passport_country', 'IN'));
    $selectedDepart = $intent?->departDate ?? (string) request('depart_date', now()->next(\Carbon\CarbonInterface::FRIDAY)->toDateString());
    $selectedDays = $intent?->tripDays ?? (int) request('trip_days', 3);
    $selectedBudget = $intent?->budgetAmount ?? (request('budget_amount') !== null && request('budget_amount') !== '' ? request('budget_amount') : 1500);
    $selectedCurrency = $intent?->budgetCurrency ?? strtoupper((string) request('budget_currency', 'AED'));
    $selectedVisaPref = $intent?->visaPreference ?? (string) request('visa_preference', 'any_eligible');
    $selectedDirectOnly = $intent?->directOnly ?? request()->boolean('direct_only');
    $selectedPassengers = $intent?->passengers ?? (int) request('passengers', 1);

    $visaLabels = [
        'any_eligible' => 'Any Eligible (Visa-Free / VOA / eVisa)',
        'visa_free' => 'Visa-Free Only',
        'visa_on_arrival' => 'Visa on Arrival Only',
        'evisa' => 'eVisa Only',
    ];

    $globeRoutes = [];
    if ($result !== null && count($recommendations) > 0) {
        foreach ($recommendations as $recItem) {
            $globeRoutes[] = [
                'iata' => $recItem->offer->destinationIata,
                'city' => $recItem->offer->destinationCity,
                'status' => $recItem->visaRule['status'] ?? 'visa_on_arrival',
            ];
        }
        $tcGlobe = $result['target_check'] ?? null;
        if ($tcGlobe !== null && !empty($tcGlobe['offer'])) {
            $globeRoutes[] = [
                'iata' => $tcGlobe['offer']->destinationIata,
                'city' => $tcGlobe['offer']->destinationCity,
                'status' => $tcGlobe['status'] ?? 'visa_required',
            ];
        }
    } elseif ($result === null) {
        $globeRoutes = [
            ['iata' => 'MCT', 'city' => 'Muscat', 'status' => 'visa_free'],
            ['iata' => 'TBS', 'city' => 'Tbilisi', 'status' => 'evisa'],
            ['iata' => 'MLE', 'city' => 'Male', 'status' => 'visa_on_arrival'],
            ['iata' => 'BKK', 'city' => 'Bangkok', 'status' => 'visa_free'],
            ['iata' => 'GYD', 'city' => 'Baku', 'status' => 'evisa'],
            ['iata' => 'EVN', 'city' => 'Yerevan', 'status' => 'visa_on_arrival'],
            ['iata' => 'ALA', 'city' => 'Almaty', 'status' => 'visa_free'],
            ['iata' => 'KUL', 'city' => 'Kuala Lumpur', 'status' => 'visa_free'],
            ['iata' => 'CMB', 'city' => 'Colombo', 'status' => 'visa_on_arrival'],
            ['iata' => 'SIN', 'city' => 'Singapore', 'status' => 'evisa'],
        ];
    }
@endphp

<div
    x-data="{
        query: @js($rawQuery),
        showEditor: @js(request('mode') === 'manual'),
        submitting: false,
        pickSample(text) {
            this.query = text;
            this.submitting = true;
            this.$nextTick(() => this.$refs.searchForm.submit());
        }
    }"
>
    {{-- Apple Spotlight + Interactive 3D Three.js Globe Hero --}}
    <section class="pt-10 pb-8 sm:pt-14 sm:pb-12">
        <div class="app-container">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-center">
                <div class="lg:col-span-7 min-w-0">
                    <h1 class="text-[clamp(2.25rem,4.5vw,3.5rem)] leading-[1.06] tracking-[-0.03em] font-semibold text-ink max-w-[19ch]">
                        Find where your passport can fly this weekend.
                    </h1>
                    <p class="mt-4 text-base sm:text-lg leading-relaxed text-ink-2 max-w-[46ch]">
                        Enter your passport, city, days, and budget, or edit filters.
                    </p>

                    <form x-ref="searchForm" method="GET" action="{{ route('home') }}" @submit="submitting = true" class="mt-7 max-w-[760px]">
                        <div class="spotlight-shell">
                            <div class="flex items-center flex-1 min-w-0">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="text-muted shrink-0 ml-2">
                                    <circle cx="11" cy="11" r="7" />
                                    <path d="m20 20-3.5-3.5" />
                                </svg>
                                <input
                                    type="text"
                                    name="q"
                                    x-model="query"
                                    data-spotlight-input
                                    aria-label="Describe your weekend trip"
                                    placeholder="Dubai with an Indian passport, 3 days off, budget 1500 AED"
                                    class="spotlight-input"
                                />
                                <span class="kbd-hint mr-2" aria-hidden="true">⌘K</span>
                            </div>
                            <button
                                type="submit"
                                :disabled="submitting"
                                class="btn-primary shrink-0"
                            >
                                <span x-text="submitting ? 'Searching…' : 'Find Trips'">Find Trips</span>
                            </button>
                        </div>
                    </form>

                    <div class="mt-4 flex flex-wrap items-center gap-2 max-w-[760px]">
                        @foreach ($sampleQueries as $sample)
                            <button
                                type="button"
                                @click="pickSample(@js($sample))"
                                class="btn-quiet text-left"
                            >
                                {{ $sample }}
                            </button>
                        @endforeach
                    </div>

                    <div class="mt-4">
                        <button
                            type="button"
                            @click="showEditor = !showEditor"
                            class="text-xs font-medium text-accent hover:text-accent-hover underline underline-offset-4 whitespace-nowrap cursor-pointer"
                        >
                            <span x-text="showEditor ? 'Hide filters' : 'Manual filters'">Manual filters</span>
                        </button>
                    </div>
                </div>

                {{-- Interactive Three.js 3D Globe --}}
                <div class="lg:col-span-5 min-w-0">
                    <div class="globe-stage">
                        <canvas
                            class="globe-canvas"
                            data-flight-globe
                            data-origin="{{ $selectedOrigin }}"
                            data-routes='@json($globeRoutes)'
                            role="img"
                            aria-label="Interactive 3D globe showing weekend flight corridors from {{ $selectedOrigin }}"
                        ></canvas>
                        <div class="globe-hud">
                            <span class="rounded-pill bg-paper-2 border border-rule px-3 py-1 text-xs font-medium text-ink-2 tabular-nums">
                                <span class="mono-code text-ink">{{ $selectedOrigin }}</span>
                                <span data-globe-caption class="ml-1.5">Drag to orbit</span>
                            </span>
                            <button
                                type="button"
                                data-globe-toggle
                                aria-pressed="true"
                                class="globe-toggle"
                            >
                                <span data-globe-toggle-label>Pause globe</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="app-container">
        {{-- Manual / Editable Filter Drawer (Grid-Row Smooth Accordion) --}}
        <div class="drawer-grid" :class="showEditor && 'is-open'" x-cloak>
            <div class="drawer-inner">
                <section aria-label="Deterministic search filters" class="bg-paper-2 rounded-card border border-rule p-6 mb-8">
                    <div class="flex items-center justify-between gap-4 mb-5">
                        <div>
                            <h2 class="text-base font-semibold text-ink">Deterministic search filters</h2>
                            <p class="text-xs text-muted mt-0.5">Adjust any parsed value directly without calling AI.</p>
                        </div>
                        <button type="button" @click="showEditor = false" class="btn-quiet">Close</button>
                    </div>

                    <form method="GET" action="{{ route('home') }}" @submit="submitting = true" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <input type="hidden" name="mode" value="manual">
                        <input type="hidden" name="q" :value="query">

                        <div>
                            <label for="origin_iata" class="block text-xs font-medium text-ink-2 mb-1.5">Origin airport</label>
                            <select id="origin_iata" name="origin_iata" class="field-control">
                                @foreach ($airports as $airport)
                                    <option value="{{ $airport->iata }}" @selected($selectedOrigin === $airport->iata)>
                                        {{ $airport->city }} ({{ $airport->iata }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="passport_country" class="block text-xs font-medium text-ink-2 mb-1.5">Passport</label>
                            <select id="passport_country" name="passport_country" class="field-control">
                                @foreach ($passports as $code => $label)
                                    <option value="{{ $code }}" @selected($selectedPassport === $code)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="depart_date" class="block text-xs font-medium text-ink-2 mb-1.5">Departure date</label>
                            <input id="depart_date" type="date" name="depart_date" value="{{ $selectedDepart }}" class="field-control tabular-nums">
                        </div>

                        <div>
                            <label for="trip_days" class="block text-xs font-medium text-ink-2 mb-1.5">Trip days (1 to 30)</label>
                            <input id="trip_days" type="number" name="trip_days" min="1" max="30" value="{{ $selectedDays }}" class="field-control tabular-nums">
                        </div>

                        <div>
                            <label for="budget_amount" class="block text-xs font-medium text-ink-2 mb-1.5">Max flight budget</label>
                            <input id="budget_amount" type="number" name="budget_amount" min="50" step="50" value="{{ $selectedBudget }}" class="field-control tabular-nums">
                        </div>

                        <div>
                            <label for="budget_currency" class="block text-xs font-medium text-ink-2 mb-1.5">Currency</label>
                            <select id="budget_currency" name="budget_currency" class="field-control">
                                @foreach (['AED', 'USD', 'INR', 'GBP', 'EUR'] as $cur)
                                    <option value="{{ $cur }}" @selected($selectedCurrency === $cur)>{{ $cur }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="visa_preference" class="block text-xs font-medium text-ink-2 mb-1.5">Visa preference</label>
                            <select id="visa_preference" name="visa_preference" class="field-control">
                                @foreach ($visaLabels as $val => $label)
                                    <option value="{{ $val }}" @selected($selectedVisaPref === $val)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex flex-col justify-between gap-2">
                            <div>
                                <label for="passengers" class="block text-xs font-medium text-ink-2 mb-1.5">Travelers</label>
                                <input id="passengers" type="number" name="passengers" min="1" max="9" value="{{ $selectedPassengers }}" class="field-control tabular-nums">
                            </div>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-ink-2 cursor-pointer">
                                <input type="checkbox" name="direct_only" value="1" @checked($selectedDirectOnly) class="rounded border-rule-2 text-accent">
                                <span>Non-stop flights only</span>
                            </label>
                        </div>

                        <div class="sm:col-span-2 lg:col-span-4 flex justify-end pt-2">
                            <button type="submit" :disabled="submitting" class="btn-ink">
                                <span x-text="submitting ? 'Applying…' : 'Apply filters'">Apply filters</span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        @if ($result !== null && $intent !== null)
            {{-- Editable Filter Summary Tray --}}
            <section aria-label="Active search filters" class="bg-paper-3 rounded-tray p-4 sm:p-5 mb-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-ink-2 mr-1">Active filters</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink">From: {{ $intent->originIata }}</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink">Passport: {{ $intent->passportCountry }}</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink tabular-nums">{{ $intent->departDate }} to {{ $intent->returnDate }} ({{ $intent->tripDays }}d)</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink tabular-nums">Budget: {{ $intent->budgetAmount !== null ? number_format($intent->budgetAmount) . ' ' . $intent->budgetCurrency : 'Any (' . $intent->budgetCurrency . ')' }}</span>
                        <span class="rounded-pill bg-info-tint px-3 py-1 font-medium text-info">Visa: {{ str_replace('_', ' ', ucfirst($intent->visaPreference)) }}</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink">Direct: {{ $intent->directOnly ? 'Yes' : 'No' }}</span>
                        <span class="rounded-pill bg-paper-2 px-3 py-1 font-medium text-ink tabular-nums">{{ $intent->passengers }} {{ $intent->passengers === 1 ? 'Traveler' : 'Travelers' }}</span>
                    </div>

                    <button
                        type="button"
                        @click="showEditor = !showEditor"
                        class="btn-quiet bg-paper-2 shrink-0"
                    >
                        Edit filters
                    </button>
                </div>

                <dl class="mt-3.5 pt-3 border-t border-rule flex flex-wrap items-center gap-x-6 gap-y-1.5 text-xs text-muted">
                    <div class="flex items-center gap-1.5">
                        <dt>Parser</dt>
                        <dd class="font-medium text-ink-2">{{ $intent->parserUsed }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt>Provider</dt>
                        <dd class="font-medium text-ink-2">{{ $result['provider_used'] }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt>Latency</dt>
                        <dd class="font-medium text-ink-2 tabular-nums">{{ $result['latency_ms'] }} ms</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt>Cache</dt>
                        <dd class="font-medium text-ink-2">{{ $result['cache_hit'] ? 'HIT' : 'MISS' }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt>Freshness</dt>
                        <dd class="font-medium text-ink-2">{{ \Carbon\Carbon::parse($result['fetched_at'] ?? now())->diffForHumans() }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt>Eligible destinations</dt>
                        <dd class="font-medium text-ink-2 tabular-nums">{{ $result['eligible_count'] }}</dd>
                    </div>
                </dl>
            </section>

            {{-- Notices for Fixture Mode or AI Fallback --}}
            @if ($result['provider_used'] === 'fixture')
                <div class="mb-5 rounded-control bg-warning-tint px-5 py-3.5 text-xs sm:text-sm text-warning">
                    <strong class="font-semibold">Dev Fixture Fares:</strong> Showing sample flight fares offline. Add Gemini and Travelpayouts keys in <code class="mono-code">.env</code> for live pricing.
                </div>
            @endif

            @if ($intent->hadFallback)
                <div class="mb-5 rounded-control bg-info-tint px-5 py-3.5 text-xs sm:text-sm text-info">
                    <strong class="font-semibold">Graceful Fallback Active:</strong> AI parsing was unavailable or timed out, so deterministic parsing handled your query automatically. Refine any chip above with Edit filters.
                </div>
            @endif

            {{-- Direct Answer Split Panel (Single Containment Layer) --}}
            @php $targetCheck = $result['target_check'] ?? null; @endphp
            @if ($targetCheck !== null)
                @php
                    $tcEligible = (bool) ($targetCheck['eligible'] ?? false);
                    $tcKnown = (bool) ($targetCheck['known'] ?? false);
                    $tcStatus = (string) ($targetCheck['status'] ?? 'unknown');
                    $tcOffer = $targetCheck['offer'] ?? null;
                    $tcLinks = $targetCheck['signed_links'] ?? [];
                    $tcBadge = $tcEligible
                        ? 'bg-success-tint text-success'
                        : ($tcKnown ? 'bg-error-tint text-error' : 'bg-warning-tint text-warning');
                    $tcStatusLabel = match ($tcStatus) {
                        'visa_free' => 'Visa-Free',
                        'visa_on_arrival' => 'Visa on Arrival',
                        'evisa' => 'eVisa Required',
                        'visa_required' => 'Advance Visa Required',
                        default => 'Check Embassy Rules',
                    };
                @endphp
                <section class="mb-8 rounded-card bg-paper-2 border border-rule p-6">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
                        <div class="{{ ($tcOffer !== null && !empty($tcLinks['flight'])) ? 'md:col-span-8' : 'md:col-span-12' }} space-y-2.5 min-w-0">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="inline-flex items-center rounded-pill px-3 py-1 text-xs font-semibold {{ $tcBadge }}">
                                    {{ $tcStatusLabel }}
                                </span>
                                <span class="text-xs font-medium text-muted">Passport: {{ $intent->passportCountry }}</span>
                            </div>

                            <h2 class="text-lg sm:text-xl font-semibold text-ink leading-snug">
                                @if ($tcEligible)
                                    Yes &mdash; {{ $targetCheck['country_name'] }} ({{ $targetCheck['country_code'] }}) is {{ $tcStatusLabel }} for {{ $intent->passportCountry }} Passports
                                @elseif ($tcKnown)
                                    Advance Visa Required for {{ $targetCheck['country_name'] }} ({{ $targetCheck['country_code'] }})
                                @else
                                    Visa Rules Not Yet Curated for {{ $targetCheck['country_name'] }} ({{ $targetCheck['country_code'] }})
                                @endif
                            </h2>

                            <p class="text-sm text-ink-2 leading-relaxed max-w-[65ch]">
                                {{ $targetCheck['notes'] ?? 'We do not have verified entry rules for this country in our curated database yet. Please verify directly with the destination embassy or IATA Timatic.' }}
                            </p>

                            @if (!empty($targetCheck['verified_at']) || !empty($targetCheck['source_url']))
                                <div class="flex flex-wrap items-center gap-4 pt-1 text-xs text-muted">
                                    <span>Verified {{ $targetCheck['verified_at'] ?? 'N/A' }}</span>
                                    @if (!empty($targetCheck['source_url']))
                                        <a href="{{ $targetCheck['source_url'] }}" target="_blank" rel="noopener noreferrer" class="text-ink-2 underline underline-offset-4 hover:text-ink">
                                            Official visa source
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if ($tcOffer !== null && !empty($tcLinks['flight']))
                            <div class="md:col-span-4 md:border-l md:border-rule md:pl-6 space-y-2 min-w-0">
                                <p class="text-xs font-medium text-muted">
                                    Indicative flight to {{ $tcOffer->destinationCity }} <span class="mono-code">({{ $tcOffer->destinationIata }})</span>
                                </p>
                                <p class="text-2xl font-semibold text-ink tabular-nums">
                                    {{ number_format($tcOffer->price, 0) }}
                                    <span class="text-sm font-medium text-muted">{{ $tcOffer->currency }}</span>
                                </p>
                                <p class="text-xs text-ink-2">
                                    {{ $tcOffer->airline }}, {{ $tcOffer->transfers === 0 ? 'Non-stop' : $tcOffer->transfers . ' stop' }}
                                </p>
                                <div class="pt-2">
                                    <a href="{{ $tcLinks['flight'] }}" target="_blank" rel="noopener noreferrer" class="btn-ink w-full">
                                        Check {{ $targetCheck['country_name'] }} flights
                                    </a>
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                @if (!$tcEligible && count($recommendations) > 0)
                    <h3 class="text-base font-semibold text-ink mb-4">
                        Visa-Free, VOA &amp; eVisa Alternatives You Can Book Right Now
                    </h3>
                @endif
            @endif

            {{-- Apple Wallet Boarding-Pass Grid --}}
            @if (count($recommendations) > 0)
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach ($recommendations as $rec)
                        @php
                            $offer = $rec->offer;
                            $visa = $rec->visaRule;
                            $links = $signedLinksByIata[$offer->destinationIata] ?? [];
                            $badgeClass = match ($visa['status']) {
                                'visa_free' => 'bg-success-tint text-success',
                                'visa_on_arrival' => 'bg-info-tint text-info',
                                default => 'bg-warning-tint text-warning',
                            };
                            $visaLabel = match ($visa['status']) {
                                'visa_free' => 'Visa-Free',
                                'visa_on_arrival' => 'Visa on Arrival',
                                'evisa' => 'eVisa',
                                default => $visa['status'],
                            };
                            $hours = intdiv($offer->durationMinutes, 60);
                            $mins = $offer->durationMinutes % 60;
                        @endphp

                        <article
                            class="boarding-pass flex flex-col justify-between p-6"
                            data-globe-focus="{{ $offer->destinationIata }}"
                            data-reveal
                            style="--i: {{ $loop->index }}"
                        >
                            <div>
                                {{-- Boarding Pass Route Header --}}
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 text-xs mono-code text-ink-2">
                                        <span>{{ $offer->originIata }}</span>
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="text-muted">
                                            <path d="M5 12h14" />
                                            <path d="m13 6 6 6-6 6" />
                                        </svg>
                                        <span class="text-ink">{{ $offer->destinationIata }}</span>
                                    </div>

                                    <span class="inline-flex items-center rounded-pill px-2.5 py-1 text-xs font-semibold {{ $badgeClass }}">
                                        {{ $visaLabel }}
                                    </span>
                                </div>

                                {{-- Destination Title --}}
                                <div class="mt-3">
                                    <h3 class="text-xl font-semibold text-ink leading-tight">
                                        {{ $offer->destinationCity }}
                                        <span class="mono-code text-sm font-medium text-muted ml-1">({{ $offer->destinationIata }})</span>
                                    </h3>
                                    <div class="mt-1 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                                        <span>{{ $offer->destinationCountry }}</span>
                                        @if ($visa['max_stay_days'])
                                            <span class="tabular-nums">Up to {{ $visa['max_stay_days'] }} days</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="pass-divider my-4"></div>

                                {{-- Fare & Budget Status --}}
                                <div class="flex items-baseline justify-between gap-3">
                                    <div>
                                        <p class="text-2xl font-semibold text-ink tabular-nums">
                                            {{ number_format($offer->price, 0) }}
                                            <span class="text-sm font-medium text-muted">{{ $offer->currency }}</span>
                                        </p>
                                        <p class="text-xs text-muted tabular-nums mt-0.5">
                                            Round-trip for {{ $intent->passengers }} {{ $intent->passengers === 1 ? 'traveler' : 'travelers' }}
                                        </p>
                                    </div>

                                    @if ($rec->fitsBudget)
                                        <span class="rounded-pill bg-success-tint px-2.5 py-1 text-xs font-semibold text-success whitespace-nowrap">Within Budget</span>
                                    @else
                                        <span class="rounded-pill bg-error-tint px-2.5 py-1 text-xs font-semibold text-error whitespace-nowrap">Over Budget</span>
                                    @endif
                                </div>

                                {{-- Flight Spec Grid --}}
                                <dl class="mt-4 pt-3 border-t border-rule grid grid-cols-3 gap-2 text-xs">
                                    <div class="min-w-0">
                                        <dt class="text-muted">Carrier</dt>
                                        <dd class="font-medium text-ink truncate mt-0.5">{{ $offer->airline }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted">Routing</dt>
                                        <dd class="font-medium text-ink mt-0.5">{{ $offer->transfers === 0 ? 'Non-stop' : $offer->transfers . ' stop' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted">Flight time</dt>
                                        <dd class="font-medium text-ink tabular-nums mt-0.5">{{ $hours }}h {{ $mins }}m</dd>
                                    </div>
                                </dl>

                                @if (!empty($visa['notes']))
                                    <p class="mt-3 text-xs text-ink-2 leading-relaxed">{{ $visa['notes'] }}</p>
                                @endif

                                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                                    <span>Verified {{ $visa['verified_at'] ?? 'N/A' }}</span>
                                    @if (!empty($visa['source_url']))
                                        <a href="{{ $visa['source_url'] }}" target="_blank" rel="noopener noreferrer" class="text-ink-2 underline underline-offset-4 hover:text-ink">
                                            Official source
                                        </a>
                                    @endif
                                </div>
                            </div>

                            {{-- Partner Actions --}}
                            <div class="mt-5 pt-4 border-t border-rule space-y-2">
                                <a
                                    href="{{ $links['flight'] ?? '#' }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn-ink w-full"
                                >
                                    Check flight deal
                                </a>

                                <div class="grid grid-cols-3 gap-2">
                                    <a href="{{ $links['hotel'] ?? '#' }}" target="_blank" rel="noopener noreferrer" class="btn-quiet">
                                        Hotels
                                    </a>
                                    <a href="{{ $links['esim'] ?? '#' }}" target="_blank" rel="noopener noreferrer" class="btn-quiet">
                                        eSIM
                                    </a>
                                    <a href="{{ $links['activity'] ?? '#' }}" target="_blank" rel="noopener noreferrer" class="btn-quiet">
                                        Tours
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="bg-paper-2 rounded-card border border-rule p-8 text-center">
                    <h3 class="text-base font-semibold text-ink">No matching flights found for those exact filters</h3>
                    <p class="mt-1.5 text-sm text-muted max-w-[48ch] mx-auto">
                        Try switching Visa Preference to Any Eligible or unchecking Non-stop flights only.
                    </p>
                    <button type="button" @click="showEditor = true" class="btn-ink mt-5">
                        Adjust filters
                    </button>
                </div>
            @endif
        @else
            {{-- Sticky Diptych: Popular Weekend Routes (No Middle Dots, Scroll-Choreographed) --}}
            @if (!empty($popularLandingRoutes))
                <section class="mt-8 pt-12 border-t border-rule" data-scroll-item>
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
                        <div class="lg:col-span-5 sticky-pane">
                            <h2 class="text-[clamp(1.5rem,2.5vw,2rem)] leading-tight tracking-[-0.025em] font-semibold text-ink">
                                Popular weekend routes
                            </h2>
                            <p class="mt-3 text-sm sm:text-base text-ink-2 max-w-[38ch]">
                                Open curated visa-free, visa-on-arrival, and eVisa weekend corridors by departure hub and passport with zero AI latency.
                            </p>
                        </div>

                        <div class="lg:col-span-7 border-t border-rule">
                            @foreach ($popularLandingRoutes as $item)
                                @php
                                    $routeParts = explode(' · ', $item['label'], 2);
                                    $routeOriginLabel = $routeParts[0] ?? $item['label'];
                                    $routePassportLabel = $routeParts[1] ?? '';
                                @endphp
                                <a
                                    href="{{ route('landing.route', ['origin' => $item['origin'], 'passport' => $item['passport']]) }}"
                                    data-globe-focus="{{ strtoupper($item['origin']) }}"
                                    class="route-row no-underline"
                                >
                                    <span class="text-sm font-medium text-ink">{{ $routeOriginLabel }}</span>
                                    <span class="text-xs text-muted">{{ $routePassportLabel }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            {{-- Three-Column Hairline Spec Strip (Replaces Generic 3-Card Boxes) --}}
            <section aria-label="How Fly-Weekender works" class="mt-14 pt-10 border-t border-rule" data-scroll-item>
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <div>
                        <dt class="text-base font-semibold text-ink">Deterministic visa rules</dt>
                        <dd class="mt-2 text-sm text-ink-2 leading-relaxed">
                            AI never invents visa policies. Every destination passes through curated passport tables with official embassy links and verification dates.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-base font-semibold text-ink">Editable search filters</dt>
                        <dd class="mt-2 text-sm text-ink-2 leading-relaxed">
                            Every extracted origin, passport, travel window, and budget renders as a visible filter chip you can adjust directly.
                        </dd>
                    </div>
                    <div>
                        <dt class="text-base font-semibold text-ink">Signed click attribution</dt>
                        <dd class="mt-2 text-sm text-ink-2 leading-relaxed">
                            Outbound links for flights, hotels, Airalo eSIMs, and Viator tours run through signed redirects recorded in Telemetry.
                        </dd>
                    </div>
                </dl>
            </section>
        @endif
    </div>
</div>
@endsection
