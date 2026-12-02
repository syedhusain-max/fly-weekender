# Fly-Weekender — Step-by-Step Build Guide

> This document is maintained live alongside code development and compiled into `docs/fly-weekender-build-guide.pdf` after each milestone.

---

## Step 1: Local Runtime & Package Manager Setup (PHP 8.5 + Composer)

### Goal
Prepare the macOS development environment with PHP 8.3+ and Composer so we can scaffold and run Laravel 13 locally.

### Commands Run
```bash
# Install PHP and Composer via Homebrew
brew install php composer

# Verify versions
php -v
composer --version
```

### Why / Design Decisions
- **Homebrew PHP (`8.5.12`) & Composer (`2.11.2`)** provide built-in `sqlite3`, `openssl`, `mbstring`, and `curl` extensions needed by Laravel 13 with zero extra server setup.
- **SQLite** is used locally for Phases 0–3 so there is no MySQL/Redis dependency blocking rapid iteration.

### Verification Result
- `php -v` -> `PHP 8.5.12 (cli)`
- `composer --version` -> `Composer version 2.11.2`

---

## Step 2: Scaffold the Laravel 13 Project & Frontend Stack

### Goal
Create a fresh Laravel 13 application skeleton in `/Users/mudassir/.gemini/antigravity/scratch/visa-weekend-finder` with Blade, Tailwind CSS v4, Vite, and Alpine.js ready for Phase 2 UI.

### Commands Run
```bash
composer create-project --no-interaction laravel/laravel /Users/mudassir/.gemini/antigravity/scratch/visa-weekend-finder
cd /Users/mudassir/.gemini/antigravity/scratch/visa-weekend-finder
npm install && npm install alpinejs
php artisan --version
php artisan migrate:status
```

### Key Files Created / Verified
- `composer.json` — specifies `"php": "^8.3"` and `"laravel/framework": "^13.17"` (installed `v13.45.0`).
- `package.json` — Vite 8 + `@tailwindcss/vite` v4 + `alpinejs`.
- `database/database.sqlite` — initialized with default Laravel `users`, `cache`, and `jobs` tables.

### Why / Design Decisions
- **Blade + Tailwind + Alpine.js** was chosen for V1 because server-rendered HTML gives fast Google SEO indexing for B2C travel landing pages while Alpine.js handles interactive editable filter chips without SPA build complexity.

### Verification Result
- `php artisan --version` -> `Laravel Framework 13.45.0`
- `php artisan migrate:status` -> all 3 base migrations (`[1] Ran`).

---

## Step 3: Lock Phase 0 Scope, Boundaries & Build Guide Generator

### Goal
Follow Law 1 & Law 2 of the AI FDE Playbook: lock the V1 vertical slice, define strict AI vs. deterministic code ownership, document worst-case guardrails, and set up the live PDF build guide generator.

### Key Files Created
- `docs/phase-0-spec.md` — 1-page V1 spec, AI vs. deterministic boundary table, failure-mode guardrails, and KPI exit gates.
- `docs/b2b-notes.md` — parked future B2B Travel Agency SaaS + ancillary rev-share notes for post-V1.
- `docs/api-setup.md` — instructions for acquiring free Google Gemini + Travelpayouts credentials and running `travel:smoke-test --live`.
- `scripts/generate_build_guide_pdf.py` — ReportLab Markdown-to-PDF compiler outputting `docs/visa-weekend-finder-build-guide.pdf`.
- `docs/build-journal.md` — this live engineering log.

### Architecture Boundary Locked
| Layer | Owned By | Rule |
| :--- | :--- | :--- |
| Natural-language query parsing | AI (`GeminiIntentParser`) | Strict JSON schema, 5s timeout, proposes filters only |
| Fallback parsing & validation | Deterministic PHP | Validates IATA codes, ISO-2 passports, future dates, budget |
| Visa eligibility rules | Deterministic DB (`visa_rules`) | AI never guesses visa rules; DB stores `source_url` + `verified_at` |
| Flight lookup & caching | Deterministic PHP | Short-TTL cache (900s), 6s timeout, strict `FlightOfferDTO` |
| Affiliate tracking & logs | Deterministic PHP | Server-side `marker` + `sub_id` attribution and DB logging |

### Verification Result
- `python3 scripts/generate_build_guide_pdf.py` compiled the initial PDF cleanly.

---

## Step 4: Environment Configuration (`config/travel.php` & `.env`)

### Goal
Centralize all AI, flight provider, timeout, caching, and affiliate marker settings inside typed Laravel config with safe `auto` mode and zero hardcoded secrets.

### Key Files Created / Modified
- `config/travel.php` — defines `flight_provider`, `ai_parser`, `gemini` (`model`, `timeout: 5s`, `max_output_tokens: 512`), `travelpayouts` (`marker`, `timeout: 6s`, `base_url`), `cache_ttl_seconds` (`900`), and `default_currency` (`AED`).
- `.env.example` & `.env` — appended empty credential placeholders (`GEMINI_API_KEY`, `TRAVELPAYOUTS_API_TOKEN`, `TRAVELPAYOUTS_MARKER`) so the app runs offline with fixtures until live keys are added.

### Why / Design Decisions
- **`auto` driver selection:** When `GEMINI_API_KEY` or `TRAVELPAYOUTS_API_TOKEN` is empty, Laravel automatically uses `RuleBasedFallbackParser` and `FixtureFlightProvider` for zero-friction local dev and automated tests. Adding real keys switches to live APIs without code changes.
- **Hard timeouts (`5s` AI, `6s` Travelpayouts):** Prevent slow upstream APIs from hanging web requests.

### Verification Result
- Config keys load via `config('travel.*')` and `.env` remains excluded by `.gitignore`.

---

## Step 5: Database Schema, Eloquent Models & Deterministic Reference Seeders

### Goal
Create the deterministic data layer for airports, curated visa eligibility rules, AI/API search telemetry, and outbound affiliate click tracking.

### Commands Run
```bash
php artisan migrate
php artisan db:seed
```

### Key Files Created
- **Migrations (`database/migrations/`):**
  - `2026_12_02_000001_create_airports_table.php` — IATA, city, country code/name, airport name, `is_popular_origin`.
  - `2026_12_02_000002_create_visa_rules_table.php` — `(passport_country, destination_country)` unique pair, `destination_iata`, `status` (`visa_free`, `visa_on_arrival`, `evisa`, `visa_required`), `max_stay_days`, `notes`, `source_url`, `verified_at`.
  - `2026_12_02_000003_create_search_logs_table.php` — raw query, `parser_used`, `ai_parsed_json`, `validated_json`, `latency_ms`, token counts, `provider_used`, `results_count`, `had_fallback`, `error_code`.
  - `2026_12_02_000004_create_outbound_clicks_table.php` — `click_id` UUID, `search_log_id`, `partner`, `vertical`, `origin_iata`, `destination_iata`, `target_url`, `marker`, `sub_id`, `ip_hash`, `user_agent`, `clicked_at`.
- **Models (`app/Models/`):** `Airport.php`, `VisaRule.php`, `SearchLog.php`, `OutboundClick.php`.
- **Seeders (`database/seeders/`):** `TravelReferenceSeeder.php` (called from `DatabaseSeeder.php`) using `updateOrCreate` for idempotency across 29 airports and 55 curated visa rules (`IN`, `PK`, `PH`, `AE`, `GB`, `US`).

### Why / Design Decisions
- **Visa truth lives in SQL, not in LLM prompts:** Storing `source_url` and `verified_at` per passport-destination pair keeps eligibility deterministic, auditable, and cheap to query.

### Verification Result
- All 4 travel migrations ran cleanly and `TravelReferenceSeeder` populated `29` airports and `55` visa rules.

---

## Step 6: Phase 1 Strict DTOs, Contracts & Service Adapters

### Goal
Prove the end-to-end backend data pipeline (without UI) using strict typed DTOs, swap-friendly interfaces, deterministic bounds checks, caching, affiliate link attribution, and search telemetry.

### Key Files Created
- **DTOs (`app/Data/`):**
  - `SearchIntentDTO.php` — normalized origin IATA, passport ISO-2, dates, trip days, budget/currency, visa preference, direct-only, passengers, parser metadata, token counts.
  - `FlightOfferDTO.php` — normalized offer fields (`isLive`, `fetchedAt`, `provider`, `transfers`, `durationMinutes`).
  - `TripRecommendationDTO.php` — combines `FlightOfferDTO`, `visa_rule`, `fitsBudget`, and `affiliateLinks`.
- **Contracts (`app/Contracts/`):**
  - `IntentParserInterface.php`, `FlightProviderInterface.php`, `AffiliateLinkBuilderInterface.php`.
- **Services (`app/Services/`):**
  - `AI/RuleBasedFallbackParser.php` — deterministic regex/alias parser + shared `normalizeCandidate()` validator (verifies IATA codes against `airports`, clamps trip days `1..30` and passengers `1..9`, prevents past dates).
  - `AI/GeminiIntentParser.php` — Gemini `generateContent` client using strict `responseSchema`, `5s` timeout, `512` max tokens, and automatic fallback to `RuleBasedFallbackParser` (`hadFallback = true`) on error/timeout.
  - `Flights/TravelpayoutsFlightProvider.php` — calls `/aviasales/v3/prices_for_dates` with `X-Access-Token`, `6s` timeout, filters to visa-eligible IATAs, and maps to `FlightOfferDTO[]`.
  - `Flights/FixtureFlightProvider.php` — deterministic dev flight catalog supporting AED/USD/INR/GBP/EUR.
  - `Visa/VisaEligibilityService.php` — queries `visa_rules` strictly excluding `visa_required` and domestic destinations.
  - `Affiliate/TravelpayoutsLinkBuilder.php` — generates tracked URLs (`flight`, `hotel`, `esim`, `activity`) embedding `marker` and `sub_id`.
  - `TripSearchOrchestrator.php` — executes parse -> visa filter -> `Cache::remember` -> flight offers -> affiliate links -> `SearchLog` persistence.
- **Bindings (`app/Providers/AppServiceProvider.php`):** Auto-selects `GeminiIntentParser` / `TravelpayoutsFlightProvider` when keys are configured, or safe fallback/fixture adapters when empty.

### Verification Result
- All contracts, DTOs, adapters, and container bindings are wired cleanly for CLI and automated testing.

---

## Step 7: Phase 1 CLI Smoke Test & Automated Feature Tests

### Goal
Prove the entire Phase 1 backend pipeline from the terminal (`php artisan travel:smoke-test`) and enforce strict AI/code boundary contracts in PHPUnit tests before building any UI.

### Key Files Created
- `app/Console/Commands/TravelSmokeTestCommand.php` — `travel:smoke-test` command supporting `--query=` and `--live` (enforces non-empty live keys and fails loudly if Gemini falls back).
- `tests/Feature/TravelFoundationTest.php` — 7 feature tests verifying:
  - Idempotent `TravelReferenceSeeder` (`airports` + `visa_rules`)
  - Deterministic `VisaEligibilityService` exclusions (`visa_required` & origin country)
  - `RuleBasedFallbackParser` extraction for GCC/South Asia queries
  - `GeminiIntentParser` strict JSON schema parsing + graceful 500 fallback (`Http::fake()`)
  - `TravelpayoutsFlightProvider` strict DTO mapping + non-eligible filtering + safe error handling
  - `TravelpayoutsLinkBuilder` `marker` + `sub_id` attribution across `flight`, `hotel`, `esim`, `activity`
  - `TripSearchOrchestrator` caching + `search_logs` telemetry
  - `travel:smoke-test` exit code `0` (and `--live` exit code `1` without keys)

---

## Step 8: Verification Results & Next Steps

### Goal
Verify the complete Phase 0 + Phase 1 foundation end-to-end with automated tests, CLI smoke execution, secret hygiene checks, and PDF validation before adding live API keys and Phase 2 UI.

### Commands Verified
```bash
php artisan test
php artisan travel:smoke-test
```

### Verification Results
- **PHPUnit Suite (`php artisan test`):** `12 passed` (`65 assertions`, `260 ms`), covering base Laravel tests and all 10 `TravelFoundationTest` cases (seeder idempotency, visa exclusions, fallback parser, Gemini JSON + 500 fallback, Travelpayouts DTO mapping + 503 error safety, affiliate link `marker`/`sub_id` embedding, cache + `search_logs` telemetry, and `travel:smoke-test`).
- **CLI Smoke Test (`php artisan travel:smoke-test`):** Exited `0` in `10 ms`, returning `11` visa-eligible destinations from `DXB` for an `IN` passport (e.g., `MCT 420 AED`, `TBS 980 AED`, `ALA 1190 AED`, `MLE 1390 AED`, `BKK 1440 AED`, plus `KUL 1680 AED` marked `OVER` budget) with tracked Flight, Hotel, eSIM, and Activity affiliate links.
- **Secret Hygiene:** `.env` is ignored on line 3 of `.gitignore`, and zero API keys are hardcoded in source files.

### Next Milestone: Live Phase 1 Gate & Phase 2 Thin UI
1. Add free `GEMINI_API_KEY`, `TRAVELPAYOUTS_API_TOKEN`, and `TRAVELPAYOUTS_MARKER` to `.env` (see `docs/api-setup.md`).
2. Run `php artisan config:clear && php artisan travel:smoke-test --live` to pass the live external API gate.
3. Proceed to **Phase 2**: Blade + Tailwind + Alpine.js search UI with editable filter chips, visa source disclaimers, `/go/{clickId}` outbound click tracking, and manual search fallback.

---

## Step 9: Phase 2 — Web UI, Editable Filter Chips, Signed Click Tracking & Telemetry Dashboard

### Goal
Build the minimal, fast, SEO-friendly Blade + Tailwind CSS v4 + Alpine.js web interface on top of our verified Phase 1 backend—featuring editable filter chips, manual `$0` AI-cost filter edits, tamper-proof signed `/go` affiliate redirects, and a live Telemetry dashboard.

### Commands Run
```bash
npm run build
php artisan test
```

### Key Files Created / Modified
- **`app/Services/TripSearchOrchestrator.php`:** Added `searchWithFilters(array $filters, string $rawQuery = '')` sharing `executeForIntent()` so manual filter edits bypass AI (`$0` AI cost) while enforcing identical deterministic validation.
- **`resources/js/app.js` & `resources/css/app.css`:** Bootstrapped Alpine.js (`window.Alpine`) and Tailwind CSS v4 (`[x-cloak]` support).
- **Controllers (`app/Http/Controllers/`):**
  - `TripSearchController.php` — handles natural-language (`?q=`) and manual (`?mode=manual`) searches, generates 6-hour temporary signed `/go` URLs per vertical, and skips logging on plain homepage visits.
  - `OutboundRedirectController.php` — enforces Laravel `signed` middleware, checks a strict HTTPS partner host allowlist (`aviasales.com`, `search.hotellook.com`, `www.airalo.com`, `www.viator.com`), logs `OutboundClick` (`click_id` UUID, `marker`, `sub_id`, hashed IP), and redirects.
  - `TelemetryController.php` — aggregates search counts, parser breakdown, avg latency, fallback count, and vertical clicks.
- **`routes/web.php`:** Wired `/` (`home`), `/go` (`outbound.redirect` with `signed` middleware), `/telemetry`, and `/disclosure`.
- **Views (`resources/views/`):** `layouts/app.blade.php`, `travel/index.blade.php`, `travel/telemetry.blade.php`, and `travel/disclosure.blade.php`.
- **`tests/Feature/Phase2WebFlowTest.php`:** 6 end-to-end web tests covering homepage zero-log load, NL search + visa exclusions, manual `$0`-AI mode, signed `/go` redirect logging, `403` rejection on tampered/unsigned `/go` links, and `/telemetry` + `/disclosure`.

### Verification Result
- `npm run build` compiled CSS (`50.02 kB`) and JS (`54.35 kB`) cleanly.
- `php artisan test`: **18 passed** (`93 assertions`, `380 ms`).

---

## Step 10: Live Gemini Free-Tier Connection (`gemini-3.5-flash-lite`) & Cache Hardening

### Goal
Connect the free-tier Google Gemini API key safely in `.env`, verify live structured JSON parsing end-to-end, and harden database caching against PHP incomplete-object unserialization issues.

### Key Fixes & Updates
- **`app/Data/FlightOfferDTO.php` & `app/Services/TripSearchOrchestrator.php`:** Added `FlightOfferDTO::fromArray()` and switched `Cache::remember()` to store plain associative arrays (`travel:offers:v2:...`) rather than serialized PHP objects, fixing an `__PHP_Incomplete_Class` error under Laravel 13's `database` cache driver.
- **`app/Services/AI/GeminiIntentParser.php` & `app/Services/Flights/TravelpayoutsFlightProvider.php`:** Added `caBundleOption()` to honor `CURL_CA_BUNDLE` / `SSL_CERT_FILE` when present while preserving full TLS verification.
- **`config/travel.php`, `.env.example`, `.env`, `docs/api-setup.md`:** Updated default `GEMINI_MODEL` to `gemini-3.5-flash-lite` (active high-quota Flash Lite model after `gemini-2.5-flash` returned HTTP 404 for new keys).

### Verification Result
- `php artisan test`: **18 passed** (`94 assertions`, `436 ms`).
- `php artisan travel:smoke-test`: Exited `0` with `Parser Used: gemini`, `had_fallback = 0`, `183` prompt tokens, `106` output tokens, `1205 ms` (MISS) and `1095 ms` (Cache `HIT`), zero errors.

---

## Step 11: Phase 3 — 40-Case Eval Suite, Live Gemini Scoring & Guardrails

### Goal
Prove AI reliability and protect the user's free-tier quota before shipping: build a 40-case messy eval suite (typos, slang, prompt injections, extreme bounds), enforce a hard daily Gemini call cap + parse caching + IP rate limits, and verify live `gemini-3.5-flash-lite` accuracy.

### Commands Run
```bash
php artisan test
php artisan travel:eval
php artisan travel:eval --live --limit=15 --delay-ms=400
npm run build
```

### Key Files Created / Modified
- **`config/travel.php`, `.env.example`, `.env`:** Added `GEMINI_DAILY_CALL_CAP=50`, `GEMINI_CACHE_PARSES=true`, `TRAVEL_RATE_LIMIT_PER_MINUTE=30`, and `max_query_length=500`.
- **`app/Services/AI/RuleBasedFallbackParser.php`:** Added typo/slang origin aliases (`dubaai`, `dubia`, `abudhabi`, `bombay`, `newdelhi`, `ldn`, `sg`), passport slang (`paki`, `pinoy`, `brit`), shorthand budgets (`1.5k`), traveler phrases (`couple`, `solo`, `family of N`), and negative-budget rejection.
- **`app/Services/AI/GeminiIntentParser.php`:** Added daily call cap (`dailyCallCount()`), intent parse caching (`$0` cost on repeats), input truncation, and injection-resistant system prompt rules.
- **`app/Providers/AppServiceProvider.php` & `routes/web.php`:** Registered `throttle:travel-search` (`30/min`) and `throttle:outbound-click` (`60/min`) rate limiters.
- **`app/Http/Controllers/TelemetryController.php` & `resources/views/travel/telemetry.blade.php`:** Added live `Free-Tier Safety Cap: X / Y calls today` indicator.
- **`database/evals/search_intent_evals.json`, `app/Services/Eval/SearchIntentEvaluator.php`, `app/Console/Commands/TravelEvalCommand.php`:** Built the 40-case eval suite and `php artisan travel:eval` command (`--live`, `--limit`, `--delay-ms`, `--min-pass`).
- **`tests/Feature/Phase3EvalsAndGuardrailsTest.php`:** Added 6 guardrail/eval tests (40-case eval pass, daily call cap enforcement, parse caching, adversarial prompt-injection clamping, IP rate limiting, CLI eval exit code).

### Verification Results
- `php artisan test`: **24 passed** (`118 assertions`, `580 ms`).
- **Offline Eval (`php artisan travel:eval`):** **40 / 40 passed (`100%`)**, `1 ms` avg latency.
- **Live Gemini Eval (`php artisan travel:eval --live --limit=15 --delay-ms=400`):** **15 / 15 passed (`100%`)**, `865 ms` avg latency, `5,547` prompt tokens / `1,553` output tokens, `0` fallbacks, `$0` cost on free tier.

---

## Step 12: Rebrand to Fly-Weekender

### Goal
Adopt the brand name **Fly-Weekender** across the application configuration, UI views, disclosure copy, and live Build Guide PDF while keeping the workspace path intact for active sessions.

### Key Files Updated
- **`.env` & `.env.example`:** Set `APP_NAME="Fly-Weekender"`.
- **Views (`resources/views/`):** Updated monogram (`FW`), header logo, page titles, and disclosure copy across `layouts/app.blade.php`, `travel/index.blade.php`, `travel/telemetry.blade.php`, and `travel/disclosure.blade.php`.
- **Docs & PDF (`docs/phase-0-spec.md`, `scripts/generate_build_guide_pdf.py`):** Updated title metadata, running headers, and output filename to `docs/fly-weekender-build-guide.pdf`.

### Verification Result
- `php artisan config:clear && php artisan view:clear && php artisan test`: **24 passed** (`118 assertions`).
- `docs/fly-weekender-build-guide.pdf` compiled and verified cleanly.

---

## Step 13: Phase 4 — Production Hardening, Backups, Docker/CI & 16-Item FDE Launch Gate

### Goal
Complete production hardening across retries, error tracking, security headers, production HTTPS + telemetry access control, UI loading/freshness states, automated SQLite backups, Docker/CI deployment files, and the 16-item FDE Ready-to-Ship Gate audit.

### Key Files Created / Modified
- **Retries, Error Codes & Freshness (`app/Services/`):**
  - `AI/GeminiIntentParser.php` & `Flights/TravelpayoutsFlightProvider.php` — added transient `ConnectionException` retries and structured `Log::warning` events.
  - `TripSearchOrchestrator.php` — records `error_code` (`gemini_daily_cap`, `gemini_http_error`, `gemini_timeout_or_error`, `no_offers_found`) and returns `fetched_at` timestamps.
- **Security & Health (`app/Http/`, `bootstrap/app.php`, `AppServiceProvider.php`, `routes/web.php`):**
  - `SecurityHeadersMiddleware.php` — sets `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, and `Permissions-Policy`.
  - `TelemetryAccessMiddleware.php` — protects `/telemetry` in production via `TELEMETRY_ACCESS_TOKEN`.
  - `HealthController.php` — `GET /health` JSON probe verifying DB, seeded counts, and daily Gemini cap.
  - `AppServiceProvider.php` — enforces `URL::forceScheme('https')` in `production`.
- **UI & Funnel Hardening (`resources/views/travel/` & `TelemetryController.php`):**
  - `index.blade.php` — Alpine.js `submitting` state preventing double-submissions + cache freshness timestamp.
  - `telemetry.blade.php` — added Conversion Funnel bar, CTR, fallback rate, `error_code` column, and threshold alerts.
  - `disclosure.blade.php` — full Privacy Policy, Terms of Use, Visa Disclaimer, and Affiliate Disclosure.
- **Backups, Preflight, Docker & CI:**
  - `BackupDatabaseCommand.php` (`travel:backup-db`, scheduled daily in `routes/console.php`) & `TravelPreflightCommand.php` (`travel:preflight`).
  - `Dockerfile`, `docker-compose.yml`, `.dockerignore`, and `.github/workflows/ci.yml`.
- **Tests (`tests/Feature/Phase4HardeningTest.php`):** 6 tests covering security headers, `/health`, prod `/telemetry` token gate, dual-API failure drill, backup pruning, and 16-item preflight.

### Verification Results
- `php artisan test`: **30 passed** (`157 assertions`, `779 ms`).
- `php artisan travel:backup-db`: Created `262,144`-byte SQLite backup in `storage/app/backups/`.
- `php artisan travel:preflight`: **15 / 16 READY, 1 / 16 PENDING (`TRAVELPAYOUTS_API_TOKEN`), 0 / 16 FAIL**.

---

## Step 14: Live Launch Gate Passed (16/16 READY — Live Gemini + Live Travelpayouts)

### Goal
Connect live Travelpayouts credentials (`TRAVELPAYOUTS_API_TOKEN`, `TRAVELPAYOUTS_MARKER=815872`, and Drive verification snippet), verify **16 / 16 READY** on the FDE preflight gate, and prove the complete live AI + live flight data pipeline end-to-end.

### Commands Verified
```bash
php artisan config:clear && php artisan cache:clear
php artisan travel:preflight
php artisan travel:smoke-test --live
```

### Live Verification Results
- **`php artisan travel:preflight`:** **16 / 16 READY, 0 / 16 PENDING, 0 / 16 FAIL** (`Gemini: SET`, `Travelpayouts: SET`).
- **`php artisan travel:smoke-test --live`:** Exited `0` in `1955 ms` with:
  - `Parser Used: gemini` (`gemini-3.5-flash-lite`)
  - `Provider Used: travelpayouts` (`7` live offers across `11` visa-eligible destinations from `DXB` for `IN` passport, e.g., Muscat `939 AED`, Colombo `1645 AED`, Yerevan `1711 AED`, Almaty `1769 AED`, Bangkok `2310 AED`, Male `2390 AED`, Bali `2768 AED`)
  - All outbound affiliate links attributed with real Marker `815872`.

---

## Step 15: Phase 5 — Launch Polish, SEO Pages, Continuous Eval Loop & Deploy Kit

### Goal
Polish Fly-Weekender V1 for real travelers and search engines: add human-readable airline names, instant `$0`-AI SEO destination landing pages, XML sitemap, automated production failure-to-eval export (`travel:export-failures`), Render/Docker deploy blueprint, and complete Git hygiene.

### Key Files Created / Modified
- **`app/Services/Flights/TravelpayoutsFlightProvider.php`:** Added `AIRLINE_NAMES` IATA decoder formatting carriers cleanly (e.g., `WY` -> `Oman Air (WY)`, `FZ` -> `flydubai (FZ)`, `UL` -> `SriLankan Airlines (UL)`).
- **`app/Http/Controllers/TripSearchController.php`, `SitemapController.php`, `routes/web.php`, `resources/views/layouts/app.blade.php`, `resources/views/travel/index.blade.php`:**
  - Added SEO `<meta name="description">`, canonical URLs, and Open Graph tags.
  - Added `/weekend-from/{origin}/{passport}` landing route (reusing `buildSignedLinks()` and `$0`-AI `searchWithFilters()`) plus `/sitemap.xml` and a homepage Popular Weekend Routes strip.
- **`app/Console/Commands/ExportFailureEvalsCommand.php` (`travel:export-failures`):** Exports production fallback/error/zero-result searches into regression eval candidates (FDE Law 3).
- **`README.md`, `docs/deploy-guide.md`, `render.yaml`, `.gitignore`:** Added Render Blueprint + full deployment guide and initialized local Git with verified secret/DB ignores.
- **`tests/Feature/Phase5LaunchReadinessTest.php`:** Added 5 launch tests covering airline formatting, SEO landing routes + 404s, XML sitemap, and `travel:export-failures`.

### Final Verification Results
- `npm run build`: Compiled Tailwind + Alpine assets cleanly (`113 ms`).
- `php artisan test`: **35 / 35 passed** (`179` assertions, `735 ms`).
- `php artisan travel:eval`: **40 / 40 passed (`100%`)**.
- `php artisan travel:preflight`: **16 / 16 READY, 0 / 16 PENDING, 0 / 16 FAIL**.
- `php artisan travel:smoke-test --live`: Exited `0` in `1651 ms` with live Gemini + live Travelpayouts (`Oman Air (WY)`, `flydubai (FZ)`, `SriLankan Airlines (UL)`, etc.).

---

## Step 16: Real-User Feedback Loop (FDE Law 3 — Specific-Destination Visa Check & Sparse-Date Fallback)

### Trigger (Real User Test)
A real user test (*"I am in Dubai with an Indian passport, 10 days off, budget 5500 AED can i go to australia?"*) surfaced two gaps:
1. Specific-destination questions (`"can i go to australia?"`) were ignored because `target_country` wasn't extracted and Australia wasn't seeded.
2. Exact 10-day Travelpayouts date queries returned only 1 sparse offer (`Male (MLE)`).

### Fixes Implemented
- **`database/seeders/TravelReferenceSeeder.php`:** Expanded reference data to **39 airports** and **86 visa rules** (including Australia `SYD`/`MEL`, Japan `NRT`, USA `JFK`, Switzerland `ZRH`, Italy `FCO`, Spain `BCN`, Azerbaijan `GYD`, Uzbekistan `TAS`, Vietnam `SGN`).
- **`app/Data/SearchIntentDTO.php`, `RuleBasedFallbackParser.php`, `GeminiIntentParser.php`:** Added optional `target_country` extraction (`AU`, `TH`, `ID`, etc.) without confusing origin or passport countries.
- **`app/Services/Visa/VisaEligibilityService.php` & `TripSearchOrchestrator.php`:** Added `checkTargetCountry()` + target-country flight lookup and surfaced a prominent **Direct Answer Banner** in `resources/views/travel/index.blade.php` (showing **Advance Visa Required for Australia (AU)** + Visitor Visa Subclass 600 official link + indicative Australia flight price, followed by visa-free/VOA/eVisa alternatives).
- **`app/Services/Flights/TravelpayoutsFlightProvider.php`:** Added month-level sparse-date fallback when exact dates return `< 4` eligible destinations.
- **`database/evals/search_intent_evals.json` & `Phase5LaunchReadinessTest.php`:** Saved the exact query as permanent regression eval **`PROD-001`** (FDE Law 3).

### Verification Results
- `php artisan test`: **38 / 38 passed** (`193` assertions).
- `php artisan travel:eval`: **41 / 41 passed (`100%`)**.
- `php artisan travel:preflight`: **16 / 16 READY, 0 / 16 PENDING, 0 / 16 FAIL**.
- `php artisan travel:smoke-test --live` on her exact query: `Parser Used: gemini` (`target_country: "AU"`), `Provider Used: travelpayouts`, **4 live visa-eligible alternatives** (`Muscat 451 AED`, `Tbilisi 685 AED`, `Tashkent 1126 AED`, `Male 2410 AED`) alongside the Australia visa notice.
