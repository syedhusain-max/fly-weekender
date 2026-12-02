# API Setup Guide (Free Tiers)

This project runs locally out of the box using deterministic **Fixture / Fallback** adapters so you can test and develop without keys.  
When you are ready to pass the **Live Phase 1 Gate**, add your free **Gemini** and **Travelpayouts** credentials to `.env`.

> **Security Rule:** Never paste API keys into source code or commit `.env` to Git. `.gitignore` already excludes `.env`.

---

## 1. Google Gemini API Key (AI Intent Parser)
1. Visit <https://aistudio.google.com/apikey> and sign in with your Google account.
2. Click **Create API key**.
3. Copy the key into `.env`:
   ```env
   GEMINI_API_KEY=your_gemini_api_key_here
   GEMINI_MODEL=gemini-3.5-flash-lite
   ```

## 2. Travelpayouts API Token & Marker (Flight Data + Affiliate Links)
1. Sign up free at <https://www.travelpayouts.com>.
2. In your dashboard, connect the **Aviasales** flights program (and optionally Trip.com / Airalo / Viator programs for hotel, eSIM, and activity commissions).
3. Go to **Profile → API Tokens** and copy:
   - Your **API Token**
   - Your **Marker** (your affiliate partner ID)
4. Add both to `.env`:
   ```env
   TRAVELPAYOUTS_API_TOKEN=your_travelpayouts_token_here
   TRAVELPAYOUTS_MARKER=your_marker_id_here
   ```

## 3. Run the Live Phase 1 Smoke Test
Once both keys are saved in `.env`, run:
```bash
php artisan config:clear
php artisan travel:smoke-test --live
```
- `--live` enforces that both `GEMINI_API_KEY` and `TRAVELPAYOUTS_API_TOKEN` are present and actually calls the live endpoints (failing loudly if either is missing or unreachable).
- You can also override the test query:
  ```bash
  php artisan travel:smoke-test --live --query="Non-stop from Abu Dhabi to Baku for 4 days under 1800 AED, Pakistani passport"
  ```

