<?php

namespace App\Services;

use App\Models\NewsSource;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Aggregates free RSS feeds (market + geopolitical) configured in Admin → Content → News sources,
 * and tags each headline with a simple keyword-based market sentiment.
 */
class NewsService
{
    private const BULLISH = ['rally', 'surge', 'jumps', 'gains', 'soars', 'record high', 'rate cut', 'upgrade', 'inflows', 'beats', 'rebound', 'bullish', 'positive', 'climbs', 'ceasefire', 'deal'];

    private const BEARISH = ['crash', 'falls', 'slumps', 'plunge', 'tumbles', 'selloff', 'sell-off', 'outflows', 'war', 'attack', 'sanction', 'tariff', 'rate hike', 'downgrade', 'misses', 'bearish', 'fear', 'slides', 'recession', 'inflation', 'tension', 'strike'];

    /** @return array<int,array{title:string,link:string,source:string,category:string,published:?string,ago:?string,sentiment:string,ts:int}> */
    public function latest(int $limit = 40): array
    {
        return Cache::remember('tw.news', 300, function () use ($limit) {
            $sources = NewsSource::where('is_active', true)->get();
            if ($sources->isEmpty()) {
                return [];
            }

            $responses = Http::pool(fn ($pool) => $sources->map(
                fn ($s) => $pool->as((string) $s->id)->timeout(8)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 Tradingwise RSS'])
                    ->get($s->url)
            )->all());

            $items = [];
            foreach ($sources as $s) {
                $res = $responses[(string) $s->id] ?? null;
                if (! $res instanceof \Illuminate\Http\Client\Response || ! $res->successful()) {
                    continue;
                }
                foreach ($this->parse($res->body()) as $item) {
                    $items[] = $item + ['source' => $s->name, 'category' => $s->category];
                }
            }

            // de-duplicate by headline, newest first
            return collect($items)
                ->unique(fn ($i) => mb_strtolower(mb_substr($i['title'], 0, 70)))
                ->sortByDesc('ts')
                ->take($limit)
                ->map(function ($i) {
                    $i['ago'] = $i['ts'] ? Carbon::createFromTimestamp($i['ts'])->diffForHumans(short: true) : null;
                    $i['sentiment'] = $this->sentiment($i['title']);

                    return $i;
                })
                ->values()->all();
        });
    }

    private function parse(string $xml): array
    {
        $out = [];
        try {
            $prev = libxml_use_internal_errors(true);
            $feed = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
            libxml_use_internal_errors($prev);
            if (! $feed) {
                return [];
            }
            $nodes = $feed->channel->item ?? $feed->entry ?? [];
            foreach ($nodes as $n) {
                $title = trim(html_entity_decode(strip_tags((string) $n->title)));
                $link = (string) ($n->link['href'] ?? $n->link);
                $date = (string) ($n->pubDate ?? $n->updated ?? $n->published ?? '');
                if ($title === '' || ! str_starts_with($link, 'http')) {
                    continue;
                }
                $ts = $date ? (strtotime($date) ?: 0) : 0;
                $out[] = ['title' => $title, 'link' => $link, 'ts' => $ts, 'published' => $ts ? date('d M H:i', $ts) : null];
                if (count($out) >= 25) {
                    break;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    public function sentiment(string $title): string
    {
        $t = mb_strtolower($title);
        $score = 0;
        foreach (self::BULLISH as $w) {
            $score += str_contains($t, $w) ? 1 : 0;
        }
        foreach (self::BEARISH as $w) {
            $score -= str_contains($t, $w) ? 1 : 0;
        }

        return $score > 0 ? 'positive' : ($score < 0 ? 'negative' : 'neutral');
    }
}
