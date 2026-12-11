<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Market\FyersClient;
use App\Services\Market\LiveFeed;
use App\Services\TwConfig;
use Illuminate\Http\Request;

/**
 * Endpoints for the tw_feed.py collector (Fyers WebSocket → this site).
 * Authenticated by the feed key from Admin → Settings → Live feed, sent as the X-Feed-Key header.
 */
class FeedController extends Controller
{
    private function authorised(Request $request): bool
    {
        $key = (string) TwConfig::get('feed.key');

        return $key !== '' && hash_equals($key, (string) $request->header('X-Feed-Key'));
    }

    /** What to subscribe to, plus the Fyers token the socket needs (refreshed when the admin reconnects Fyers). */
    public function config(Request $request, FyersClient $fyers)
    {
        abort_unless($this->authorised($request), 401, 'Wrong or missing feed key.');
        if (! $fyers->isConnected()) {
            return response()->json(['ok' => false, 'error' => 'Fyers is not connected on the site. Connect it in Admin → Settings → Fyers.'], 409);
        }

        return response()->json(['ok' => true, 'access_token' => trim($fyers->appId()).':'.trim($fyers->token()), 'push_every' => 2] + LiveFeed::subscription())
            ->header('Cache-Control', 'no-store');
    }

    public function ingest(Request $request)
    {
        abort_unless($this->authorised($request), 401, 'Wrong or missing feed key.');
        $payload = $request->json()->all();

        return response()->json(LiveFeed::ingest(is_array($payload) ? $payload : []));
    }
}
