<?php

namespace App\Console\Commands;

use App\Models\BrokerConnection;
use App\Services\Brokers\BrokerSync;
use Illuminate\Console\Command;
use Throwable;

class SyncBrokers extends Command
{
    protected $signature = 'tradingwise:broker-sync {--user= : Only this user id}';

    protected $description = 'Import today\'s trades from connected broker accounts into the journal';

    public function handle(BrokerSync $sync): int
    {
        $q = BrokerConnection::where('auto_sync', true)->whereNotIn('status', ['needs_login'])
            ->with('user')->whereHas('user', fn ($u) => $u->where('status', 'approved'));
        if ($this->option('user')) {
            $q->where('user_id', (int) $this->option('user'));
        }
        foreach ($q->get() as $c) {
            if ($c->broker === 'fyers' && ! $c->hasValidToken()) {
                $c->forceFill(['status' => 'needs_login', 'last_error' => 'Fyers login has expired. Log in with Fyers again.'])->save();
                continue;
            }
            try {
                $r = $sync->sync($c);
                $this->line("{$c->user_id}/{$c->broker}: +{$r['created']} new, {$r['updated']} updated");
            } catch (Throwable $e) {
                $this->warn("{$c->user_id}/{$c->broker}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
