@extends('layouts.app')
@section('title', 'Broker import')
@section('content')
@php
    $info = [
        'fyers' => [
            'tag' => 'OAuth login · today\'s trades',
            'steps' => [
                'Open <b>myapi.fyers.in</b> → Dashboard → <b>Create app</b>.',
                'Set the <b>Redirect URL</b> to the address shown below, tick read permissions, and create the app.',
                'Paste the <b>App ID</b> and <b>Secret ID</b> here and press <b>Save & log in</b>. Fyers asks you to sign in once.',
                'Fyers logins last one trading day, so press <b>Log in with Fyers</b> each morning. Fyers only shares the current day\'s trades, so sync before midnight.',
            ],
        ],
        'dhan' => [
            'tag' => 'Access token · today + past days',
            'steps' => [
                'Log in to <b>web.dhan.co</b> → Profile → <b>Access DhanHQ APIs</b>.',
                'Generate an <b>access token</b> (choose the longest validity offered) and copy it with your <b>Client ID</b>.',
                'Paste both here and save. Tradingwise imports today\'s trades plus the last '.config('tradingwise.brokers.sync_days_back', 7).' days, with Dhan\'s actual charges.',
                'When the token expires, generate a new one and paste it again. Use <b>Import past days</b> for older trades (up to a year).',
            ],
        ],
        'sahi' => [
            'tag' => 'API key · today\'s trades',
            'steps' => [
                'Log in to <b>web.sahi.com</b> → profile (bottom left) → <b>API dashboard</b> → <b>Create API key</b>.',
                'Any access level works; Tradingwise only asks for the read-only <code>orders.read</code> scope. No static IP is needed for reading.',
                'Copy the <b>key ID</b> (pk_…) and the <b>secret</b> (sahi_sk_…, shown once) and paste them here.',
                'Approve the key in Sahi\'s API dashboard each trading day (a new key is already approved on the day it\'s created). For a TOTP key, type the 6-digit code in <b>Sync now</b>.',
            ],
        ],
    ];
    $statusChip = fn ($c) => match ($c?->status) {
        'connected' => ['chip-up', 'Connected'],
        'needs_login' => ['chip-down', ['fyers' => 'Log in again', 'dhan' => 'Token expired', 'sahi' => 'Approve key'][$c->broker]],
        'error' => ['chip-down', 'Last sync failed'],
        'new' => ['chip-flat', 'Saved, not synced'],
        default => ['chip-flat', 'Not connected'],
    };
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start gap-3">
        <div class="flex-1">
            <h1 class="flex items-center gap-2 text-lg font-bold">Import trades from your broker
                <x-help title="How broker import works" align="left">
                    Tradingwise reads your executed orders (fills) and groups them into complete trades: a trade starts when your position in a contract opens and ends when it is back to zero. Partial entries and exits are averaged. Entry/exit times, quantity, prices and charges are filled in; stop-loss and target are taken from the stop-loss and limit orders you placed during the trade, when there were any. Your thoughts, ratings, strategy and screenshots are never overwritten by a later sync.
                </x-help>
            </h1>
            <p class="mt-0.5 text-sm t-muted">Connect once, then your trades land in the journal automatically every 15 minutes during market hours. Add your thoughts and rating afterwards.</p>
        </div>
        <a href="{{ route('journal.calendar') }}" class="btn-ghost"><x-icon name="calendar" class="h-4 w-4"/> P&amp;L calendar</a>
    </div>

    <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
        <x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0"/>
        <p>Your API keys and tokens are stored encrypted and are never shown again after saving. Tradingwise only <b>reads</b> your orders and trades; it has no code that places, changes or cancels orders. Disconnecting deletes the saved credentials. You can also revoke access any time from your broker's API page.</p>
    </div>

    <div class="grid gap-5 xl:grid-cols-3">
    @foreach (\App\Models\BrokerConnection::BROKERS as $b => $label)
        @php $c = $conns[$b] ?? null; [$chipCls, $chipText] = $statusChip($c); $flds = $fields[$b]; @endphp
        <section class="card flex flex-col" id="broker-{{ $b }}">
            <div class="card-h">
                <div>
                    <h2 class="text-base font-bold">{{ $label }}</h2>
                    <p class="text-[11px] t-muted">{{ $info[$b]['tag'] }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="{{ $chipCls }} whitespace-nowrap">{{ $chipText }}</span>
                    <x-help title="Set up {{ $label }}">
                        <ol class="list-decimal space-y-1 pl-4">@foreach ($info[$b]['steps'] as $s)<li>{!! $s !!}</li>@endforeach</ol>
                    </x-help>
                </div>
            </div>

            <div class="card-b flex-1 space-y-4">
                @if ($c)
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                        <dt class="t-muted">Last sync</dt><dd class="text-right">{{ $c->last_synced_at ? $c->last_synced_at->diffForHumans() : 'never' }}</dd>
                        <dt class="t-muted">Trades imported</dt><dd class="num text-right">{{ $imported[$c->id] ?? 0 }}</dd>
                        @if ($c->token_expires_at)
                            <dt class="t-muted">Login valid until</dt><dd class="text-right {{ $c->token_expires_at->isPast() ? 't-down' : '' }}">{{ $c->token_expires_at->timezone('Asia/Kolkata')->format('d M, H:i') }}</dd>
                        @endif
                    </dl>
                    @if ($c->last_error)
                        <p class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ $c->last_error }}</p>
                    @endif

                    {{-- Sync actions --}}
                    <div class="space-y-2 rounded-xl bg-slate-50 p-3 dark:bg-white/5">
                        @if ($b === 'fyers')
                            @if ($c->hasValidToken())
                                <form method="POST" action="{{ route('journal.brokers.sync', $b) }}">@csrf
                                    <button class="btn-primary w-full"><x-icon name="refresh" class="h-4 w-4"/> Sync today's trades</button></form>
                            @else
                                <a href="{{ route('journal.brokers.fyers.login') }}" class="btn-primary w-full">Log in with Fyers</a>
                                <p class="text-[11px] t-muted">Fyers logins expire daily. After logging in, today's trades are imported straight away.</p>
                            @endif
                        @elseif ($b === 'sahi')
                            <form method="POST" action="{{ route('journal.brokers.sync', $b) }}" class="flex items-end gap-2">@csrf
                                <div class="w-28"><label class="label" for="totp-{{ $b }}">TOTP code</label>
                                    <input id="totp-{{ $b }}" name="totp" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="optional" autocomplete="one-time-code" class="input py-1.5"></div>
                                <button class="btn-primary flex-1"><x-icon name="refresh" class="h-4 w-4"/> Sync now</button>
                            </form>
                            <p class="text-[11px] t-muted">Leave the code blank for a Regular key. Approve the key for today in Sahi first.</p>
                        @else
                            <form method="POST" action="{{ route('journal.brokers.sync', $b) }}">@csrf
                                <button class="btn-primary w-full"><x-icon name="refresh" class="h-4 w-4"/> Sync now</button></form>
                            <details class="text-xs">
                                <summary class="cursor-pointer font-semibold text-brand-700 dark:text-brand-300">Import past days</summary>
                                <form method="POST" action="{{ route('journal.brokers.sync', $b) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
                                    <div><label class="label">From</label><input type="date" name="from" required max="{{ now()->toDateString() }}" min="{{ now()->subYear()->toDateString() }}" class="input py-1.5 text-xs"></div>
                                    <div><label class="label">To</label><input type="date" name="to" max="{{ now()->toDateString() }}" class="input py-1.5 text-xs"></div>
                                    <button class="btn-ghost btn-sm">Import</button>
                                </form>
                            </details>
                        @endif
                        <form method="POST" action="{{ route('journal.brokers.update', $b) }}" class="flex items-center gap-2 pt-1 text-xs">@csrf @method('PATCH')
                            <input type="hidden" name="auto_sync" value="0">
                            <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" name="auto_sync" value="1" @checked($c->auto_sync) onchange="this.form.submit()" class="rounded border-slate-300 text-brand-600"> Auto-sync every 15 min in market hours</label>
                        </form>
                    </div>
                @endif

                {{-- Credentials --}}
                <form method="POST" action="{{ route('journal.brokers.save', $b) }}" class="space-y-3" autocomplete="off">@csrf
                    @if ($b === 'fyers')
                        <div x-data="{ copied: false }">
                            <label class="label">Redirect URL for your Fyers app</label>
                            <div class="flex gap-1">
                                <input readonly value="{{ $fyersRedirect }}" class="input py-1.5 font-mono text-[11px]" @focus="$el.select()">
                                <button type="button" class="btn-ghost btn-sm" @click="navigator.clipboard.writeText(@js($fyersRedirect)); copied = true; setTimeout(() => copied = false, 1500)">
                                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span></button>
                            </div>
                        </div>
                    @endif
                    @foreach ($flds as $key => [$flabel, $secret, $help])
                        <div>
                            <label class="label" for="{{ $b }}-{{ $key }}">{{ $flabel }}</label>
                            @if ($secret)
                                <input id="{{ $b }}-{{ $key }}" type="password" name="cred[{{ $key }}]" class="input font-mono text-xs" autocomplete="new-password"
                                       placeholder="{{ $c?->cred($key) ? '•••••••• saved — leave blank to keep' : '' }}" {{ $c?->cred($key) ? '' : 'required' }}>
                            @else
                                <input id="{{ $b }}-{{ $key }}" name="cred[{{ $key }}]" value="{{ old("cred.$key", $c?->cred($key)) }}" class="input font-mono text-xs" required spellcheck="false">
                            @endif
                            <p class="mt-1 text-[11px] t-muted">{{ $help }}</p>
                        </div>
                    @endforeach
                    @if ($b !== 'dhan')
                        <div>
                            <label class="label flex items-center gap-1" for="{{ $b }}-brokerage">Brokerage per order (₹)
                                <x-help title="Estimated charges" align="left">{{ $label }} doesn't report charges through its API, so Tradingwise estimates them for each fill: this brokerage per executed order plus STT, exchange transaction charges, SEBI fee, stamp duty and GST at current NSE rates. Check your contract note for exact figures; you can edit the charges on any trade.</x-help>
                            </label>
                            <input id="{{ $b }}-brokerage" type="number" step="0.01" min="0" name="brokerage" value="{{ $c?->cred('brokerage') ?? 20 }}" class="input w-32 py-1.5">
                        </div>
                    @endif
                    @unless ($c)
                        <input type="hidden" name="auto_sync" value="1">
                    @else
                        <input type="hidden" name="auto_sync" value="{{ $c->auto_sync ? 1 : 0 }}">
                    @endunless
                    <button class="btn-ghost w-full">{{ $c ? 'Update credentials' : ($b === 'fyers' ? 'Save & log in with Fyers' : 'Save & import trades') }}</button>
                </form>
            </div>

            @if ($c)
                <form method="POST" action="{{ route('journal.brokers.destroy', $b) }}" class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-4 py-3 text-xs dark:border-white/5"
                      onsubmit="return confirm('Disconnect {{ $label }} and delete the saved credentials?')">@csrf @method('DELETE')
                    <label class="flex items-center gap-1.5 t-muted"><input type="checkbox" name="delete_trades" value="1" class="rounded border-slate-300"> also delete imported trades with no notes</label>
                    <button class="ml-auto font-semibold text-red-600 hover:underline">Disconnect</button>
                </form>
            @endif
        </section>
    @endforeach
    </div>

    <p class="text-xs t-muted">Positions carried overnight: if you bought before you connected (or on a day that wasn't synced), today's sell shows up as a new short trade. Edit or delete it from the journal. Charges for Fyers and Sahi are estimates. Sahi's API hosts are not published in its docs; if syncing fails with a connection error, ask your admin to check <code>SAHI_AUTH_BASE</code> / <code>SAHI_API_BASE</code>.</p>
</div>
@endsection
