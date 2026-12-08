<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commentary;
use App\Services\Market\MarketDataService;
use App\Services\NewsService;
use Illuminate\Http\Request;
use Throwable;

class MarketController extends Controller
{
    public function __construct(private MarketDataService $market) {}

    public function snapshot()
    {
        return $this->safe(fn () => $this->market->snapshot());
    }

    public function technicals(Request $request)
    {
        return $this->safe(fn () => $this->market->technicals((int) $request->query('tf', 5)));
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

    public function commentary()
    {
        return response()->json([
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
