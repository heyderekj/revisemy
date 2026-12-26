{{-- The tools for pointing at things on the picture, on the review page and in
     the inline review. `tool` is a JS expression for the one in hand, `pick`
     the function that takes one up, and `canPoint` says whether the shot knows
     its parts: without them only Point, Draw and Whole page work. --}}
@props(['tool' => 'tool', 'pick' => 'setTool', 'canPoint' => 'elements'])
@php($tools = [
    'point' => ['Point', 'Click a part to mark it, drag across words, or drag a box', 'M3.5 2.5l9 4.2-3.8 1.3-1.5 3.9z'],
    'several' => ['Several', 'One note on several parts', 'M2.5 2.5h5v5h-5zM8.5 8.5h5v5h-5zM10.5 2.5h3v3M2.5 10.5v3h3'],
    'move' => ['Move', 'Click a part, then where it goes', 'M8 2.5v11M5.5 5L8 2.5 10.5 5M5.5 11L8 13.5l2.5-2.5'],
    'inside' => ['Put inside', 'Click a part, then the one it goes in', 'M2.5 5.5v-3h11v11h-11v-3M2.5 8H9M7 5.8L9.2 8 7 10.2'],
    'match' => ['Match', 'Click a part, then the one it should look like', 'M2.5 2.5h7v7h-7zM6.5 12v1.5h7v-7H12'],
    'size' => ['Size', 'Click a part, then pull it to the size you mean', 'M9.5 3H13v3.5M13 3L9 7M6.5 13H3V9.5M3 13l4-4'],
    'draw' => ['Draw', 'Draw on the picture', 'M3 13l.7-2.9 7-7a1.5 1.5 0 0 1 2.2 2.2l-7 7z'],
    'page' => ['Whole page', 'One note on all of it', 'M3.5 2h9v12h-9zM6 5h4M6 8h4M6 11h2'],
])
<div {{ $attributes->class('flex items-center gap-0.5') }} role="toolbar" aria-label="Ways to point" data-mark-tools>
    @foreach ($tools as $name => [$label, $what, $icon])
        <button type="button" title="{{ $label }}: {{ lcfirst($what) }}" aria-label="{{ $label }}" data-tool="{{ $name }}"
            class="flex h-10 min-w-10 items-center justify-center gap-1 rounded-full text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-7 md:min-w-7 md:text-xs"
            x-bind:class="{{ $tool }} === '{{ $name }}' ? 'bg-foreground px-2.5 text-background' : 'text-zinc-600 hover:bg-chip hover:text-zinc-900'"
            x-bind:aria-pressed="({{ $tool }} === '{{ $name }}').toString()"
            @unless (in_array($name, ['point', 'draw', 'page'], true)) x-show="{{ $canPoint }}" @endunless
            x-on:click="{{ $pick }}('{{ $name }}')">
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0 md:size-3.5"><path d="{{ $icon }}" /></svg>
            <span x-show="{{ $tool }} === '{{ $name }}'" class="whitespace-nowrap">{{ $label }}</span>
        </button>
    @endforeach
</div>
