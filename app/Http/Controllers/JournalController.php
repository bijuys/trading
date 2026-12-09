<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Instrument;
use App\Models\JournalTrade;
use App\Models\Strategy;
use App\Services\Ai\AiClient;
use App\Services\Journal\InstrumentService;
use App\Services\Journal\JournalStats;
use App\Services\Journal\ScreenshotStore;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class JournalController extends Controller
{
    // ------------------------------------------------------------------ pages

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $this->autoSyncBrokers($user);

        $trades = $this->filtered($request, $f)
            ->with('strategy:id,name')
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('entry_at')
            ->paginate(25)->withQueryString();

        $closed = $user->journalTrades()->where('status', 'closed');
        $sum = fn (Carbon $from) => (float) (clone $closed)->where('exit_at', '>=', $from)->sum('net_pnl');
        $last30 = (clone $closed)->where('exit_at', '>=', now()->subDays(30))->get(['net_pnl']);

        return view('journal.index', [
            'trades' => $trades,
            'f' => $f,
            'strategies' => Strategy::availableTo($user)->get(['id', 'name', 'user_id']),
            'brokers' => $user->brokerConnections()->get(),
            'kpi' => [
                'today' => $sum(today()),
                'week' => $sum(now()->startOfWeek()),
                'month' => $sum(now()->startOfMonth()),
                'open' => $user->journalTrades()->where('status', 'open')->count(),
                'win30' => $last30->count() ? round($last30->where('net_pnl', '>', 0)->count() / $last30->count() * 100) : null,
                'n30' => $last30->count(),
            ],
            'options' => $this->formOptions(),
            'storage' => ScreenshotStore::status(),
        ]);
    }

    public function reports(Request $request)
    {
        [$from, $to, $range] = $this->range($request);
        $trades = $request->user()->journalTrades()->with('strategy:id,name')
            ->where('status', 'closed')
            ->when($from, fn ($q) => $q->where('exit_at', '>=', $from))
            ->where('exit_at', '<=', $to)
            ->get();

        return view('journal.reports', [
            'stats' => JournalStats::compute($trades),
            'range' => $range,
            'from' => $from,
            'to' => $to,
            'aiConfigured' => app(AiClient::class)->isConfigured(),
        ]);
    }

    // ------------------------------------------------------------------ JSON endpoints used by the quick-entry drawer

    public function show(Request $request, JournalTrade $trade)
    {
        $this->authorizeTrade($request, $trade);

        return response()->json(['trade' => $trade->toFormArray()]);
    }

    public function store(Request $request)
    {
        $trade = new JournalTrade();
        $trade->user_id = $request->user()->id;
        $this->fillAndSave($request, $trade);
        ActivityLog::record('journal_trade_added', $trade->symbol);

        return response()->json(['ok' => true, 'trade' => $trade->fresh()->toFormArray(), 'message' => 'Trade saved.']);
    }

    public function update(Request $request, JournalTrade $trade)
    {
        $this->authorizeTrade($request, $trade);
        $this->fillAndSave($request, $trade);

        return response()->json(['ok' => true, 'trade' => $trade->fresh()->toFormArray(), 'message' => 'Trade updated.']);
    }

    /** One-tap close for an open position. */
    public function close(Request $request, JournalTrade $trade)
    {
        $this->authorizeTrade($request, $trade);
        $data = $request->validate([
            'exit_price' => ['required', 'numeric', 'min:0'],
            'exit_at' => ['nullable', 'date'],
            'charges' => ['nullable', 'numeric', 'min:0'],
        ]);
        $trade->exit_price = $data['exit_price'];
        $trade->exit_at = $data['exit_at'] ?? now();
        if (isset($data['charges'])) {
            $trade->charges = $data['charges'];
        }
        abort_if($trade->exit_at->lt($trade->entry_at), 422, 'Exit time cannot be before entry time.');
        $trade->save();

        return response()->json(['ok' => true, 'net_pnl' => $trade->net_pnl]);
    }

    public function duplicate(Request $request, JournalTrade $trade)
    {
        $this->authorizeTrade($request, $trade);
        $copy = $trade->toFormArray();
        unset($copy['id'], $copy['exit_price'], $copy['exit_at'], $copy['screenshots'], $copy['ai_review'], $copy['thoughts'], $copy['lessons'], $copy['mistakes']);
        $copy['entry_at'] = now()->format('Y-m-d\TH:i');
        $copy['entry_price'] = null;
        $copy['imported'] = false;
        $copy['source'] = 'manual';

        return response()->json(['trade' => $copy + ['mistakes' => [], 'screenshots' => []]]);
    }

    public function destroy(Request $request, JournalTrade $trade)
    {
        $this->authorizeTrade($request, $trade);
        foreach ($trade->screenshots ?? [] as $s) {
            ScreenshotStore::delete($s);
        }
        $trade->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Trade deleted.');
    }

    public function screenshot(Request $request, JournalTrade $trade, int $index)
    {
        $this->authorizeTrade($request, $trade);
        $shot = ($trade->screenshots ?? [])[$index] ?? abort(404);

        return ScreenshotStore::respond($shot);
    }

    public function deleteScreenshot(Request $request, JournalTrade $trade, int $index)
    {
        $this->authorizeTrade($request, $trade);
        $shots = $trade->screenshots ?? [];
        abort_unless(isset($shots[$index]), 404);
        ScreenshotStore::delete($shots[$index]);
        unset($shots[$index]);
        $trade->screenshots = array_values($shots);
        $trade->saveQuietly();

        return response()->json(['ok' => true, 'trade' => $trade->toFormArray()]);
    }

    public function instruments(Request $request, InstrumentService $service)
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:60'], 'segment' => ['nullable', Rule::in(array_keys(JournalTrade::SEGMENTS))]]);

        try {
            return response()->json(['items' => $service->search($request->q, $request->segment)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['items' => [], 'error' => 'Instrument search is unavailable right now — you can still type the symbol manually.']);
        }
    }

    public function storeStrategy(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $name = trim($data['name']);
        $existing = Strategy::availableTo($user)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        $s = $existing ?? Strategy::create(['user_id' => $user->id, 'name' => $name, 'is_active' => true]);

        return response()->json(['strategy' => ['id' => $s->id, 'name' => $s->name, 'mine' => $s->user_id !== null]]);
    }

    public function destroyStrategy(Request $request, Strategy $strategy)
    {
        abort_unless($strategy->user_id === $request->user()->id, 403);
        $strategy->delete(); // trades keep their data; strategy_id becomes null

        return response()->json(['ok' => true]);
    }

    public function export(Request $request): StreamedResponse
    {
        $trades = $this->filtered($request, $this->filters($request))->with('strategy:id,name')->orderBy('entry_at')->get();
        $name = 'tradingwise-journal-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($trades) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Entry time', 'Exit time', 'Symbol', 'Segment', 'Direction', 'Quantity', 'Entry', 'Exit', 'Stop loss', 'Target', 'Charges', 'Gross P&L', 'Net P&L', 'R multiple', 'Strategy', 'Emotion', 'Followed plan', 'Mistakes', 'Thoughts', 'Lessons']);
            foreach ($trades as $t) {
                fputcsv($out, [
                    $t->entry_at?->format('Y-m-d H:i'), $t->exit_at?->format('Y-m-d H:i'), $t->symbol, $t->segment, $t->direction, $t->quantity,
                    $t->entry_price, $t->exit_price, $t->stop_loss, $t->target, $t->charges, $t->gross_pnl, $t->net_pnl, $t->r_multiple,
                    $t->strategy?->name, $t->emotion, $t->followed_plan === null ? '' : ($t->followed_plan ? 'yes' : 'no'),
                    collect($t->mistakes ?? [])->map(fn ($m) => JournalTrade::MISTAKES[$m] ?? $m)->implode('; '),
                    $t->thoughts, $t->lessons,
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------------ AI feedback

    public function aiReviewTrade(Request $request, JournalTrade $trade, AiClient $ai)
    {
        $this->authorizeTrade($request, $trade);
        try {
            $review = $ai->chat(
                'You are an experienced, supportive Indian derivatives trading coach. Review ONE journaled trade. '
                .'Reply in 4 short sections with bold headings: What went well, What to fix, Risk management, One rule for next time. '
                .'Be specific to the numbers and the trader\'s own notes. Max 180 words. No disclaimers.',
                [['role' => 'user', 'content' => $this->tradeText($trade)]], 600);
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $trade->forceFill(['ai_review' => $review, 'ai_reviewed_at' => now()])->saveQuietly();

        return response()->json(['review' => $review]);
    }

    public function aiReviewPeriod(Request $request, AiClient $ai)
    {
        [$from, $to] = $this->range($request);
        $trades = $request->user()->journalTrades()->with('strategy:id,name')->where('status', 'closed')
            ->when($from, fn ($q) => $q->where('exit_at', '>=', $from))->where('exit_at', '<=', $to)
            ->orderByDesc('exit_at')->limit(60)->get();
        if ($trades->count() < 3) {
            return response()->json(['error' => 'Log at least 3 closed trades in this period to get a meaningful review.'], 422);
        }
        $s = JournalStats::compute($trades);
        $summary = collect(['trades', 'win_rate', 'net_pnl', 'avg_win', 'avg_loss', 'profit_factor', 'expectancy', 'max_drawdown', 'avg_r', 'plan_followed_rate', 'worst_streak'])
            ->map(fn ($k) => "$k: ".($s[$k] ?? 'n/a'))->implode(', ');
        $groups = fn (string $k) => collect($s[$k])->map(fn ($g) => "{$g['label']} ({$g['trades']} trades, ₹{$g['pnl']}, win {$g['win_rate']}%)")->implode('; ');

        $prompt = "PERIOD STATS: $summary\nBY STRATEGY: {$groups('by_strategy')}\nBY HOUR: {$groups('by_hour')}\nBY WEEKDAY: {$groups('by_weekday')}\n"
            ."BY EMOTION: {$groups('by_emotion')}\nPLAN: {$groups('by_plan')}\nMISTAKES: ".collect($s['mistakes'])->map(fn ($m) => "{$m['label']} x{$m['trades']} (₹{$m['pnl']})")->implode('; ')
            ."\n\nRECENT TRADES (newest first):\n".$trades->take(25)->map(fn ($t) => $this->tradeText($t, true))->implode("\n");

        try {
            $review = $ai->chat(
                'You are a data-driven trading performance coach for an Indian F&O trader. From the journal data, find the 3 most important patterns '
                .'that cost money and the 2 that make money, then give a concrete 5-point action plan (position sizing, timing, strategy selection, psychology). '
                .'Quote numbers. Use short bold headings and bullets. Max 300 words. No disclaimers.',
                [['role' => 'user', 'content' => $prompt]], 900);
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['review' => $review]);
    }

    // ------------------------------------------------------------------ helpers

    /** Trading calendar: realised net P&L per day (by exit date) for a month, plus month totals for the year. */
    public function calendar(Request $request)
    {
        $user = $request->user();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->query('month').'-01')->startOfDay()
            : now()->startOfMonth();
        $month = $month->copy()->startOfMonth();

        $rows = $user->journalTrades()->where('status', 'closed')
            ->whereBetween('exit_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->get(['exit_at', 'net_pnl', 'gross_pnl', 'charges']);
        $days = $rows->groupBy(fn ($t) => $t->exit_at->toDateString())->map(fn ($g) => [
            'net' => round($g->sum('net_pnl'), 2),
            'trades' => $g->count(),
            'wins' => $g->where('net_pnl', '>', 0)->count(),
            'charges' => round($g->sum('charges'), 2),
        ]);

        $yearRows = $user->journalTrades()->where('status', 'closed')
            ->whereBetween('exit_at', [$month->copy()->startOfYear(), $month->copy()->endOfYear()])
            ->get(['exit_at', 'net_pnl']);
        $months = collect(range(1, 12))->mapWithKeys(function ($m) use ($yearRows, $month) {
            $g = $yearRows->filter(fn ($t) => $t->exit_at->month === $m);
            $dayNets = $g->groupBy(fn ($t) => $t->exit_at->toDateString())->map->sum('net_pnl');

            return [$m => ['net' => round($g->sum('net_pnl'), 2), 'trades' => $g->count(),
                'green' => $dayNets->filter(fn ($v) => $v > 0)->count(), 'red' => $dayNets->filter(fn ($v) => $v < 0)->count(),
                'key' => $month->copy()->month($m)->format('Y-m')]];
        });

        $nets = $days->pluck('net');
        $summary = [
            'net' => round($nets->sum(), 2),
            'trades' => $days->sum('trades'),
            'green' => $nets->filter(fn ($v) => $v > 0)->count(),
            'red' => $nets->filter(fn ($v) => $v < 0)->count(),
            'best' => $days->sortByDesc('net')->keys()->first(),
            'worst' => $days->sortBy('net')->keys()->first(),
            'charges' => round($days->sum('charges'), 2),
        ];

        return view('journal.calendar', [
            'month' => $month, 'days' => $days, 'months' => $months, 'summary' => $summary,
            'yearNet' => round($yearRows->sum('net_pnl'), 2),
            'maxAbs' => max(1, (float) $nets->map(fn ($v) => abs($v))->max()),
            'hasBroker' => $user->brokerConnections()->exists(),
        ]);
    }

    /** If the scheduler isn't running, keep broker imports fresh when the user opens the journal (after the response). */
    private function autoSyncBrokers($user): void
    {
        $now = now('Asia/Kolkata');
        if ($now->isWeekend() || $now->format('H:i') < '09:20' || $now->format('H:i') > '16:30') {
            return;
        }
        $due = $user->brokerConnections()->where('auto_sync', true)->where('status', 'connected')
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(15)))->get();
        foreach ($due as $c) {
            if (! \Illuminate\Support\Facades\Cache::add('tw.broker.sync.'.$c->id, 1, 300)) {
                continue;
            }
            defer(function () use ($c) {
                try {
                    app(\App\Services\Brokers\BrokerSync::class)->sync($c);
                } catch (\Throwable) {
                    // status / last_error are saved on the connection
                }
            });
        }
    }

    private function authorizeTrade(Request $request, JournalTrade $trade): void
    {
        abort_unless($trade->user_id === $request->user()->id, 404);
    }

    private function tradeText(JournalTrade $t, bool $short = false): string
    {
        $base = sprintf('%s %s %s qty %s @ %s → %s, SL %s, target %s, net ₹%s, R %s, strategy %s, held %s min, emotion %s, followed plan %s, mistakes [%s]',
            $t->entry_at->format('d M H:i'), strtoupper($t->direction), $t->symbol, $t->quantity, $t->entry_price, $t->exit_price ?? 'open',
            $t->stop_loss ?? '-', $t->target ?? '-', $t->net_pnl ?? '-', $t->r_multiple ?? '-', $t->strategy?->name ?? '-', $t->holding_minutes ?? '-',
            $t->emotion ?? '-', $t->followed_plan === null ? '-' : ($t->followed_plan ? 'yes' : 'no'),
            collect($t->mistakes ?? [])->map(fn ($m) => JournalTrade::MISTAKES[$m] ?? $m)->implode(', '));
        if ($short) {
            return '- '.$base;
        }

        return $base."\nThoughts: ".Str::limit((string) $t->thoughts, 1200)."\nLessons: ".Str::limit((string) $t->lessons, 800);
    }

    private function formOptions(): array
    {
        return [
            'segments' => JournalTrade::SEGMENTS,
            'emotions' => JournalTrade::EMOTIONS,
            'mistakes' => JournalTrade::MISTAKES,
            'maxShots' => config('tradingwise.journal.max_screenshots', 4),
            'maxKb' => config('tradingwise.journal.max_screenshot_kb', 6144),
        ];
    }

    private function fillAndSave(Request $request, JournalTrade $trade): void
    {
        $user = $request->user();
        $maxKb = config('tradingwise.journal.max_screenshot_kb', 6144);
        $data = $request->validate([
            'instrument_id' => ['nullable', 'integer', 'exists:instruments,id'],
            'symbol' => ['required', 'string', 'max:60'],
            'instrument_name' => ['nullable', 'string', 'max:120'],
            'segment' => ['required', Rule::in(array_keys(JournalTrade::SEGMENTS))],
            'exchange' => ['nullable', 'string', 'max:10'],
            'underlying' => ['nullable', 'string', 'max:40'],
            'expiry' => ['nullable', 'date'],
            'strike' => ['nullable', 'numeric', 'min:0'],
            'option_type' => ['nullable', Rule::in(['CE', 'PE'])],
            'lot_size' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'direction' => ['required', Rule::in(['buy', 'sell'])],
            'product' => ['nullable', Rule::in(['intraday', 'positional'])],
            'entry_at' => ['required', 'date'],
            'exit_at' => ['nullable', 'date', 'after_or_equal:entry_at', 'required_with:exit_price'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'entry_price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'exit_price' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'required_with:exit_at'],
            'stop_loss' => ['nullable', 'numeric', 'min:0'],
            'target' => ['nullable', 'numeric', 'min:0'],
            'charges' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'strategy_id' => ['nullable', 'integer', Rule::exists('strategies', 'id')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))],
            'emotion' => ['nullable', Rule::in(array_keys(JournalTrade::EMOTIONS))],
            'confidence' => ['nullable', 'integer', 'between:1,5'],
            'execution_rating' => ['nullable', 'integer', 'between:1,5'],
            'followed_plan' => ['nullable', 'in:0,1,true,false'],
            'mistakes' => ['nullable', 'array'],
            'mistakes.*' => [Rule::in(array_keys(JournalTrade::MISTAKES))],
            'thoughts' => ['nullable', 'string', 'max:10000'],
            'lessons' => ['nullable', 'string', 'max:10000'],
            'screenshots' => ['nullable', 'array', 'max:'.config('tradingwise.journal.max_screenshots', 4)],
            'screenshots.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb],
        ], [
            'exit_at.after_or_equal' => 'Exit time must be after the entry time.',
            'exit_price.required_with' => 'Enter the exit price (or clear the exit time to keep the trade open).',
            'exit_at.required_with' => 'Enter the exit time (or clear the exit price to keep the trade open).',
        ]);

        $data['symbol'] = strtoupper(trim($data['symbol']));
        $data['charges'] = $data['charges'] ?? 0;
        $data['lot_size'] = $data['lot_size'] ?? 1;
        $data['followed_plan'] = isset($data['followed_plan']) ? filter_var($data['followed_plan'], FILTER_VALIDATE_BOOLEAN) : null;
        $data['mistakes'] = array_values(array_unique($data['mistakes'] ?? []));
        $data['underlying'] = ! empty($data['underlying']) ? strtoupper($data['underlying']) : (preg_replace('/^[A-Z]+:|-EQ$|\d.*$/', '', $data['symbol']) ?: $data['symbol']);
        if (empty($data['exchange'])) {
            $data['exchange'] = str_contains($data['symbol'], ':') ? explode(':', $data['symbol'])[0] : 'NSE';
        }

        // Instrument picked from the list wins for contract details
        if (! empty($data['instrument_id'])) {
            $ins = Instrument::find($data['instrument_id']);
            $ins->forceFill(['last_used_at' => now()])->saveQuietly();
            $data = array_merge($data, [
                'symbol' => $ins->symbol, 'instrument_name' => $ins->name, 'segment' => $ins->segment, 'exchange' => $ins->exchange,
                'underlying' => $ins->underlying, 'expiry' => $ins->expiry?->toDateString(), 'strike' => $ins->strike,
                'option_type' => $ins->option_type, 'lot_size' => $ins->lot_size,
            ]);
        }

        $files = $request->file('screenshots', []);
        $existing = $trade->screenshots ?? [];
        abort_if(count($existing) + count($files) > config('tradingwise.journal.max_screenshots', 4), 422, 'Too many screenshots for one trade.');

        unset($data['screenshots']);
        $trade->fill($data);
        $trade->save();

        if ($files) {
            foreach ($files as $file) {
                $existing[] = ScreenshotStore::store($file, $user->id);
            }
            $trade->screenshots = $existing;
            $trade->saveQuietly();
        }
    }

    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q')),
            'segment' => in_array($request->query('segment'), array_keys(JournalTrade::SEGMENTS), true) ? $request->query('segment') : '',
            'status' => in_array($request->query('status'), ['open', 'closed', 'win', 'loss'], true) ? $request->query('status') : '',
            'strategy' => (int) $request->query('strategy') ?: '',
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'closed_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('closed_on')) ? $request->query('closed_on') : '',
        ];
    }

    private function filtered(Request $request, array $f): Builder
    {
        return JournalTrade::query()->where('user_id', $request->user()->id)
            ->when($f['q'], fn ($q) => $q->where(fn ($w) => $w->where('symbol', 'like', '%'.$f['q'].'%')->orWhere('instrument_name', 'like', '%'.$f['q'].'%')->orWhere('thoughts', 'like', '%'.$f['q'].'%')))
            ->when($f['segment'], fn ($q) => $q->where('segment', $f['segment']))
            ->when($f['status'] === 'open', fn ($q) => $q->where('status', 'open'))
            ->when($f['status'] === 'closed', fn ($q) => $q->where('status', 'closed'))
            ->when($f['status'] === 'win', fn ($q) => $q->where('net_pnl', '>', 0))
            ->when($f['status'] === 'loss', fn ($q) => $q->where('net_pnl', '<', 0))
            ->when($f['strategy'], fn ($q) => $q->where('strategy_id', $f['strategy']))
            ->when($f['from'], fn ($q) => $q->whereDate('entry_at', '>=', $f['from']))
            ->when($f['to'], fn ($q) => $q->whereDate('entry_at', '<=', $f['to']))
            ->when($f['closed_on'], fn ($q) => $q->where('status', 'closed')->whereDate('exit_at', $f['closed_on']));
    }

    /** @return array{0:?Carbon,1:Carbon,2:string} */
    private function range(Request $request): array
    {
        $r = $request->query('range', '90d');
        $to = now();
        $from = match ($r) {
            'today' => today(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            'ytd' => now()->startOfYear(),
            '1y' => now()->subYear(),
            'all' => null,
            'custom' => $request->query('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->subDays(30),
            default => now()->subDays(90),
        };
        if ($r === 'custom' && $request->query('to')) {
            $to = Carbon::parse($request->query('to'))->endOfDay();
        }

        return [$from, $to, in_array($r, ['today', '7d', '30d', '90d', 'ytd', '1y', 'all', 'custom'], true) ? $r : '90d'];
    }
}
