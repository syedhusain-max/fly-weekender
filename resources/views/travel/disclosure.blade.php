@extends('layouts.app')

@section('title', 'Privacy, Terms & Affiliate Disclosure: Fly-Weekender')

@section('content')
<div class="app-container py-12 sm:py-16">
    <article class="max-w-[65ch] mx-auto">
        <header class="pb-8 border-b border-rule">
            <h1 class="text-[clamp(1.75rem,3vw,2.5rem)] leading-tight tracking-[-0.025em] font-semibold text-ink">
                Privacy Policy, Terms of Use &amp; Affiliate Disclosure
            </h1>
            <p class="mt-3 text-base text-ink-2">
                Transparency and safety commitments for Fly-Weekender.
            </p>
        </header>

        <section class="py-7 border-b border-rule space-y-2.5">
            <h2 class="text-lg font-semibold text-ink">Affiliate Disclosure</h2>
            <p class="text-base text-ink-2 leading-relaxed">
                Fly-Weekender participates in travel affiliate programs (including Travelpayouts, Aviasales, Hotellook, Airalo, and Viator). When you click an outbound deal link and complete a booking, we may earn a commission at no extra cost to you. Outbound links are generated deterministically with partner tracking IDs.
            </p>
        </section>

        <section class="py-7 border-b border-rule space-y-2.5">
            <h2 class="text-lg font-semibold text-ink">Visa Accuracy Disclaimer</h2>
            <p class="text-base text-ink-2 leading-relaxed">
                Visa eligibility labels (Visa-Free, Visa on Arrival, eVisa) come from a curated database with official source links and verification dates, not AI generation. Entry rules can change without notice based on residency permits, transit airports, or passport validity. Always verify requirements with the destination’s official embassy or airline prior to travel.
            </p>
        </section>

        <section class="py-7 border-b border-rule space-y-2.5">
            <h2 class="text-lg font-semibold text-ink">Privacy Policy</h2>
            <p class="text-base text-ink-2 leading-relaxed">
                We log anonymized search queries, parsed filter parameters, latency, and SHA-256 hashed IP click events strictly to improve search accuracy and attribute affiliate referrals. We do not collect payment card numbers, passport numbers, or personal identity documents.
            </p>
        </section>

        <section class="py-7 border-b border-rule space-y-2.5">
            <h2 class="text-lg font-semibold text-ink">Terms of Use</h2>
            <p class="text-base text-ink-2 leading-relaxed">
                Fly-Weekender is an informational metasearch tool. All flight bookings, hotel reservations, eSIM purchases, and tour tickets are fulfilled directly on third-party partner websites under their respective terms, pricing, and refund policies. Fares shown are indicative and subject to live partner availability.
            </p>
        </section>

        <div class="pt-8">
            <a href="{{ route('home') }}" class="btn-quiet">Back to trip finder</a>
        </div>
    </article>
</div>
@endsection
