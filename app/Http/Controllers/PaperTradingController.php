<?php

namespace App\Http\Controllers;

use App\Models\PaperAccount;
use App\Models\PaperTrade;
use App\Services\Paper\PaperTradingService;
use App\Services\TwConfig;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaperTradingController extends Controller
{
    public function __construct(private PaperTradingService $paper) {}

    public function index(Request $request)
    {
        $account = PaperAccount::forUser($request->user());

        return view('paper.index', [
            'account' => $account,
            'refresh' => TwConfig::int('refresh_seconds', 10),
            'lotSize' => $this->paper->lotSize(),
        ]);
    }

    public function state(Request $request)
    {
        return response()->json($this->paper->statePayload($request->user()));
    }

    public function tick(Request $request)
    {
        return response()->json($this->paper->tickPayload($request->user()));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'segment' => ['required', Rule::in(['futures', 'options'])],
            'direction' => ['required', Rule::in(['buy', 'sell'])],
            'lots' => ['required', 'integer', 'min:1', 'max:500'],
            'symbol' => ['nullable', 'string', 'max:80'],
            'instrument_name' => ['nullable', 'string', 'max:120'],
            'expiry' => ['nullable', 'string', 'max:32'],
            'strike' => ['nullable', 'numeric', 'min:1'],
            'option_type' => ['nullable', Rule::in(['CE', 'PE', 'ce', 'pe'])],
            'entry_price' => ['nullable', 'numeric', 'min:0.05'],
            'stop_loss' => ['nullable', 'numeric', 'min:0.05'],
            'target' => ['nullable', 'numeric', 'min:0.05'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $trade = $this->paper->placeOrder($request->user(), $data);

        return response()->json([
            'ok' => true,
            'message' => strtoupper($trade->direction).' '.$trade->lots.' lot'.($trade->lots > 1 ? 's' : '').' '.$trade->instrument_name.' @ ₹'.number_format($trade->entry_price, 2),
            'trade' => $trade->toApiArray($trade->entry_price),
        ]);
    }

    public function update(Request $request, PaperTrade $trade)
    {
        abort_unless($trade->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'stop_loss' => ['nullable', 'numeric', 'min:0.05'],
            'target' => ['nullable', 'numeric', 'min:0.05'],
        ]);

        $updated = $this->paper->updateLevels(
            $trade,
            array_key_exists('stop_loss', $data) && $data['stop_loss'] !== null ? (float) $data['stop_loss'] : null,
            array_key_exists('target', $data) && $data['target'] !== null ? (float) $data['target'] : null,
        );

        return response()->json([
            'ok' => true,
            'message' => 'Stop loss / target updated.',
            'trade' => $updated->toApiArray(),
        ]);
    }

    public function close(Request $request, PaperTrade $trade)
    {
        abort_unless($trade->user_id === $request->user()->id, 403);
        abort_if($trade->status !== 'open', 422, 'Trade is already closed.');

        $data = $request->validate([
            'exit_price' => ['nullable', 'numeric', 'min:0.05'],
        ]);

        $live = $this->paper->liveMarket();
        $exitPrice = isset($data['exit_price']) && $data['exit_price'] !== null
            ? (float) $data['exit_price']
            : (float) ($this->paper->resolvePriceForTrade($trade, $live) ?? $trade->entry_price);

        $closed = $this->paper->closeTrade($trade, $exitPrice, 'manual');
        abort_if(! $closed, 422, 'Trade could not be closed.');

        return response()->json([
            'ok' => true,
            'message' => 'Exited '.$closed->instrument_name.' @ ₹'.number_format($closed->exit_price, 2).' · Net P&L '.($closed->net_pnl >= 0 ? '+' : '−').'₹'.number_format(abs($closed->net_pnl), 2),
            'trade' => $closed->toApiArray(),
        ]);
    }

    public function journal(Request $request, PaperTrade $trade)
    {
        abort_unless($trade->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $res = $this->paper->sendToJournal($trade, $data['notes'] ?? null);

        return response()->json([
            'ok' => true,
            'created' => $res['created'],
            'journal_trade_id' => $res['trade']->id,
            'journal_url' => route('journal.index'),
            'message' => $res['created']
                ? 'Added to your Trade Journal!'
                : 'Already in your Trade Journal.',
        ]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'capital' => ['required', 'numeric', 'min:1000', 'max:1000000000'],
            'clear_history' => ['nullable', 'boolean'],
        ]);

        $account = PaperAccount::forUser($request->user());
        $this->paper->resetAccount($account, (float) $data['capital'], (bool) ($data['clear_history'] ?? false));

        return response()->json([
            'ok' => true,
            'message' => 'Paper account reset to ₹'.number_format((float) $data['capital'], 0).'.',
        ]);
    }
}
