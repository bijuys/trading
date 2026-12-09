<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Commentary;
use App\Services\CommentaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CommentaryController extends Controller
{
    public function index()
    {
        $beat = Cache::get('tw.scheduler.heartbeat');

        return view('admin.commentary.index', [
            'items' => Commentary::latest('candle_time')->paginate(30),
            'schedulerOk' => $beat && now()->diffInMinutes($beat, true) <= 3,
            'heartbeat' => $beat,
            'lastError' => Cache::get('tw.commentary.last_error'),
        ]);
    }

    public function generate(CommentaryService $service)
    {
        Cache::forget('tw.tech.5');
        try {
            $c = $service->generate(true);
        } catch (Throwable $e) {
            return back()->withErrors(['commentary' => $e->getMessage()]);
        }

        return back()->with('status', $c ? 'Commentary written for the '.$c->candle_time->format('H:i').' candle.' : 'No candle data available.');
    }

    public function update(Request $request, Commentary $commentary)
    {
        $commentary->update($request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'bias' => ['required', 'in:bullish,bearish,neutral'],
        ]));

        return back()->with('status', 'Commentary updated.');
    }

    public function destroy(Commentary $commentary)
    {
        $commentary->delete();

        return back()->with('status', 'Commentary deleted.');
    }
}
