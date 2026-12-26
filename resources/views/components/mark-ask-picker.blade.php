{{-- The asks that need no typing: Remove it, Move it, Bigger, Smaller
     (App\Support\MarkAsk). Shared by the note on the review page and in the
     inline review: `model` is where the ask is kept, `move` starts pointing
     at where it goes, `canMove` says whether the shot knows its parts. --}}
@props(['model', 'move', 'canMove' => 'true', 'severity'])
@php($icons = [
    \App\Support\MarkAsk::REMOVE => 'M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5',
    \App\Support\MarkAsk::MOVE => 'M8 2.5v11M5.5 5L8 2.5 10.5 5M5.5 11L8 13.5l2.5-2.5',
    \App\Support\MarkAsk::BIGGER => 'M9.5 3H13v3.5M13 3L9 7M6.5 13H3V9.5M3 13l4-4',
    \App\Support\MarkAsk::SMALLER => 'M12.5 6.5H9.5V3.5M9.5 6.5L13 3M3.5 9.5h3v3M6.5 9.5L3 13',
])
<div {{ $attributes->class('flex flex-wrap items-center gap-1') }} role="group" aria-label="Ask without typing" data-mark-asks>
    @foreach (\App\Support\MarkAsk::labels() as $do => $label)
        <button type="button"
            class="inline-flex h-9 items-center gap-1 rounded-full px-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-7 md:text-xs"
            x-bind:class="{{ $model }} === '{{ $do }}' ? 'bg-key text-accent-contrast' : 'bg-chip text-zinc-700 hover:bg-chip-hover'"
            x-bind:aria-pressed="({{ $model }} === '{{ $do }}').toString()"
            @if ($do === \App\Support\MarkAsk::MOVE) x-show="{{ $canMove }}" @endif
            x-on:click="
                {{ $model }} === '{{ $do }}' ? {{ $model }} = null : ({!! $do === \App\Support\MarkAsk::MOVE ? $move : $model." = '".$do."'" !!});
                if ({{ $model }} && {{ $severity }} === '{{ \App\Models\Annotation::SEVERITY_KEEP }}') {{ $severity }} = '{{ \App\Models\Annotation::SEVERITY_MUST_FIX }}';
            ">
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-3.5 shrink-0"><path d="{{ $icons[$do] }}" /></svg>{{ $label }}
        </button>
    @endforeach
</div>
