@extends('layouts.app')
@section('title', 'Settings')
@section('content')
@php $tab = request('tab', 'fyers'); @endphp
<div x-data="{ tab: @js($tab) }" class="space-y-5">
    <div class="flex gap-2">
        @foreach (['fyers' => 'Fyers market data', 'ai' => 'AI assistant', 'general' => 'General'] as $k => $l)
            <button @click="tab = '{{ $k }}'; history.replaceState(null, '', '?tab={{ $k }}')" class="rounded-xl px-4 py-2 text-sm font-semibold" :class="tab === '{{ $k }}' ? 'bg-brand-600 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-ink-800 dark:text-slate-300'">{{ $l }}</button>
        @endforeach
    </div>

    <p class="text-xs t-muted">Values saved here override the matching <code>.env</code> keys. API secrets are encrypted in the database and never shown again — leave a secret field blank to keep the stored value.</p>

    {{-- ================= Fyers ================= --}}
    @if (session('fyers_diag'))
        <div x-show="tab === 'fyers'" class="card">
            <div class="card-h"><h2 class="card-t">Fyers diagnostics</h2><span class="text-xs t-muted">{{ now()->format('H:i:s') }}</span></div>
            <ul class="divide-y divide-slate-100 text-sm dark:divide-white/5">
                @foreach (session('fyers_diag') as $d)
                    <li class="flex gap-3 px-4 py-2.5">
                        <span class="mt-0.5 shrink-0 {{ $d['ok'] === true ? 't-up' : ($d['ok'] === false ? 't-down' : 'text-slate-400') }}">{{ $d['ok'] === true ? '✔' : ($d['ok'] === false ? '✖' : 'ℹ') }}</span>
                        <span class="w-56 shrink-0 font-semibold">{{ $d['step'] }}</span>
                        <span class="min-w-0 break-words {{ $d['ok'] === false ? 'text-red-700 dark:text-red-300' : 't-muted' }}">{{ $d['detail'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    <div x-show="tab === 'fyers'" class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="card xl:col-span-2">
            @csrf @method('PUT')
            <input type="hidden" name="section" value="fyers">
            <div class="card-h"><h2 class="card-t">Fyers API v3 credentials</h2>
                <span class="{{ $fyersConnected ? 'chip-up' : 'chip-down' }}">{{ $fyersConnected ? 'Connected' : 'Not connected' }}</span></div>
            <div class="card-b grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">App ID (client_id)</label>
                    <input name="fyers_app_id" value="{{ old('fyers_app_id', $v['fyers.app_id']) }}" placeholder="XXXXXXXXXX-100" class="input">
                </div>
                <div>
                    <label class="label">Secret key {!! $secrets['fyers.secret_key'] ? '<span class="chip-up ml-1">saved</span>' : '' !!}</label>
                    <input name="fyers_secret_key" type="password" autocomplete="off" placeholder="{{ $secrets['fyers.secret_key'] ? '•••••••• (unchanged)' : 'Paste secret key' }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label">Redirect URL (must match your Fyers app exactly)</label>
                    <input name="fyers_redirect_uri" value="{{ old('fyers_redirect_uri', $v['fyers.redirect_uri']) }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label">Access token (optional — paste one generated elsewhere) {!! $secrets['fyers.access_token'] ? '<span class="chip-up ml-1">saved</span>' : '' !!}</label>
                    <textarea name="fyers_access_token" rows="2" autocomplete="off" placeholder="{{ $secrets['fyers.access_token'] ? 'A token is stored. Paste a new one to replace it.' : '' }}" class="input font-mono text-xs"></textarea>
                    @if ($fyersTokenAt)<p class="mt-1 text-xs t-muted">Last token saved {{ \Carbon\Carbon::parse($fyersTokenAt)->format('d M Y H:i') }}. Fyers tokens are valid for one trading day.</p>@endif
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 px-4 py-3 dark:border-white/5">
                @if ($secrets['fyers.access_token'])
                    <button form="clear-fyers-token" class="btn-ghost btn-sm mr-auto text-red-600">Remove stored token</button>
                @endif
                <button class="btn-primary">Save Fyers settings</button>
            </div>
        </form>
        <form id="clear-fyers-token" method="POST" action="{{ route('admin.settings.secret.clear') }}" class="hidden">@csrf @method('DELETE')<input type="hidden" name="key" value="fyers.access_token"></form>

        <div class="space-y-6">
            <div class="card">
                <div class="card-h"><h3 class="card-t">Daily connection</h3></div>
                <div class="card-b space-y-3 text-sm">
                    <p class="t-muted">Fyers requires a fresh login each trading day. Click below each morning before 09:15 IST.</p>
                    <a href="{{ route('admin.fyers.connect') }}" class="btn-primary w-full {{ $fyersConfigured ? '' : 'pointer-events-none opacity-50' }}"><x-icon name="bolt" class="h-4 w-4"/> {{ $fyersConnected ? 'Reconnect Fyers' : 'Connect Fyers' }}</a>
                    <form method="POST" action="{{ route('admin.fyers.diagnose') }}">@csrf<button class="btn-ghost w-full"><x-icon name="shield" class="h-4 w-4"/> Run diagnostics</button></form>
                    @error('fyers')<p class="field-error">{{ $message }}</p>@enderror
                    @if ($fyersLastError)
                        <div class="rounded-lg bg-red-50 p-3 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300"><strong>Last Fyers error:</strong> {{ $fyersLastError }}</div>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-h"><h3 class="card-t">Setup steps</h3></div>
                <ol class="card-b list-decimal space-y-2 pl-8 text-xs t-muted">
                    <li>Create an app at <a class="text-brand-600 underline" href="https://myapi.fyers.in/dashboard" target="_blank" rel="noopener">myapi.fyers.in</a>.</li>
                    <li>Set its redirect URL to <code class="break-all">{{ $v['fyers.redirect_uri'] }}</code></li>
                    <li>Paste the App ID and Secret here and save.</li>
                    <li>Click <strong>Connect Fyers</strong> and log in with your Fyers account.</li>
                </ol>
                <p class="px-4 pb-4 text-xs t-muted">Current Nifty future: <code>{{ $currentFuture }}</code></p>
            </div>
        </div>
    </div>

    {{-- ================= Live feed (Fyers WebSocket) ================= --}}
    <div x-show="tab === 'fyers'" x-cloak class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-h"><h2 class="card-t">Live feed (Fyers WebSocket)</h2>
                <span class="{{ $feed['live'] ? 'chip-up' : 'chip-down' }}">{{ $feed['live'] ? 'Streaming' : 'Not connected' }}</span></div>
            <div class="card-b space-y-4 text-sm">
                <p>Fyers now limits data requests to <b>50 a minute and 5,000 a day</b> on the Standard plan, and blocks the account for the day after three per-minute breaches. The live feed keeps one WebSocket open and streams every tick here, so prices, the futures order book and order flow need <b>no</b> data requests. Charts and option OI still use a few requests a minute.</p>
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><dt class="text-[11px] t-muted">Last push</dt><dd class="font-semibold">{{ $feed['last'] ? \Carbon\Carbon::createFromTimestamp($feed['last'])->diffForHumans() : 'never' }}</dd></div>
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><dt class="text-[11px] t-muted">Symbols</dt><dd class="font-semibold">{{ $feed['symbols'] }}</dd></div>
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><dt class="text-[11px] t-muted">Ticks / minute</dt><dd class="font-semibold">{{ number_format($feed['ticks_per_min']) }}</dd></div>
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><dt class="text-[11px] t-muted">Order-flow prints today</dt><dd class="font-semibold">{{ number_format($feed['flow_today']) }}</dd></div>
                </dl>

                <div class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <p class="font-semibold">1. Feed key</p>
                    @if ($feedKeyNew)
                        <p class="mt-1 text-xs t-muted">Copy it now — it won't be shown again.</p>
                        <div class="mt-2 flex gap-2" x-data="{ c: false }">
                            <input readonly value="{{ $feedKeyNew }}" class="input font-mono text-xs" @focus="$el.select()">
                            <button type="button" class="btn-ghost btn-sm" @click="navigator.clipboard.writeText(@js($feedKeyNew)); c = true"><span x-text="c ? 'Copied' : 'Copy'">Copy</span></button>
                        </div>
                    @else
                        <p class="mt-1 text-xs t-muted">{{ $feedKeySet ? 'A key is set. Create a new one if you lost it (the old one stops working).' : 'No key yet.' }}</p>
                    @endif
                    <form method="POST" action="{{ route('admin.settings.feed.key') }}" class="mt-2" onsubmit="return {{ $feedKeySet ? "confirm('Replace the feed key? The running feed must be updated with the new key.')" : 'true' }}">@csrf
                        <button class="btn-primary btn-sm">{{ $feedKeySet ? 'Create a new key' : 'Create feed key' }}</button></form>
                </div>

                <div class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
                    <p class="font-semibold">2. Run the feed on a computer that stays on during market hours</p>
                    <ol class="mt-1 list-decimal space-y-1 pl-5 text-xs">
                        <li>Install Python 3.9+ (python.org; tick "Add to PATH" on Windows).</li>
                        <li>Open the <code>feed</code> folder of the Tradingwise project (it's in the project files; copy it to that computer).</li>
                        <li>Windows: double-click <code>run_feed.bat</code>. It creates <code>feed.ini</code> and opens it — enter <code>site = {{ url('/') }}</code> and the key, save, and double-click again. Linux / VPS: <code>./run_feed.sh</code>.</li>
                        <li>Leave the window open. This page shows <b>Streaming</b> within a few seconds; the feed reconnects by itself when you reconnect Fyers each morning.</li>
                    </ol>
                    <p class="mt-2 text-[11px] t-muted">The feed gets your Fyers token from this site over HTTPS using the key, so keep the key private. Standard plan: 100 symbols per user — the feed uses about {{ config('tradingwise.feed.max_symbols') }} (indices, futures, ATM ± {{ config('tradingwise.feed.option_strikes') }} options, Nifty 50 stocks).</p>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-h"><h3 class="card-t">Fyers data requests</h3>
                <span class="{{ $fyersUsage['cooldown'] ? 'chip-down' : 'chip-flat' }}">{{ $fyersUsage['cooldown'] ? 'Paused (limit hit)' : 'OK' }}</span></div>
            <div class="card-b space-y-3 text-sm">
                @foreach ([['Today', $fyersUsage['day'], $fyersUsage['limit_day']], ['This minute', $fyersUsage['minute'], $fyersUsage['limit_min']]] as [$lab, $used, $lim])
                    <div>
                        <p class="flex justify-between text-xs"><span>{{ $lab }}</span><span class="num">{{ number_format($used) }} / {{ number_format($lim) }}</span></p>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10"><span class="block h-full rounded-full {{ $used / max(1, $lim) > 0.8 ? 'bg-red-500' : 'bg-brand-600' }}" style="width: {{ min(100, $used / max(1, $lim) * 100) }}%"></span></div>
                    </div>
                @endforeach
                <p class="text-xs t-muted">Tradingwise keeps itself under these limits (set below Fyers' Standard plan; Prime users can raise them with <code>FYERS_LIMIT_MIN</code> / <code>FYERS_LIMIT_DAY</code> in .env). When a limit is near it re-uses recent data instead of calling Fyers{{ $fyersUsage['pressure'] > 1 ? ' — right now cache times are stretched ×'.$fyersUsage['pressure'] : '' }}.</p>
            </div>
        </div>
    </div>

    {{-- ================= AI ================= --}}
    <div x-show="tab === 'ai'" x-cloak class="grid gap-6 xl:grid-cols-3" x-data="{ provider: @js(old('ai_provider', $v['ai.provider'])), defaults: @js($defaultModels) }">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="card xl:col-span-2">
            @csrf @method('PUT')
            <input type="hidden" name="section" value="ai">
            <div class="card-h"><h2 class="card-t">AI provider</h2><span class="{{ $aiConfigured ? 'chip-up' : 'chip-down' }}">{{ $aiConfigured ? 'Configured' : 'Not configured' }}</span></div>
            <div class="card-b grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">Provider</label>
                    <select name="ai_provider" x-model="provider" class="input">
                        <option value="openai">OpenAI (ChatGPT)</option>
                        <option value="anthropic">Anthropic (Claude)</option>
                        <option value="gemini">Google Gemini</option>
                        <option value="openai_compatible">OpenAI-compatible (Groq, OpenRouter, DeepSeek, Ollama…)</option>
                    </select>
                </div>
                <div>
                    <label class="label">Model</label>
                    <input name="ai_model" value="{{ old('ai_model', $v['ai.model']) }}" :placeholder="'Default: ' + defaults[provider]" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label">API key {!! $secrets['ai.api_key'] ? '<span class="chip-up ml-1">saved</span>' : '' !!}</label>
                    <input name="ai_api_key" type="password" autocomplete="off" placeholder="{{ $secrets['ai.api_key'] ? '•••••••• (unchanged)' : 'Paste API key' }}" class="input">
                </div>
                <div class="sm:col-span-2" x-show="provider === 'openai_compatible'">
                    <label class="label">Base URL</label>
                    <input name="ai_base_url" value="{{ old('ai_base_url', $v['ai.base_url']) }}" placeholder="https://api.groq.com/openai/v1" class="input">
                    <p class="mt-1 text-xs t-muted">Examples: https://api.groq.com/openai/v1 · https://openrouter.ai/api/v1 · https://api.deepseek.com/v1 · http://localhost:11434/v1</p>
                </div>
                <div>
                    <label class="label">Max answer length (tokens)</label>
                    <input name="ai_max_tokens" type="number" min="100" max="8000" value="{{ old('ai_max_tokens', $v['ai.max_tokens']) }}" class="input">
                </div>
                <label class="flex items-center gap-2 self-end pb-2 text-sm">
                    <input type="checkbox" name="ai_commentary_enabled" value="1" @checked($v['ai.commentary_enabled']) class="rounded border-slate-300 text-brand-600">
                    Use AI to write the 5-minute commentary
                </label>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-4 py-3 dark:border-white/5">
                @if ($secrets['ai.api_key'])
                    <button form="clear-ai-key" class="btn-ghost btn-sm mr-auto text-red-600">Remove stored key</button>
                @endif
                <button class="btn-primary">Save AI settings</button>
            </div>
        </form>
        <form id="clear-ai-key" method="POST" action="{{ route('admin.settings.secret.clear') }}" class="hidden">@csrf @method('DELETE')<input type="hidden" name="key" value="ai.api_key"></form>
        <div class="card h-fit">
            <div class="card-h"><h3 class="card-t">Test</h3></div>
            <div class="card-b space-y-3 text-sm">
                <p class="t-muted">Sends a tiny prompt to confirm your key and model work.</p>
                <form method="POST" action="{{ route('admin.settings.ai.test') }}">@csrf<button class="btn-ghost w-full" @disabled(! $aiConfigured)>Send test message</button></form>
                @error('ai')<p class="field-error">{{ $message }}</p>@enderror
                <p class="text-xs t-muted">Usage is billed by your AI provider. Each user is limited to 10 questions/minute and 200/day.</p>
            </div>
        </div>
    </div>

    {{-- ================= General ================= --}}
    <form x-show="tab === 'general'" x-cloak method="POST" action="{{ route('admin.settings.update') }}" class="card max-w-4xl">
        @csrf @method('PUT')
        <input type="hidden" name="section" value="general">
        <div class="card-h"><h2 class="card-t">General</h2></div>
        <div class="card-b grid gap-4 sm:grid-cols-3">
            <div><label class="label">Dashboard refresh (seconds)</label><input type="number" name="refresh_seconds" min="5" max="120" value="{{ $v['refresh_seconds'] }}" class="input"></div>
            <div><label class="label">Big order threshold (qty)</label><input type="number" name="big_order_qty" min="75" value="{{ $v['big_order_qty'] }}" class="input"></div>
            <div><label class="label">Nifty lot size</label><input type="number" name="nifty_lot_size" min="1" value="{{ $v['nifty_lot_size'] }}" class="input"></div>
            <div><label class="label">Nifty symbol (Fyers)</label><input name="symbols_nifty" value="{{ $v['symbols.nifty'] }}" class="input"></div>
            <div><label class="label">Bank Nifty symbol</label><input name="symbols_banknifty" value="{{ $v['symbols.banknifty'] }}" class="input"></div>
            <div><label class="label">India VIX symbol</label><input name="symbols_vix" value="{{ $v['symbols.vix'] }}" class="input"></div>
            <div><label class="label">Sensex symbol</label><input name="symbols_sensex" value="{{ $v['symbols.sensex'] }}" class="input"></div>
            <div class="sm:col-span-3"><label class="label">Nifty futures symbol override (blank = auto: {{ $currentFuture }})</label><input name="symbols_nifty_fut" value="{{ $v['symbols.nifty_fut'] }}" placeholder="NSE:NIFTY26DECFUT" class="input"></div>
            <div class="sm:col-span-3"><label class="label">Footer disclaimer</label><textarea name="site_disclaimer" rows="3" class="input" placeholder="Leave blank for the default disclaimer">{{ $v['site.disclaimer'] }}</textarea></div>
            <label class="flex items-center gap-2 text-sm sm:col-span-3">
                <input type="checkbox" name="site_registration_open" value="1" @checked($v['site.registration_open']) class="rounded border-slate-300 text-brand-600"> Allow new signups
            </label>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-4 py-3 dark:border-white/5"><button class="btn-primary">Save general settings</button></div>
    </form>
</div>
@endsection
