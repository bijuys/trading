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

    'http_timeout' => (int) env('MARKET_HTTP_TIMEOUT', 8),
];
