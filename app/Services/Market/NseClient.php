<?php

namespace App\Services\Market;

use App\Services\TwConfig;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Best-effort reader for NSE India's public website JSON (FII/DII cash activity and an
 * option-chain fallback). NSE requires a browser-like session cookie and sometimes blocks
 * server traffic; every method returns null on failure so the UI can show "unavailable".
 */
class NseClient
{
    private const HOME = 'https://www.nseindia.com';

    private ?CookieJar $jar = null;

    private function client()
    {
        $this->jar ??= new CookieJar();

        return Http::timeout(TwConfig::int('http_timeout', 8))
            ->withOptions(['cookies' => $this->jar])
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Referer' => self::HOME.'/option-chain',
            ]);
    }

    private function warmUp(): void
    {
        if ($this->jar && $this->jar->count() > 0) {
            return;
        }
        try {
            $this->client()->get(self::HOME.'/option-chain');
        } catch (Throwable) {
            // ignore, the API call below will fail and return null
        }
    }

    private function json(string $path, array $params = []): ?array
    {
        $this->warmUp();
        try {
            $res = $this->client()->get(self::HOME.$path, $params);

            return $res->successful() ? $res->json() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Official Nifty 50 list (company, industry, symbol) from NSE's public archive CSV.
     *
     * @return array<int,array{symbol:string,name:string,sector:string}>|null
     */
    public function nifty50List(): ?array
    {
        try {
            $res = Http::timeout(20)->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise'])
                ->get('https://nsearchives.nseindia.com/content/indices/ind_nifty50list.csv');
        } catch (Throwable) {
            return null;
        }
        if (! $res->successful()) {
            return null;
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($res->body()));
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines), ',', '"', ''));
        $iName = array_search('company name', $header, true);
        $iInd = array_search('industry', $header, true);
        $iSym = array_search('symbol', $header, true);
        if ($iSym === false || $iInd === false) {
            return null;
        }
        $out = [];
        foreach ($lines as $line) {
            $r = str_getcsv($line, ',', '"', '');
            if (! empty($r[$iSym])) {
                $out[] = ['symbol' => strtoupper(trim($r[$iSym])), 'name' => trim($r[$iName] ?? $r[$iSym]), 'sector' => trim($r[$iInd])];
            }
        }

        return count($out) >= 40 ? $out : null;
    }

    /**
     * FII / DII provisional cash-market activity (₹ crore).
     *
     * @return array<int,array{category:string,date:string,buy:float,sell:float,net:float}>|null
     */
    public function fiiDii(): ?array
    {
        $rows = $this->json('/api/fiidiiTradeReact');
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        return collect($rows)->map(fn ($r) => [
            'category' => trim(str_replace('*', '', $r['category'] ?? '')),
            'date' => $r['date'] ?? '',
            'buy' => (float) str_replace(',', '', $r['buyValue'] ?? 0),
            'sell' => (float) str_replace(',', '', $r['sellValue'] ?? 0),
            'net' => (float) str_replace(',', '', $r['netValue'] ?? 0),
        ])->values()->all();
    }

    /**
     * Nifty option chain normalised to the same shape OptionChainAnalyzer expects:
     * ['expiry' => string, 'spot' => float, 'rows' => [[strike, ce_oi, ce_oich, ce_ltp, pe_oi, pe_oich, pe_ltp], ...]]
     */
    public function niftyOptionChain(): ?array
    {
        $json = $this->json('/api/option-chain-indices', ['symbol' => 'NIFTY']);
        $records = $json['records'] ?? null;

        if (! $records || empty($records['data'])) {
            // Newer NSE endpoint needs an explicit expiry
            $info = $this->json('/api/option-chain-contract-info', ['symbol' => 'NIFTY']);
            $expiry = $info['expiryDates'][0] ?? null;
            if (! $expiry) {
                return null;
            }
            $json = $this->json('/api/option-chain-v3', ['type' => 'Indices', 'symbol' => 'NIFTY', 'expiry' => $expiry]);
            $records = $json['records'] ?? null;
            if (! $records || empty($records['data'])) {
                return null;
            }
        }

        $expiry = $records['expiryDates'][0] ?? null;
        $rows = [];
        foreach ($records['data'] as $d) {
            $rowExpiry = $d['expiryDate'] ?? $d['expiryDates'] ?? $expiry;
            if ($expiry && $rowExpiry && $rowExpiry !== $expiry) {
                continue;
            }
            $rows[] = [
                'strike' => (float) $d['strikePrice'],
                'ce_oi' => (float) ($d['CE']['openInterest'] ?? 0),
                'ce_oich' => (float) ($d['CE']['changeinOpenInterest'] ?? 0),
                'ce_ltp' => (float) ($d['CE']['lastPrice'] ?? 0),
                'pe_oi' => (float) ($d['PE']['openInterest'] ?? 0),
                'pe_oich' => (float) ($d['PE']['changeinOpenInterest'] ?? 0),
                'pe_ltp' => (float) ($d['PE']['lastPrice'] ?? 0),
            ];
        }

        // NSE reports OI in contracts (lots); multiply by lot size to match Fyers (quantity)
        $lot = TwConfig::int('nifty_lot_size', 75);
        foreach ($rows as &$r) {
            foreach (['ce_oi', 'ce_oich', 'pe_oi', 'pe_oich'] as $k) {
                $r[$k] *= $lot;
            }
        }

        return [
            'expiry' => $expiry,
            'spot' => (float) ($records['underlyingValue'] ?? 0),
            'rows' => $rows,
            'source' => 'NSE',
        ];
    }
}
