<?php

/*
| Tradingwise defaults. Every value here can be overridden from
| Admin → Settings (stored in the database). Admin values win over .env.
*/

return [
    'brand' => env('APP_NAME', 'Tradingwise'),

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@tradingwise.local'),
        'password' => env('ADMIN_PASSWORD', 'ChangeMe@123'),
    ],

    'fyers' => [
        'app_id' => env('FYERS_APP_ID'),          // e.g. XXXXXXXX-100
        'secret_key' => env('FYERS_SECRET_KEY'),
        'redirect_uri' => env('FYERS_REDIRECT_URI'), // defaults to {APP_URL}/admin/fyers/callback
        'access_token' => env('FYERS_ACCESS_TOKEN'), // optional: paste a token generated elsewhere
        'api_base' => env('FYERS_API_BASE', 'https://api-t1.fyers.in/api/v3'),
        'data_base' => env('FYERS_DATA_BASE', 'https://api-t1.fyers.in/data'),
        // Data-API budget kept below Fyers' Standard plan (5/s, 50/min, 5,000/day since 16 Oct 2026).
        // Prime plan users can raise these (10/s, 500/min, 5,00,000/day) in .env.
        'limit_sec' => (int) env('FYERS_LIMIT_SEC', 4),
        'limit_min' => (int) env('FYERS_LIMIT_MIN', 40),
        'limit_day' => (int) env('FYERS_LIMIT_DAY', 4500),
    ],

    // Live WebSocket feed: the tw_feed.py collector streams Fyers ticks into the site (Admin → Settings → Live feed)
    'feed' => [
        'key' => env('FEED_KEY'),                         // shared secret the collector sends; set in admin
        'max_symbols' => (int) env('FEED_MAX_SYMBOLS', 95), // Standard plan: 100 symbols per user
        'option_strikes' => (int) env('FEED_OPTION_STRIKES', 5), // ATM ± this many strikes, CE + PE
        'fresh_seconds' => 15,                            // ticks older than this are treated as stale
    ],

    'symbols' => [
        'nifty' => env('SYMBOL_NIFTY', 'NSE:NIFTY50-INDEX'),
        'banknifty' => env('SYMBOL_BANKNIFTY', 'NSE:NIFTYBANK-INDEX'),
        'vix' => env('SYMBOL_VIX', 'NSE:INDIAVIX-INDEX'),
        'sensex' => env('SYMBOL_SENSEX', 'BSE:SENSEX-INDEX'),
        // Leave empty to auto-pick the current monthly contract (e.g. NSE:NIFTY26DECFUT)
        'nifty_fut' => env('SYMBOL_NIFTY_FUT', ''),
    ],

    'ai' => [
        // openai | anthropic | gemini | openai_compatible
        'provider' => env('AI_PROVIDER', 'openai'),
        'api_key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL', ''),
        // Only for openai_compatible (Groq, OpenRouter, DeepSeek, Together, local Ollama ...)
        'base_url' => env('AI_BASE_URL', ''),
        'max_tokens' => (int) env('AI_MAX_TOKENS', 700),
        'commentary_enabled' => env('AI_COMMENTARY', false),
    ],

    'default_models' => [
        'openai' => 'gpt-4.1-mini',
        'anthropic' => 'claude-sonnet-5-5',
        'gemini' => 'gemini-2.5-flash',
        'openai_compatible' => 'llama-3.3-70b-versatile',
    ],

    // Seconds the browser waits between live refreshes
    'refresh_seconds' => (int) env('DASHBOARD_REFRESH_SECONDS', 10),

    // A depth level / traded-volume jump at or above this many contracts-worth of
    // quantity is shown as a "big order". Nifty lot size is 75 (2025-26).
    'big_order_qty' => (int) env('BIG_ORDER_QTY', 75 * 200),
    'nifty_lot_size' => (int) env('NIFTY_LOT_SIZE', 75),

    'journal' => [
        // Where trade screenshots go: "s3" (Amazon S3, private bucket) or "local" (storage/app/private).
        // Falls back to local automatically when S3 isn't configured.
        'disk' => env('JOURNAL_DISK', 's3'),
        'max_screenshots' => 4,
        'max_screenshot_kb' => 6144,
    ],

    // Broker trade import (each user connects their own account from Journal → Brokers)
    'brokers' => [
        'fyers_api_base' => env('FYERS_API_BASE', 'https://api-t1.fyers.in/api/v3'),
        'dhan_api_base' => env('DHAN_API_BASE', 'https://api.dhan.co/v2'),
        // Sahi: token mint on the auth host, everything under /v1 on the API host (docs.sahi.com → Errors)
        'sahi_auth_base' => env('SAHI_AUTH_BASE', 'https://apis.sahi.com'),
        'sahi_api_base' => env('SAHI_API_BASE', 'https://direct.sahi.com'),
        'sahi_scrip_master' => env('SAHI_SCRIP_MASTER_URL', 'https://assets.sahi.com/external/instruments.csv'),
        'sync_days_back' => (int) env('BROKER_SYNC_DAYS', 7), // Dhan only: how far back "Sync" looks
    ],

    // Used only when a broker doesn't report charges (Fyers, Sahi). Estimates, NSE rates from 1 Apr 2026.
    // Percentages are of turnover (premium × qty for options).
    'charges' => [
        'brokerage_per_order' => 20,
        'options' => ['stt_sell' => 0.15, 'txn' => 0.03503, 'stamp_buy' => 0.003],
        'futures' => ['stt_sell' => 0.05, 'txn' => 0.00173, 'stamp_buy' => 0.002],
        'equity_intraday' => ['stt_sell' => 0.025, 'txn' => 0.00297, 'stamp_buy' => 0.003],
        'equity_delivery' => ['stt_sell' => 0.1, 'stt_buy' => 0.1, 'txn' => 0.00297, 'stamp_buy' => 0.015],
        'sebi_per_crore' => 10,
        'gst' => 18,
    ],

    'http_timeout' => (int) env('MARKET_HTTP_TIMEOUT', 8),
];
