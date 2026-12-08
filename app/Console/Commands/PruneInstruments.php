<?php

namespace App\Console\Commands;

use App\Services\Journal\InstrumentService;
use Illuminate\Console\Command;

class PruneInstruments extends Command
{
    protected $signature = 'tradingwise:instruments-prune';

    protected $description = 'Remove expired futures/options from the cached instrument list';

    public function handle(InstrumentService $service): int
    {
        $this->info('Removed '.$service->pruneExpired().' expired instruments.');

        return self::SUCCESS;
    }
}
