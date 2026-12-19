{{--
    Full-screen search loader, shown while a search request is in flight.
    Rendered inside <template x-if="searching"> in travel/index.blade.php,
    so it must keep exactly one root element. The three stages are the real
    steps TripSearchOrchestrator runs; their timing is approximate, so earlier
    stages are dimmed rather than ticked off as done.
--}}
<div
    x-data="{
        stage: 0,
        stages: [
            'Reading your request',
            'Checking entry rules for your passport',
            'Checking live fares',
        ],
        init() {
            this.timers = [
                setTimeout(() => this.stage = 1, 1400),
                setTimeout(() => this.stage = 2, 3000),
            ];
        },
        destroy() {
            (this.timers || []).forEach(clearTimeout);
        },
    }"
    class="w-full max-w-[22rem] px-6 text-center"
>
    {{-- Split-flap board: cycles through destinations the search can return --}}
    <div class="fw-flap mx-auto" aria-hidden="true">
        <div class="fw-flap__window">
            <div class="fw-flap__strip">
                @foreach (['TBS', 'MLE', 'EVN', 'BKK', 'ALA', 'IST', 'AMM', 'GYD', 'CMB', 'TAS', 'TBS'] as $code)
                    <div class="fw-flap__row">
                        @foreach (str_split($code) as $letter)
                            <span class="fw-flap__cell">{{ $letter }}</span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <p class="mt-6 text-lg font-semibold tracking-[-0.02em] text-ink">Finding weekend trips</p>

    <ol class="mt-4 space-y-1.5 text-sm text-left inline-block">
        <template x-for="(label, i) in stages" :key="i">
            <li class="flex items-center gap-2.5 transition-colors duration-300"
                :class="i === stage ? 'text-ink' : (i < stage ? 'text-muted' : 'text-muted/60')"
                :aria-current="i === stage ? 'step' : null">
                <span class="inline-block w-1.5 h-1.5 rounded-full shrink-0"
                      :class="i === stage ? 'bg-accent fw-flap__pulse' : 'bg-rule'"></span>
                <span x-text="label"></span>
            </li>
        </template>
    </ol>

    <p class="mt-5 text-xs text-muted">Live fares can take a few seconds.</p>
    <span class="sr-only" x-text="stages[stage] + '…'"></span>
</div>
