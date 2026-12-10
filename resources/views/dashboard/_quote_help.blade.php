{{-- "?" next to the quote of the day: what the quote means for a trader --}}
<x-help title="What this quote means" :align="$align ?? 'right'">
    <span class="mb-2 block border-l-2 border-brand-500 pl-2 italic text-slate-700 dark:text-slate-200">&ldquo;{{ $quote->text }}&rdquo;@if ($quote->author)<span class="not-italic text-slate-400"> — {{ $quote->author }}</span>@endif</span>
    @if ($quote->meaning)
        {{ $quote->meaning }}
    @else
        A reminder from traders who came before you. Think about how it applies to your plan today: your entries, your stop-loss, your position size and how you handle a losing trade.
    @endif
    <span class="mt-2 block text-[11px] text-slate-400">A new quote appears each time you open the dashboard.</span>
</x-help>
