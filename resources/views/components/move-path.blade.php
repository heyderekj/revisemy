{{-- Move it, drawn on the shot: the line a part goes to, and an arrow from
     where it is now. Both are worked out in js/element-pick.js, which the
     inline review uses too. --}}
@props(['from', 'line', 'shot'])
@php($size = $shot->cssSize())
<div aria-hidden="true" data-move-path {{ $attributes->class('pointer-events-none absolute inset-0 z-[17]') }} x-data="{ from: @js($from), line: @js($line) }">
    <div class="absolute rounded-full bg-key ring-2 ring-white" x-bind:style="window.rmLineStyle(line)"></div>
    <svg viewBox="0 0 {{ $size['w'] }} {{ $size['h'] }}" preserveAspectRatio="none" fill="none" stroke-linecap="round" stroke-linejoin="round" class="absolute inset-0 size-full overflow-visible">
        <path class="stroke-white" stroke-width="6" vector-effect="non-scaling-stroke" x-bind:d="window.rmPick.arrow(from, line, {{ $size['w'] }}, {{ $size['h'] }})" />
        <path class="stroke-ink" stroke-width="2.5" vector-effect="non-scaling-stroke" x-bind:d="window.rmPick.arrow(from, line, {{ $size['w'] }}, {{ $size['h'] }})" />
    </svg>
</div>
