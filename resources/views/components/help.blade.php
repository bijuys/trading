@props(['title' => null, 'align' => 'right', 'up' => false])
{{-- Small "?" button that opens an explanation popover. Close with ×, Esc, or a click outside. --}}
<span x-data="{ open: false }" class="relative inline-flex normal-case tracking-normal" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click.stop="open = !open" :aria-expanded="open"
            aria-label="What is {{ $title ?? 'this' }}?"
            class="inline-flex h-4 w-4 items-center justify-center rounded-full border text-[10px] font-bold leading-none transition"
            :class="open ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 text-slate-400 hover:border-brand-500 hover:text-brand-600 dark:border-white/20 dark:text-slate-500'">?</button>
    <span x-show="open" x-cloak x-transition.opacity.duration.100ms role="dialog"
          class="absolute z-40 w-72 max-w-[80vw] rounded-xl border border-slate-200 bg-white p-3 text-left text-xs font-normal leading-relaxed text-slate-600 shadow-xl dark:border-white/10 dark:bg-ink-700 dark:text-slate-300 {{ $up ? 'bottom-6' : 'top-6' }} {{ $align === 'left' ? 'left-0' : ($align === 'center' ? 'left-1/2 -translate-x-1/2' : 'right-0') }}">
        <span class="mb-1 flex items-start justify-between gap-2">
            <span class="text-[13px] font-semibold text-slate-900 dark:text-white">{{ $title }}</span>
            <button type="button" @click.stop="open = false" class="-mr-1 -mt-1 rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10" aria-label="Close">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </span>
        <span class="block">{{ $slot }}</span>
    </span>
</span>
