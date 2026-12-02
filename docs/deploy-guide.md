# Production Deployment Guide — Fly-Weekender

This project ships with a multi-stage [Dockerfile](../Dockerfile), [docker-compose.yml](../docker-compose.yml), GitHub Actions CI ([ci.yml](../.github/workflows/ci.yml)), and a Render Blueprint ([render.yaml](../render.yaml)).

---

## 1. Deploy to Render.com (Fastest Cloud Hosting)
1. Push this repository to a **private or public GitHub repo** (`.gitignore` already excludes `.env`, `database/*.sqlite`, and `storage/app/backups/`).
2. In Render, click **New + → Blueprint**, select your repo, and Render will read `render.yaml` automatically.
3. In Render **Environment**, set your secret values (never commit these to Git):
   - `APP_KEY` (copy from your local `.env`, or run `php artisan key:generate --show`)
   - `APP_URL` = `https://fly-weekender.com` (or your Render URL initially)
   - `GEMINI_API_KEY`
   - `TRAVELPAYOUTS_API_TOKEN`
   - `TRAVELPAYOUTS_MARKER` = `815872`
   - `TRAVELPAYOUTS_DRIVE_SCRIPT_URL` = `https://emrldtp.com/NjEwNTQ4.js?t=610548`
   - `TELEMETRY_ACCESS_TOKEN` = generate any long random string so `/telemetry` stays protected in production (`?token=...` or `X-Telemetry-Token` header)
4. Render builds the Docker image, runs `migrate --force && db:seed --force`, and monitors `/health`.

---

## 2. Custom Domain (`fly-weekender.com`) + Travelpayouts Drive Verification
1. Point your domain's DNS (`A` / `CNAME`) to Render and enable **Automatic HTTPS** in Render's Custom Domains settings.
2. Open your live site (`https://fly-weekender.com`) and verify `GET /health` returns `"status": "ok"`.
3. In Travelpayouts, click **Check Drive connection** — because `<head>` already loads `TRAVELPAYOUTS_DRIVE_SCRIPT_URL`, Drive verification succeeds immediately on your live domain.

---

## 3. Phase 5 Soft-Launch Routine (First 10–50 Users)
1. Share `https://fly-weekender.com` (and direct SEO pages like `/weekend-from/dxb/in`) with 10–50 real travelers.
2. Monitor `https://fly-weekender.com/telemetry?token=YOUR_TELEMETRY_ACCESS_TOKEN` for fallback rate, latency, and outbound partner clicks.
3. Run `php artisan travel:export-failures` periodically to turn real-world user edge cases into permanent regression evals (FDE Law 3).

