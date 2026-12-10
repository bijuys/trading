<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Heavyweight;
use App\Models\IndexConstituent;
use App\Services\Market\NseClient;
use App\Models\NewsSource;
use App\Models\Quote;
use App\Models\Strategy;
use App\Models\TweetHandle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * One controller for the simple content lists: announcements, news feeds, tweet handles, heavyweights.
 */
class ContentController extends Controller
{
    private function types(): array
    {
        return [
            'announcements' => [
                'model' => Announcement::class, 'title' => 'Announcements', 'singular' => 'announcement',
                'help' => 'Banners shown at the top of every user dashboard.',
                'order' => ['created_at', 'desc'],
                'fields' => [
                    'title' => ['label' => 'Title', 'type' => 'text', 'rules' => ['required', 'string', 'max:190']],
                    'body' => ['label' => 'Message', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:2000']],
                    'level' => ['label' => 'Style', 'type' => 'select', 'options' => ['info' => 'Info (blue)', 'success' => 'Success (green)', 'warning' => 'Warning (amber)', 'danger' => 'Alert (red)'], 'rules' => ['required', Rule::in(['info', 'success', 'warning', 'danger'])]],
                ],
                'cache' => null,
            ],
            'quotes' => [
                'model' => Quote::class, 'title' => 'Trading quotes', 'singular' => 'quote',
                'help' => 'One random active quote is shown at the top of the Nifty Dashboard on every page load. Leave the author empty for proverbs or unknown sources. The meaning appears when users tap the ? next to the quote.',
                'order' => ['created_at', 'desc'],
                'fields' => [
                    'text' => ['label' => 'Quote', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:400']],
                    'author' => ['label' => 'Said by (optional)', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                    'meaning' => ['label' => 'Meaning for traders', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
                ],
                'cache' => null,
            ],
            'news-sources' => [
                'model' => NewsSource::class, 'title' => 'News sources (RSS)', 'singular' => 'news source',
                'help' => 'Any RSS/Atom feed URL. Google News search feeds work well for topics, e.g. https://news.google.com/rss/search?q=crude+oil&hl=en-IN&gl=IN&ceid=IN:en',
                'order' => ['name', 'asc'],
                'fields' => [
                    'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
                    'url' => ['label' => 'Feed URL', 'type' => 'url', 'rules' => ['required', 'url', 'max:1000']],
                    'category' => ['label' => 'Category', 'type' => 'select', 'options' => ['market' => 'Market', 'global' => 'Global / Geopolitical'], 'rules' => ['required', Rule::in(['market', 'global'])]],
                ],
                'cache' => 'tw.news',
            ],
            'tweet-handles' => [
                'model' => TweetHandle::class, 'title' => 'X / Twitter handles', 'singular' => 'handle',
                'help' => 'Public X accounts shown in the "Market voices" panel (via X\'s free embed).',
                'order' => ['sort', 'asc'],
                'fields' => [
                    'handle' => ['label' => 'Handle (without @)', 'type' => 'text', 'rules' => ['required', 'string', 'max:50', 'regex:/^@?[A-Za-z0-9_]{1,30}$/']],
                    'display_name' => ['label' => 'Display name', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:100']],
                    'sort' => ['label' => 'Order', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
                ],
                'cache' => null,
            ],
            'strategies' => [
                'model' => Strategy::class, 'title' => 'Journal strategies', 'singular' => 'strategy',
                'help' => 'Predefined strategies every user can pick in the trade journal. Users can also add their own private strategies. Hiding a strategy keeps it on past trades.',
                'order' => ['sort', 'asc'],
                'scope' => fn ($q) => $q->whereNull('user_id'),
                'fields' => [
                    'name' => ['label' => 'Name', 'type' => 'text', 'rules' => ['required', 'string', 'max:80']],
                    'description' => ['label' => 'Description', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:500']],
                    'sort' => ['label' => 'Order', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
                ],
                'cache' => null,
            ],
            'nifty-50' => [
                'model' => IndexConstituent::class, 'title' => 'Nifty 50 members (breadth & heatmap)', 'singular' => 'stock',
                'help' => 'Used for market breadth and the sector heatmap. "Sync from NSE" refreshes the list and sectors from NSE\'s official file after each index rebalance (weights you set are kept; new members get 1%). Weights are approximate — update them from NSE\'s monthly Nifty 50 factsheet.',
                'order' => ['weight', 'desc'],
                'actions' => [['label' => 'Sync from NSE', 'route' => 'admin.content.nifty50.sync']],
                'fields' => [
                    'symbol' => ['label' => 'NSE symbol', 'type' => 'text', 'rules' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9&\-]+$/']],
                    'name' => ['label' => 'Company', 'type' => 'text', 'rules' => ['required', 'string', 'max:120']],
                    'sector' => ['label' => 'Sector', 'type' => 'text', 'rules' => ['required', 'string', 'max:60']],
                    'weight' => ['label' => 'Weight %', 'type' => 'number', 'step' => '0.01', 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
                ],
                'cache' => 'tw.breadth',
            ],
            'heavyweights' => [
                'model' => Heavyweight::class, 'title' => 'Nifty heavyweights', 'singular' => 'stock',
                'help' => 'Top-10 Nifty 50 constituents and their approximate index weight (%). Update weights from NSE\'s monthly factsheet. The dashboard shows the 10 active stocks with the lowest order number.',
                'order' => ['sort', 'asc'],
                'fields' => [
                    'symbol' => ['label' => 'NSE symbol', 'type' => 'text', 'rules' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9&\-]+$/']],
                    'name' => ['label' => 'Company', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
                    'weight' => ['label' => 'Weight %', 'type' => 'number', 'step' => '0.01', 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
                    'sort' => ['label' => 'Order', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0']],
                ],
                'cache' => 'tw.snapshot',
            ],
        ];
    }

    private function cfg(string $type): array
    {
        $t = $this->types()[$type] ?? abort(404);

        return $t + ['type' => $type];
    }

    public function index(string $type)
    {
        $cfg = $this->cfg($type);
        $items = $this->query($cfg)->orderBy(...$cfg['order'])->get();

        return view('admin.content.index', ['cfg' => $cfg, 'items' => $items, 'types' => $this->types()]);
    }

    public function store(Request $request, string $type)
    {
        $cfg = $this->cfg($type);
        $data = $this->validated($request, $cfg);
        $cfg['model']::create($data);
        $this->flush($cfg);

        return back()->with('status', ucfirst($cfg['singular']).' added.');
    }

    public function update(Request $request, string $type, int $id)
    {
        $cfg = $this->cfg($type);
        $item = $this->query($cfg)->findOrFail($id);
        $item->update($this->validated($request, $cfg));
        $this->flush($cfg);

        return back()->with('status', ucfirst($cfg['singular']).' updated.');
    }

    public function toggle(string $type, int $id)
    {
        $cfg = $this->cfg($type);
        $item = $this->query($cfg)->findOrFail($id);
        $item->update(['is_active' => ! $item->is_active]);
        $this->flush($cfg);

        return back();
    }

    public function destroy(string $type, int $id)
    {
        $cfg = $this->cfg($type);
        $this->query($cfg)->findOrFail($id)->delete();
        $this->flush($cfg);

        return back()->with('status', ucfirst($cfg['singular']).' deleted.');
    }

    public function syncNifty50(NseClient $nse)
    {
        $list = $nse->nifty50List();
        if (! $list) {
            return back()->withErrors(['sync' => 'Could not download the Nifty 50 list from NSE right now. Try again later.']);
        }
        $symbols = array_column($list, 'symbol');
        $added = 0;
        foreach ($list as $row) {
            $m = IndexConstituent::firstOrNew(['symbol' => $row['symbol']]);
            $added += $m->exists ? 0 : 1;
            $m->fill(['name' => $row['name'], 'sector' => $row['sector'], 'is_active' => true]);
            if (! $m->exists) {
                $m->weight = 1;
            }
            $m->save();
        }
        $removed = IndexConstituent::whereNotIn('symbol', $symbols)->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::forget('tw.breadth');

        return back()->with('status', 'Synced '.count($list).' stocks from NSE · '.$added.' added · '.$removed.' no longer in the index (hidden).');
    }

    private function query(array $cfg)
    {
        $q = $cfg['model']::query();

        return isset($cfg['scope']) ? ($cfg['scope'])($q) : $q;
    }

    private function validated(Request $request, array $cfg): array
    {
        $rules = collect($cfg['fields'])->map(fn ($f) => $f['rules'])->all();
        $data = $request->validate($rules);
        if (isset($data['handle'])) {
            $data['handle'] = ltrim($data['handle'], '@');
        }
        if (array_key_exists('sort', $data)) {
            $data['sort'] = (int) ($data['sort'] ?? 0);
        }
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    private function flush(array $cfg): void
    {
        if ($cfg['cache']) {
            Cache::forget($cfg['cache']);
        }
    }
}
