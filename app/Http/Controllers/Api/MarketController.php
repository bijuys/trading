<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commentary;
use App\Services\Market\MarketDataService;
use App\Services\CommentaryService;
use App\Services\NewsService;
use function Illuminate\Support\defer;
use Illuminate\Http\Request;
use Throwable;

class MarketController extends Controller
{
    public function __construct(private MarketDataService $market) {}

    public function snapshot()
    {
        return $this->safe(fn () => $this->market->snapshot());
    }

    /** Ultra-light 1-second tick payload read strictly from LiveFeed cache (zero external API calls). */
    public function tick()
    {
        $live = \App\Services\Market\LiveFeed::isLive();
        $ms = MarketDataService::marketStatus();
        if (! $live) {
            return response()->json([
                'live' => false,
                'market_open' => $ms['state'] === 'open',
                'ts' => time(),
            ]);
        }

        $niftySym = \App\Services\TwConfig::get('symbols.nifty');
        $futSym = \App\Services\Market\FyersClient::currentNiftyFuture();
        $q = \App\Services\Market\LiveFeed::quotes([$niftySym, $futSym]);

        return response()->json([
            'live' => true,
            'market_open' => $ms['state'] === 'open',
            'ts' => time(),
            'spot' => isset($q[$niftySym]['lp']) ? (float) $q[$niftySym]['lp'] : null,
            'fut_price' => isset($q[$futSym]['lp']) ? (float) $q[$futSym]['lp'] : null,
            'fut_symbol' => $futSym,
        ]);
    }

    public function technicals(Request $request)
    {
        $symbol = $request->query('symbol');
        $symbol = is_string($symbol) && trim($symbol) !== '' ? trim($symbol) : null;

        return $this->safe(fn () => $this->market->technicals((int) $request->query('tf', 5), $symbol));
    }

    public function breadth()
    {
        return $this->safe(fn () => $this->market->breadth() ?? ['unavailable' => true]);
    }

    public function pulse()
    {
        return $this->safe(fn () => app(\App\Services\Market\MarketPulse::class)->build());
    }

    public function minis()
    {
        return $this->safe(fn () => $this->market->minis());
    }

    public function options()
    {
        return $this->safe(fn () => $this->market->options() ?? ['unavailable' => true]);
    }

    public function fiiDii()
    {
        return $this->safe(fn () => ['rows' => $this->market->fiiDii()]);
    }

    public function news(NewsService $news)
    {
        return $this->safe(fn () => ['items' => $news->latest()]);
    }

    public function commentary(CommentaryService $service)
    {
        // Write the latest candle's commentary after this response is sent, if the scheduler hasn't.
        defer(fn () => $service->ensureFresh());

        $expected = CommentaryService::lastClosedCandleStart();

        return response()->json([
            'market' => MarketDataService::marketStatus(),
            'next_at' => $expected ? $expected->copy()->addMinutes(10)->format('H:i') : null,
            'items' => Commentary::latest('candle_time')->limit(24)->get()->map(fn ($c) => [
                'id' => $c->id,
                'time' => $c->candle_time->format('H:i'),
                'date' => $c->candle_time->format('d M'),
                'close_time' => $c->candle_time->copy()->addMinutes(5)->format('H:i'),
                'price' => $c->price,
                'change_pct' => $c->change_pct,
                'bias' => $c->bias,
                'body' => $c->body,
                'source' => $c->source,
            ]),
        ]);
    }

    private function safe(callable $fn)
    {
        try {
            return response()->json($fn());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Data temporarily unavailable.'], 503);
        }
    }
}
