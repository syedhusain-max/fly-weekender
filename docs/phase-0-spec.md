# Phase 0: 1-Page Spec & Failure Boundaries — Fly-Weekender (Visa-Aware Weekend Finder)

**Stack:** Laravel 13 (PHP 8.3+) · SQLite (dev) / PostgreSQL or MySQL (prod) · Blade + Tailwind CSS v4 + Alpine.js  
**Business Model:** B2C Affiliate Metasearch (Travelpayouts Marker Attribution across Flights, Hotels, Airalo eSIMs, Activities)  
**Playbook Alignment:** AI Forward Deployed Engineer (FDE) Playbook — Phases 0 → 5

---

## 1. V1 Thin Vertical Slice
Enable a traveler to enter a natural-language weekend trip query (e.g., *"I am in Dubai with an Indian passport, 3 days off next weekend, budget 1500 AED"*) **or** use standard manual filters, and receive:
1. **Editable Search Chips** showing the AI-parsed + deterministically validated parameters (Origin, Passport, Dates/Days, Budget, Visa Preference, Non-Stop toggle).
2. **Eligible Destinations Only** — strictly filtered against our curated deterministic `visa_rules` database (`visa_free`, `visa_on_arrival`, `evisa`).
3. **Live/Cached Flight Offers** ranked against the user's budget, paired with **server-tracked affiliate links** for Flights, Hotels, eSIMs (Airalo), and Activities.
4. **Full Click-to-Outcome Telemetry** (`search_logs` + `outbound_clicks` via `/go/{clickId}`).

### Strictly Out of Scope for V1
- In-app flight checkout / ticket issuance / PNR / refunds (affiliate handoff only)
- Multi-city itineraries, trains, buses, cabs, travel insurance
- User accounts / saved wallets / B2B agency portal (parked in `docs/b2b-notes.md`)

---

## 2. AI vs. Deterministic Code Boundary

| Concern | Owner | Rule |
| :--- | :--- | :--- |
| Natural-language intent extraction (`origin`, `passport`, `dates`, `budget`, `visa_preference`, `direct_only`, `passengers`) | **AI (`GeminiIntentParser`)** | Strict JSON `responseSchema`, `5s` hard timeout, `512` max output tokens. **Proposes only, never executes.** |
| Non-AI fallback parsing (`RuleBasedFallbackParser`) | **Deterministic PHP** | Runs automatically when `GEMINI_API_KEY` is unset, Gemini times out, or JSON fails validation. |
| Parameter validation & normalization | **Deterministic PHP** | Validates IATA codes against `airports` table, ISO-2 passport codes, future dates, positive budget/passengers. |
| **Visa eligibility rules** (`visa_free`, `visa_on_arrival`, `evisa`, `visa_required`) | **Deterministic DB (`visa_rules`)** | **AI NEVER guesses or answers visa rules.** Every rule includes `source_url` and `verified_at`. |
| Flight search, currency/budget math & caching | **Deterministic PHP** | Short-TTL cache (`900s`), strict `FlightOfferDTO` mapping, `6s` provider timeout. |
| Affiliate URL generation & redirect tracking | **Deterministic PHP** | Server-side `TravelpayoutsLinkBuilder` embeds `marker` + `sub_id`; logged via `outbound_clicks`. |

---

## 3. Worst-Case Failure Analysis & Guardrails
> *"If the AI makes a mistake here, what's the worst that happens?"*

| Risk | Severity | FDE Guardrail |
| :--- | :--- | :--- |
| AI misreads origin, dates, or budget | **Low (Wrong Filter)** | Always render parsed parameters as **visible, user-editable filter chips** + full manual search fallback. |
| Wrong or outdated visa status shown | **High (Travel Disruption)** | AI never supplies visa rules. Deterministic `visa_rules` table stores `source_url` + `verified_at`, and UI shows mandatory embassy/Timatic verification disclaimer. |
| Gemini API slow, down, or rate-limited | **Medium (UX)** | Hard `5s` timeout → automatic fallback to `RuleBasedFallbackParser` (`had_fallback = true`) + manual form. |
| Travelpayouts API slow or empty | **Medium (UX)** | Short-TTL cache-first lookup, `6s` timeout, clean empty/partial UI states, fixture adapter for offline dev. |
| Prompt injection or token-cost abuse | **Medium (Cost/Abuse)** | Input length caps, per-IP rate limiting, strict JSON schema, `maxOutputTokens: 512`, zero AI access to DB/actions. |
| Broken affiliate attribution | **Medium (Revenue Loss)** | All partner URLs built server-side with `marker` + `sub_id` and logged before redirect. |

---

## 4. Measurable V1 KPIs & Phase Gates
- **Phase 0 Gate:** 1-page spec, failure boundaries, and Laravel 13 scaffold complete.
- **Phase 1 Gate:** `php artisan travel:smoke-test --live` passes against live Gemini + Travelpayouts APIs with strict DTO mapping.
- **Phase 2 Gate:** Complete E2E web flow (AI search → editable chips → visa-filtered flights + hotel/eSIM/activity links → tracked redirect).
- **Phase 3 Gate:** Automated eval suite (30–50+ messy queries including typos, relative dates, prompt injections) hits **≥95% pass rate**.
- **Phase 4 Gate:** Cache hits `<100ms` (`$0` AI cost), AI hard timeout `≤5s`, rate limits + Privacy/Terms/Affiliate Disclosure pages live, zero secrets in git.
- **Phase 5 Gate:** All **16 items** on the FDE Ready-to-Ship Checklist verified before opening to initial 10–50 users.

