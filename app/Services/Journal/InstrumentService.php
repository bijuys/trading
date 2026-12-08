<?php

namespace App\Services\Journal;

use App\Models\Instrument;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Instrument autocomplete for the journal.
 *
 * 1. Look in the local `instruments` table first (no network).
 * 2. Only if that gives too few matches, scan Fyers' free public symbol master
 *    (https://public.fyers.in/sym_details/*.csv, downloaded at most once a day — not your API quota)
 *    and store the matches, so the next search for them is served from the database.
 * 3. Expired derivatives are deleted daily by `tradingwise:instruments-prune`.
 */
class InstrumentService
{
    private const MASTERS = [
        'NSE_CM' => 'https://public.fyers.in/sym_details/NSE_CM.csv',
        'NSE_FO' => 'https://public.fyers.in/sym_details/NSE_FO.csv',
        'BSE_FO' => 'https://public.fyers.in/sym_details/BSE_FO.csv',
    ];

    private const DIR = 'symbol-master';

    /** @return array<int,array> */
    public function search(string $query, ?string $segment = null, int $limit = 12): array
    {
        $tokens = $this->tokens($query);
        if (! $tokens) {
            return [];
        }

        $local = $this->searchLocal($tokens, $segment, $limit);
        if ($local->count() < min(6, $limit)) {
            $key = 'tw.instr.miss.'.md5(implode(' ', $tokens).'|'.$segment);
            if (! Cache::has($key)) {
                $this->importFromMaster($tokens, $segment, 40);
                Cache::put($key, true, now()->addHours(6)); // don't rescan the master for the same query again today
                $local = $this->searchLocal($tokens, $segment, $limit);
            }
        }

        return $local->map->toSuggestion()->values()->all();
    }

    /** "nifty 24000 ce" → ["NIFTY", "24000", "CE"]; month names kept as typed (e.g. DEC). */
    private function tokens(string $q): array
    {
        $q = strtoupper(trim(preg_replace('/[^A-Za-z0-9&\-\s.]/', ' ', $q)));

        return array_values(array_filter(preg_split('/\s+/', $q), fn ($t) => $t !== ''));
    }

    private function searchLocal(array $tokens, ?string $segment, int $limit): Collection
    {
        $q = Instrument::query()
            ->where(fn ($w) => $w->whereNull('expiry')->orWhere('expiry', '>=', today()))
            ->when($segment, fn ($w) => $w->where('segment', $segment));
        foreach ($tokens as $t) {
            $q->where(fn ($w) => $w->where('symbol', 'like', "%$t%")->orWhere('name', 'like', "%$t%"));
        }

        $first = $tokens[0];

        return $q->orderByRaw('CASE WHEN underlying = ? THEN 0 WHEN underlying LIKE ? THEN 1 ELSE 2 END', [$first, $first.'%'])
            ->orderByRaw("CASE segment WHEN 'equity' THEN 0 WHEN 'futures' THEN 1 ELSE 2 END")
            ->orderBy('expiry')->orderBy('strike')
            ->limit($limit)->get();
    }

    /** Scan the relevant master files and upsert matching, unexpired rows. */
    private function importFromMaster(array $tokens, ?string $segment, int $max): void
    {
        $files = match ($segment) {
            'equity' => ['NSE_CM'],
            'futures', 'options' => ['NSE_FO', 'BSE_FO'],
            default => $this->looksDerivative($tokens) ? ['NSE_FO', 'BSE_FO'] : ['NSE_CM', 'NSE_FO'],
        };

        $today = Carbon::today('Asia/Kolkata')->getTimestamp();
        $found = [];
        foreach ($files as $file) {
            $path = $this->masterPath($file);
            if (! $path || ! ($fh = @fopen($path, 'r'))) {
                continue;
            }
            while (($row = fgetcsv($fh, 2000, ',', '"', '')) !== false) {
                if (count($row) < 17) {
                    continue;
                }
                $hay = strtoupper($row[1].' '.$row[9]);
                foreach ($tokens as $t) {
                    if (! str_contains($hay, $t)) {
                        continue 2;
                    }
                }
                $parsed = $this->parseRow($row, $file);
                if (! $parsed || ($parsed['expiry_ts'] && $parsed['expiry_ts'] < $today)) {
                    continue;
                }
                if ($segment && $parsed['segment'] !== $segment) {
                    continue;
                }
                unset($parsed['expiry_ts']);
                $found[] = $parsed;
            }
            fclose($fh);
        }

        if (! $found) {
            return;
        }

        // Prefer the exact underlying, nearest expiry; keep it small
        $first = $tokens[0];
        $found = collect($found)
            ->sortBy(fn ($r) => [($r['underlying'] === $first ? 0 : 1), $r['expiry'] ?? '0000', $r['strike'] ?? 0])
            ->take($max)
            ->map(fn ($r) => $r + ['created_at' => now(), 'updated_at' => now()])
            ->values()->all();

        Instrument::upsert($found, ['symbol'], ['name', 'lot_size', 'tick_size', 'expiry', 'strike', 'option_type', 'updated_at']);
    }

    /**
     * Fyers symbol master columns (no header row):
     * 0 fytoken, 1 description, 2 instrument type, 3 lot size, 4 tick size, 5 ISIN, 6 session, 7 last update,
     * 8 expiry (epoch), 9 ticker, 10 exchange, 11 segment, 12 scrip code, 13 underlying, 14 underlying scrip,
     * 15 strike, 16 option type (CE/PE/XX), …
     */
    private function parseRow(array $r, string $file): ?array
    {
        $ticker = trim($r[9]);
        if ($ticker === '' || str_ends_with($ticker, '-INDEX')) {
            return null;
        }
        $optType = strtoupper(trim($r[16]));
        if (str_ends_with($file, '_CM')) {
            // cash market: only regular tradeable equity series
            if (! preg_match('/-(EQ|BE|BZ|SM|ST)$/', $ticker)) {
                return null;
            }
            $segment = 'equity';
        } elseif (in_array($optType, ['CE', 'PE'], true)) {
            $segment = 'options';
        } elseif (str_ends_with($ticker, 'FUT')) {
            $segment = 'futures';
        } else {
            return null;
        }

        $expTs = is_numeric($r[8]) && (int) $r[8] > 0 ? (int) $r[8] : null;

        return [
            'symbol' => $ticker,
            'name' => mb_substr(trim($r[1]), 0, 120),
            'exchange' => explode(':', $ticker)[0],
            'segment' => $segment,
            'underlying' => strtoupper(trim($r[13])) ?: strtoupper(explode(':', $ticker)[1] ?? $ticker),
            'expiry' => $expTs ? Carbon::createFromTimestamp($expTs, 'Asia/Kolkata')->toDateString() : null,
            'strike' => $segment === 'options' && is_numeric($r[15]) ? (float) $r[15] : null,
            'option_type' => $segment === 'options' ? $optType : null,
            'lot_size' => max(1, (int) $r[3]),
            'tick_size' => is_numeric($r[4]) ? (float) $r[4] : 0.05,
            'expiry_ts' => $expTs,
        ];
    }

    private function looksDerivative(array $tokens): bool
    {
        foreach ($tokens as $t) {
            if (in_array($t, ['CE', 'PE', 'FUT', 'CALL', 'PUT'], true) || preg_match('/^\d{4,6}(CE|PE)?$/', $t)) {
                return true;
            }
        }

        return in_array($tokens[0], ['NIFTY', 'BANKNIFTY', 'FINNIFTY', 'MIDCPNIFTY', 'SENSEX', 'BANKEX', 'NIFTYNXT50'], true);
    }

    /** Local copy of today's master file; downloaded on first use each day. */
    private function masterPath(string $file): ?string
    {
        $disk = Storage::disk('local');
        $name = self::DIR.'/'.$file.'-'.now('Asia/Kolkata')->format('Ymd').'.csv';
        if (! $disk->exists($name)) {
            try {
                $res = Http::timeout(60)->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])->get(self::MASTERS[$file]);
                if (! $res->successful() || strlen($res->body()) < 1000) {
                    Log::warning("Symbol master $file download failed: HTTP ".$res->status());

                    return null;
                }
                $disk->put($name, $res->body());
            } catch (Throwable $e) {
                Log::warning("Symbol master $file download failed: ".$e->getMessage());

                return null;
            }
        }

        return $disk->path($name);
    }

    /** Delete expired derivatives and yesterday's master files. Returns number of instruments removed. */
    public function pruneExpired(): int
    {
        $removed = Instrument::whereNotNull('expiry')->where('expiry', '<', today())->delete();

        $disk = Storage::disk('local');
        $today = now('Asia/Kolkata')->format('Ymd');
        foreach ($disk->files(self::DIR) as $f) {
            if (! str_contains($f, $today)) {
                $disk->delete($f);
            }
        }

        return $removed;
    }
}
