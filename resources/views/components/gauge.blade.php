@props(['min' => 0, 'max' => 100, 'zones' => [], 'value' => 'null', 'size' => 'h-12', 'label' => ''])
@php
    // Semicircle gauge: zones are [from, to, tailwind stroke class]; needle angle comes from Alpine (needle()).
    $cx = 60; $cy = 58; $r = 48;
    $pt = function ($v) use ($min, $max, $cx, $cy, $r) {
        $f = max(0, min(1, ($v - $min) / ($max - $min)));
        $a = M_PI * (1 - $f);
        return [round($cx + $r * cos($a), 2), round($cy - $r * sin($a), 2)];
    };
    $arc = function ($from, $to) use ($pt, $r) {
        [$x1, $y1] = $pt($from); [$x2, $y2] = $pt($to);
        return "M$x1,$y1 A$r,$r 0 0 1 $x2,$y2";
    };
@endphp
<svg viewBox="0 0 120 64" {{ $attributes->merge(['class' => $size.' w-auto overflow-visible']) }} role="img" aria-label="{{ $label }}">
    @foreach ($zones as [$from, $to, $cls])
        <path d="{{ $arc($from, $to) }}" fill="none" stroke-width="9" class="{{ $cls }}" stroke-linecap="butt"/>
    @endforeach
    <g style="transform-origin: {{ $cx }}px {{ $cy }}px; transform-box: view-box" class="transition-transform duration-700 ease-out"
       :style="'transform-origin: {{ $cx }}px {{ $cy }}px; transform-box: view-box; transform: rotate(' + needle({{ $value }}, {{ $min }}, {{ $max }}) + 'deg)'">
        <line x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ $cx }}" y2="{{ $cy - $r + 4 }}" stroke="currentColor" stroke-width="3" stroke-linecap="round" class="text-slate-800 dark:text-slate-100"/>
    </g>
    <circle cx="{{ $cx }}" cy="{{ $cy }}" r="5" class="fill-slate-800 dark:fill-slate-100"/>
</svg>
