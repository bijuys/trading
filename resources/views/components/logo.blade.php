@props(['size' => 'md'])
@php $s = $size === 'lg' ? 'h-10 w-10' : 'h-8 w-8'; @endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <svg class="{{ $s }}" viewBox="0 0 32 32" aria-hidden="true">
        <rect width="32" height="32" rx="9" fill="#1d37d7"/>
        <path d="M7 21l6-6 4 4 8-9" stroke="#fff" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="25" cy="10" r="2.6" fill="#ef4444"/>
    </svg>
    <span class="{{ $size === 'lg' ? 'text-2xl' : 'text-lg' }} font-extrabold tracking-tight">Trading<span class="text-brand-600 dark:text-brand-400">wise</span></span>
</span>
