<?php

namespace App\Console\Commands;

use App\Services\CommentaryService;
use App\Services\Market\MarketDataService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class GenerateCommentary extends Command
{
    protected $signature = 'tradingwise:commentary {--force : Generate even outside market hours / overwrite existing}';

    protected $description = 'Write the Nifty commentary for the 5-minute candle that just closed';

    public function handle(CommentaryService $service): int
    {
        $status = MarketDataService::marketStatus();
        if (! $this->option('force') && $status['state'] !== 'open' && now('Asia/Kolkata')->format('H:i') !== '15:30') {
            $this->info('Market is closed — skipping.');

            return self::SUCCESS;
        }

        // Give the exchange/broker a few seconds to finalise the candle, then read fresh data.
        if (! $this->option('force')) {
            sleep(5);
        }
        Cache::forget('tw.tech.5');
        Cache::forget('tw.snapshot');

        $c = $service->generate((bool) $this->option('force'));
        $this->info($c ? "Commentary saved for {$c->candle_time->format('H:i')} ({$c->bias}, {$c->source})." : 'Nothing new to write.');

        return self::SUCCESS;
    }
}
