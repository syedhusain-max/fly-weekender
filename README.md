# Fly-Weekender

**Visa-Aware Weekend Trip Finder** built with **Laravel 13**, **Tailwind CSS v4**, **Alpine.js**, **Three.js**, **Google Gemini (`gemini-3.5-flash-lite`)**, **Duffel** (live fares) and **Travelpayouts** (partner links).

> **Architecture Principle (AI FDE Playbook):** AI translates messy natural-language travel requests into a strict JSON schema; deterministic Laravel code owns airport IATA validation, curated SQL visa eligibility rules, live flight lookup, short-TTL caching, signed affiliate URLs, rate limits, and click-to-outcome telemetry.

## Live App & 1-Click Deploy
- **Live app:** <https://fly-weekender.onrender.com> (free hosting: the first visit after a quiet spell can take ~30–40 seconds to wake up)
- **1-Click Deploy to Render:** <https://render.com/deploy?repo=https://github.com/syedhusain-max/fly-weekender>
  - After clicking **Deploy to Render**, set your secret env vars: `APP_KEY` (run `php artisan key:generate --show`), `APP_URL`, `GEMINI_API_KEY`, `DUFFEL_ACCESS_TOKEN`, `TRAVELPAYOUTS_API_TOKEN`, `TRAVELPAYOUTS_MARKER`, and `TRAVELPAYOUTS_DRIVE_SCRIPT_URL`.

---

## Key Features
- **Plain-English AI Search + Editable Filter Chips:** Parse queries like *"Dubai, Indian passport, 3 days off next weekend, budget 1500 AED"* and tweak any chip manually (`$0` AI cost).
- **Deterministic Visa Rules:** Curated `visa_rules` database (`visa_free`, `visa_on_arrival`, `evisa`, `visa_required`) with official source links & verification dates—AI never guesses visa policies.
- **Live Fares Only, Never Estimated:** Real-time Duffel fares for up to 6 top visa-eligible routes per search (cached 15 minutes). If no live fare is available, the destination is shown without a price.
- **Tracked Partner Links:** Signed `/go` redirects to Aviasales flights, Airalo eSIMs and Viator tours (via Travelpayouts), plus a Booking.com hotel search.
- **SEO Landing Pages & Sitemap:** Instant `$0`-AI destination pages at `/weekend-from/{origin}/{passport}` plus `/sitemap.xml`.
- **Production Guardrails & Observability:** Daily Gemini free-tier call cap (`50/day`), intent parse caching, IP throttling, security headers, `/telemetry` funnel dashboard (token-gated in prod), `/health` JSON probe, and daily SQLite backups (kept only on a persistent disk).

---

## Quickstart (Local)
```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```
Add `GEMINI_API_KEY`, `DUFFEL_ACCESS_TOKEN`, `TRAVELPAYOUTS_API_TOKEN`, and `TRAVELPAYOUTS_MARKER` in `.env` (see [docs/api-setup.md](docs/api-setup.md)). Without `DUFFEL_ACCESS_TOKEN`, searches still work but destinations are listed without fares.

---

## Artisan Operations & Verification Commands
| Command | Purpose |
| :--- | :--- |
| `php artisan travel:smoke-test --live` | End-to-end CLI check: parse intent, filter visa-eligible destinations, fetch flight offers, build tracked affiliate links |
| `php artisan fly:smoke-fares DXB TBS 2027-01-15 2027-01-17` | Live Duffel fare check for one route and dates (`--pax=2`, `--direct`) |
| `php artisan fly:smoke-gemini "Dubai, Indian passport, 3 days, 1500 AED"` | Live Gemini parse check (bypasses the parse cache) |
| `php artisan travel:eval` | Run the 50-case messy eval suite (typos, bounds, prompt injections) offline (`--live` for real Gemini scoring) |
| `php artisan travel:preflight` | Audit all 16 items on the FDE Ready-to-Ship Launch Gate Checklist |
| `php artisan travel:backup-db` | Create a timestamped SQLite backup & prune old files (scheduled daily) |
| `php artisan travel:export-failures` | Export production fallback/zero-result searches into eval candidates |

---

## Documentation
- [Step-by-Step Build Guide PDF](docs/fly-weekender-build-guide.pdf) ([Markdown Source](docs/build-journal.md))
- [Phase 0 Spec & Boundaries](docs/phase-0-spec.md)
- [API Setup Guide](docs/api-setup.md)
- [Production Deploy Guide](docs/deploy-guide.md)
- [Future B2B Agency Notes](docs/b2b-notes.md)
