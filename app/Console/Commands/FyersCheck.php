<?php

namespace App\Console\Commands;

use App\Services\Market\FyersClient;
use Illuminate\Console\Command;

class FyersCheck extends Command
{
    protected $signature = 'tradingwise:fyers-check';

    protected $description = 'Test the Fyers connection step by step and print the exact error';

    public function handle(FyersClient $fyers): int
    {
        $failed = false;
        foreach ($fyers->diagnose() as $d) {
            $icon = $d['ok'] === true ? '<fg=green>✔</>' : ($d['ok'] === false ? '<fg=red>✖</>' : '<fg=gray>ℹ</>');
            $this->line(sprintf('%s %-32s %s', $icon, $d['step'], $d['detail']));
            $failed = $failed || $d['ok'] === false;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
