# Fly-Weekender

**Visa-Aware Weekend Trip Finder** built with **Laravel 13**, **Tailwind CSS v4**, **Alpine.js**, **Three.js**, **Google Gemini (`gemini-3.5-flash-lite`)**, and **Travelpayouts**.

> **Architecture Principle (AI FDE Playbook):** AI translates messy natural-language travel requests into a strict JSON schema; deterministic Laravel code owns airport IATA validation, curated SQL visa eligibility rules, live flight lookup, short-TTL caching, signed affiliate URLs, rate limits, and click-to-outcome telemetry.

## Live Demo & 1-Click Deploy
- **Interactive GitHub Pages Demo:** <https://syedhusain-max.github.io/fly-weekender/> (Apple Cupertino UI + interactive Three.js 3D flight globe + all 39 airports & 86 visa rules + Travelpayouts links, running client-side with zero secrets)
- **1-Click Deploy Full Live Backend (Render):** <https://render.com/deploy?repo=https://github.com/syedhusain-max/fly-weekender>
  - After clicking **Deploy to Render**, set your secret env vars from `.env`: `APP_KEY` (run `php artisan key:generate --show`), `APP_URL`, `GEMINI_API_KEY`, `TRAVELPAYOUTS_API_TOKEN`, `TRAVELPAYOUTS_MARKER`, and `TRAVELPAYOUTS_DRIVE_SCRIPT_URL`.

---

## Key Features
- **Plain-English AI Search + Editable Filter Chips:** Parse queries like *"Dubai, Indian passport, 3 days off next weekend, budget 1500 AED"* and tweak any chip manually (`$0` AI cost).
- **Deterministic Visa Rules:** Curated `visa_rules` database (`visa_free`, `visa_on_arrival`, `evisa`, `visa_required`) with official source links & verification dates—AI never guesses visa policies.
- **Live Flight Fares & Tracked Partner Links:** Real-time Aviasales fares via Travelpayouts paired with signed `/go` affiliate redirects for Flights, Hotels, Airalo eSIMs, and Viator Tours.
- **SEO Landing Pages & Sitemap:** Instant `$0`-AI destination pages at `/weekend-from/{origin}/{passport}` plus `/sitemap.xml`.
- **Production Guardrails & Observability:** Daily Gemini free-tier call cap (`50/day`), intent parse caching, IP throttling, security headers, `/telemetry` funnel dashboard (token-gated in prod), `/health` JSON probe, and daily SQLite backups.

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
Add `GEMINI_API_KEY`, `TRAVELPAYOUTS_API_TOKEN`, and `TRAVELPAYOUTS_MARKER` in `.env` (see [docs/api-setup.md](docs/api-setup.md)).

---

## Artisan Operations & Verification Commands
| Command | Purpose |
| :--- | :--- |
| `php artisan travel:smoke-test --live` | Verify live Gemini parsing + live Travelpayouts flight offers end-to-end |
| `php artisan travel:eval` | Run the 40-case messy eval suite offline (`--live` for real Gemini scoring) |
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
