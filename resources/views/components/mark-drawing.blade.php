{{-- What a mark shows on the picture beyond its box (App\Support\MarkPointing):
     its other parts, numbered; the words it's about; lines drawn by hand; and
     what it asks for: the
     line a part moves to, the part it goes in or should look like, the size
     it's pulled to. The review page and the inline review both draw it here.
     `source` is a JS expression for it ({from, parts, words, strokes, pen, line, landing,
     scale}, all shares of the picture) or null, `size` one for the picture's
     width and height, and `on` says when to show the ask. --}}
@props(['source', 'size', 'on' => 'true'])
<template x-if="{{ $source }}">
    <div aria-hidden="true" data-mark-drawing {{ $attributes->class('pointer-events-none absolute inset-0 z-[17]') }}>
        <template x-for="(part, at) in ({{ $source }}.parts || [])" :key="at">
            <div class="absolute rounded-md border-2 border-key/80 bg-key/10" data-drawn-part x-bind:style="window.rmBoxStyle(part)">
                <span class="absolute -top-2.5 -right-2.5 flex size-5 items-center justify-center rounded-full bg-foreground text-[11px] font-semibold text-background ring-2 ring-white" x-text="part.n || at + 1"></span>
            </div>
        </template>
        <template x-for="(line, at) in ({{ $source }}.words || [])" :key="'w' + at">
            <div class="absolute rounded-[2px] border-b-2 border-key bg-key/45 mix-blend-multiply" data-drawn-words x-bind:style="window.rmBoxStyle(line)"></div>
        </template>
        <template x-if="{{ $on }} && {{ $source }}.landing">
            <div class="absolute rounded-md border-2 border-dashed border-ink bg-key/15 ring-2 ring-white" data-landing x-bind:style="window.rmBoxStyle({{ $source }}.landing)"></div>
        </template>
        <template x-if="{{ $on }} && {{ $source }}.line">
            <div class="absolute rounded-full bg-key ring-2 ring-white" x-bind:style="window.rmLineStyle({{ $source }}.line)"></div>
        </template>
        <template x-if="{{ $on }} && {{ $source }}.scale && {{ $source }}.from">
            <div class="absolute rounded-md border-2 border-dashed border-ink ring-1 ring-white" data-scaled x-bind:style="window.rmBoxStyle(window.rmPick.scaled({{ $source }}.from, {{ $source }}.scale))"></div>
        </template>
        <svg x-bind:view-box.camel="'0 0 ' + {{ $size }}.w + ' ' + {{ $size }}.h" preserveAspectRatio="none" fill="none" stroke-linecap="round" stroke-linejoin="round" class="absolute inset-0 size-full overflow-visible">
            @foreach (['stroke-white' => 6, 'stroke-ink' => 2.5] as $class => $width)
                <path class="{{ $class }}" stroke-width="{{ $width }}" vector-effect="non-scaling-stroke"
                    x-bind:d="{{ $on }} && ({{ $source }}?.line || {{ $source }}?.landing) && {{ $source }}.from ? window.rmPick.arrow({{ $source }}.from, {{ $source }}.line || {{ $source }}.landing, {{ $size }}.w, {{ $size }}.h) : ''" />
            @endforeach
            @foreach (['stroke-white' => 7, null => 3.5] as $class => $width)
                <path @if ($class) class="{{ $class }}" @else x-bind:class="@js(\App\Models\Annotation::penClasses())[{{ $source }}?.pen] || 'stroke-ink'" @endif stroke-width="{{ $width }}" vector-effect="non-scaling-stroke" data-ink
                    x-bind:d="window.rmPick.ink({{ $source }}?.strokes, {{ $size }}.w, {{ $size }}.h)" />
            @endforeach
        </svg>
    </div>
</template>
