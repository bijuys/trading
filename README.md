# Tradingwise

A Nifty options trading dashboard built with **Laravel 13**, Blade, Alpine.js, Tailwind CSS and TradingView Lightweight Charts.

## What's inside

**Members (after admin approval)**
- Signup with full name, email (unique), password, phone, address, city, postal code, state, country
- Dashboard: Nifty 50, Bank Nifty, Nifty futures (+ premium), India VIX, crude, USD/INR — with % change
- Top-10 heavyweights with weight and estimated Nifty-points impact
- PCR, change-in-OI PCR, max pain, OI support/resistance, strike-wise OI and OI-change ladder
- RSI, VWAP, EMA 9/20/50, SMA 200, floor pivots & CPR, trend
- Live candlestick chart (1m/3m/5m/15m/1h) with auto support/resistance, trendlines, OI levels, max pain, pivots and an RSI pane
- Nifty futures order book, buy/sell pressure, big orders (depth walls + large prints), volume-delta estimate
- FII/DII cash activity, global cues (US futures, Asia, DXY, US 10Y, gold, brent)
- Market & geopolitical news (RSS, with a simple sentiment dot), X timelines of chosen accounts
- 5-minute commentary written after every 5-minute candle close (rule-based, or AI if enabled)
- Floating AI assistant (OpenAI, Anthropic, Gemini or any OpenAI-compatible API) that sees the live market context
- Trading tools: position sizing, risk:reward & expectancy, pivot/CPR calculator, VIX expected move
- Profile: edit all details, change password (signs out other devices), upload/remove profile picture
- Light/dark mode

**Admin panel** (`/admin`)
- Approve / reject / suspend users (single or bulk), edit any user, reset password, make admin, delete
- Settings: Fyers credentials + daily OAuth connect, AI provider/key/model, refresh rate, symbols, big-order threshold, lot size, disclaimer, open/close signups
- Content: announcements, news feeds, X handles, heavyweight list & weights
- Commentary: view, edit, delete, generate on demand
- Activity log (logins, failed logins, profile and admin changes)

## Upgrading an existing install from Laravel 11
Laravel 11 is end-of-life and every 11.x release now has security advisories, so Composer refuses to install it. The project is on Laravel 13:
```powershell
Remove-Item composer.lock -ErrorAction SilentlyContinue
Remove-Item vendor -Recurse -Force -ErrorAction SilentlyContinue
composer install
php artisan migrate
php artisan optimize:clear
```
(Linux: `rm -rf composer.lock vendor && composer install && php artisan migrate && php artisan optimize:clear`.) Everyone has to log in again once, because sessions now use JSON serialization.

## Requirements
- PHP 8.3+ (Laravel 13 requirement) with extensions: pdo_sqlite (or pdo_mysql), mbstring, openssl, curl, fileinfo, gd, xml, intl, simplexml
- Composer 2
- Node.js is **not** needed — compiled CSS/JS is already in `public/build` (run `npm install && npm run build` only if you change the front-end)

## Install (Windows, e.g. E:\Projects\tradingwise)
PowerShell:
```powershell
cd E:\Projects\tradingwise
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item database\database.sqlite -ItemType File
php artisan migrate --seed
php artisan storage:link
php artisan serve
```
(In the old Command Prompt use `copy .env.example .env` and `type nul > database\database.sqlite` instead.)
Open http://127.0.0.1:8000 and log in with the admin from `.env` (`ADMIN_EMAIL` / `ADMIN_PASSWORD`, default `admin@tradingwise.local` / `ChangeMe@123`). **Change that password straight away** from *My profile*.

MySQL instead of SQLite: set `DB_CONNECTION=mysql` and the `DB_*` values in `.env`, create the database, then `php artisan migrate --seed`.

## The 5-minute commentary (scheduler)
Commentary is written at 09:20, 09:25 … 15:30 IST on weekdays, right after each 5-minute candle closes.
- While developing: keep `php artisan schedule:work` running in a second terminal.
- On a Windows server: Task Scheduler → run `php E:\Projects\tradingwise\artisan schedule:run` every minute.
- On Linux: `* * * * * cd /path/to/tradingwise && php artisan schedule:run >> /dev/null 2>&1`

Manual run: `php artisan tradingwise:commentary --force`

## Connecting Fyers (live data)
1. Create an app on https://myapi.fyers.in/dashboard.
2. Set its redirect URL to `{APP_URL}/admin/fyers/callback` (e.g. `http://127.0.0.1:8000/admin/fyers/callback`).
3. Put the App ID and Secret in `.env` (`FYERS_APP_ID`, `FYERS_SECRET_KEY`) or in **Admin → Settings → Fyers**.
4. Click **Connect Fyers** each trading morning — Fyers access tokens last one day.

Without Fyers the site still works on free, possibly delayed sources (Yahoo Finance for prices and candles, NSE's website for option chain and FII/DII). Futures quotes, order book, big orders and futures-volume VWAP need Fyers.

## Trade journal & performance
Members get **Trade journal** (`/journal`) and **Performance** (`/journal/reports`) in the sidebar.
- Quick entry: press **N**, type the instrument (e.g. `nifty 24000 ce`), pick it, enter lots/price, **Ctrl+Enter** to save. Open trades can be closed later with one tap.
- Instrument autocomplete uses Fyers' free public symbol master (not your API quota). Searched instruments are cached in the `instruments` table; expired futures/options are deleted daily at 06:05 IST (`php artisan tradingwise:instruments-prune`, needs the scheduler running).
- Strategies: admins manage the standard list in **Admin → Content → Journal strategies**; users can add their own from the trade form.
- Screenshots (up to 4 per trade, paste with Ctrl+V) go to a **private Amazon S3 bucket** (the S3 adapter is already in composer.json). Set `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` (e.g. ap-south-1), `AWS_BUCKET` and `JOURNAL_DISK=s3` in `.env`. Keep the bucket private (Block Public Access ON); images are shown through 5-minute signed links after an ownership check. Until S3 is configured, screenshots are stored privately in `storage/app/private/journal`.
- Reports: net P&L, win rate, profit factor, expectancy, drawdown, average R, streaks, equity curve, daily P&L, calendar, and breakdowns by strategy, instrument, hour, weekday, segment, side, emotion, plan discipline and mistakes. CSV export and an AI coach (uses the AI provider from settings).

## AI assistant
Set `AI_PROVIDER`, `AI_API_KEY`, `AI_MODEL` in `.env` or in **Admin → Settings → AI**. Supported: `openai`, `anthropic`, `gemini`, `openai_compatible` (Groq, OpenRouter, DeepSeek, Together, local Ollama — set `AI_BASE_URL`). Tick *Use AI to write the 5-minute commentary* to have the AI phrase the commentary as well. Each user is limited to 10 questions a minute and 200 a day.

## Security notes
- New accounts are `pending` until an admin approves them; suspending a user ends their sessions immediately
- Strong password rules, login/registration rate limits, CSRF protection, session regeneration on login
- API keys and Fyers tokens saved in the admin panel are encrypted with `APP_KEY`; never shown back
- Avatars validated (type, size, dimensions) and stored with random names; initials avatars are generated locally
- Security headers (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS on HTTPS)
- For production: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, and configure `MAIL_*` so password-reset emails are delivered

## Notes & limits
- Exchange holidays are not detected (the commentary job just finds no new candle).
- Auto levels/trendlines come from swing highs/lows — zones, not exact prices.
- Big orders are detected from the visible top-5 depth and volume jumps between refreshes, so they are indicative.
- X/Twitter embeds depend on X's free widget; if X blocks it, each tab still links to the profile.
- Heavyweight weights are approximate — update them monthly in Admin → Content → Heavyweights.
- Information only; not investment advice.
