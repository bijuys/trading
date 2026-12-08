{{-- Diverging bar list: profit to the right in blue, loss to the left in red, value always printed. --}}
@php $max = max(1, collect($rows)->max(fn ($r) => abs($r['pnl']))); @endphp
<div class="card">
    <div class="card-h"><h3 class="card-t">{{ $title }}</h3>@isset($hint)<span class="text-[11px] t-muted">{{ $hint }}</span>@endisset</div>
    @if (! count($rows))
        <p class="card-b text-sm t-muted">No data in this period.</p>
    @else
        <table class="tbl">
            <thead><tr><th>{{ $col ?? 'Group' }}</th><th class="text-right">Trades</th><th class="text-right">Win %</th><th class="w-2/5 text-center">Net P&amp;L</th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php $w = abs($r['pnl']) / $max * 50; @endphp
                <tr title="{{ $r['label'] }}: {{ $r['trades'] }} trades, win rate {{ $r['win_rate'] ?? '—' }}%, net ₹{{ number_format($r['pnl'], 0) }}{{ isset($r['avg']) ? ', avg ₹'.number_format($r['avg'], 0) : '' }}">
                    <td class="max-w-[180px] truncate font-medium">{{ $r['label'] }}</td>
                    <td class="num text-right text-xs">{{ $r['trades'] }}</td>
                    <td class="num text-right text-xs">{{ isset($r['win_rate']) ? $r['win_rate'].'%' : '—' }}</td>
                    <td>
                        <div class="flex items-center gap-2">
                            <div class="relative h-3 flex-1">
                                <div class="absolute inset-y-0 left-1/2 w-px bg-slate-300 dark:bg-white/15"></div>
                                @if ($r['pnl'] >= 0)
                                    <div class="absolute inset-y-0 left-1/2 rounded-r bg-blue-600 dark:bg-blue-500" style="width: {{ max(0.5, $w) }}%"></div>
                                @else
                                    <div class="absolute inset-y-0 right-1/2 rounded-l bg-red-600 dark:bg-red-500" style="width: {{ max(0.5, $w) }}%"></div>
                                @endif
                            </div>
                            <span class="num w-20 text-right text-xs font-semibold">{{ $r['pnl'] > 0 ? '+' : ($r['pnl'] < 0 ? '−' : '') }}₹{{ number_format(abs($r['pnl']), 0) }}</span>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
