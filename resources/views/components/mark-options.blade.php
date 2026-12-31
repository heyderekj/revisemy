{{-- The row under a new mark's note, on the review page and in the inline
     review: the kind of mark, what to ask for, and everything else behind the
     dots. Each button opens its choices above the row, one set at a time, and
     then wears the one that was picked. `drawer`, `severity`, `ask`,
     `place` and `several` are JS expressions; the slot is the way to save. --}}
@props(['drawer', 'severity', 'ask', 'place' => 'null', 'several' => 'false', 'canAsk' => 'true'])
@use('App\Models\Annotation')
@use('App\Support\MarkAsk')
@php
    $pill = 'inline-flex h-10 min-w-0 items-center gap-1 rounded-full px-3 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-8 md:px-2.5 md:text-xs';
    $asked = "{$ask} === 'move' && {$place} === 'inside' ? 'Put it inside' : ".\Illuminate\Support\Js::from(MarkAsk::labels() + MarkAsk::severalLabels())."[{$ask}]";
    $asked = "{$several} ? ".\Illuminate\Support\Js::from(MarkAsk::severalLabels())."[{$ask}] : {$asked}";
@endphp
<div {{ $attributes->class('space-y-2.5') }} data-mark-options
    x-data="{
        {{-- Picked with a press: put the choices away and go back to the note, so Enter saves. --}}
        picked(e) {
            if (! e.detail) return;
            {{ $drawer }} = null;
            if (! window.matchMedia('(pointer: coarse)').matches) this.$nextTick(() => this.$root.parentElement.querySelector('textarea')?.focus({ preventScroll: true }));
        },
    }">
    <div x-show="{{ $drawer }} === 'kind'" x-cloak x-on:click="$event.target.matches('input') && picked($event)">{{ $kinds }}</div>
    @isset($asks)
        <div x-show="{{ $drawer }} === 'ask' && {{ $canAsk }}" x-cloak x-on:click="$event.target.closest('button') && picked($event)">{{ $asks }}</div>
    @endisset
    <div x-show="{{ $drawer }} === 'more'" x-cloak class="space-y-1 rounded-xl bg-well p-1.5 text-sm md:text-xs" data-mark-more>{{ $more }}</div>
    <div class="flex items-center gap-1">
        <button type="button" class="{{ $pill }} shrink-0 text-zinc-700" data-kind-button
            x-bind:class="{{ $drawer }} === 'kind' ? 'bg-chip-hover' : 'bg-chip hover:bg-chip-hover'"
            x-bind:aria-expanded="({{ $drawer }} === 'kind').toString()"
            x-bind:aria-label="'Kind of mark: ' + {{ \Illuminate\Support\Js::from(Annotation::severityLabels()) }}[{{ $severity }}]"
            x-on:click="{{ $drawer }} = {{ $drawer }} === 'kind' ? null : 'kind'">
            @foreach (Annotation::severityLabels() as $value => $label)
                <span class="inline-flex items-center gap-1" x-show="{{ $severity }} === '{{ $value }}'" @if (! $loop->first) x-cloak @endif><x-mark-kind-icon :kind="$value" class="size-3.5 max-md:hidden" />{{ $label }}</span>
            @endforeach
        </button>
        @isset($asks)
            <button type="button" class="{{ $pill }}" data-ask-button x-show="{{ $canAsk }}"
                x-bind:class="{{ $ask }} ? 'bg-foreground text-background' : {{ $drawer }} === 'ask' ? 'bg-chip-hover text-zinc-700' : 'text-zinc-600 hover:bg-chip hover:text-zinc-900'"
                x-bind:aria-expanded="({{ $drawer }} === 'ask').toString()"
                title="Say it without typing"
                x-on:click="{{ $drawer }} = {{ $drawer }} === 'ask' ? null : 'ask'">
                <span class="truncate" x-text="{{ $ask }} ? ({{ $asked }}) : 'Ask for…'">Ask for…</span>
            </button>
        @endisset
        <button type="button" class="inline-flex size-10 shrink-0 items-center justify-center rounded-full text-zinc-600 transition-colors hover:bg-chip hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-key md:size-8" aria-label="More options" title="More options" data-more-button
            x-bind:class="{{ $drawer }} === 'more' && 'bg-chip'"
            x-bind:aria-expanded="({{ $drawer }} === 'more').toString()"
            x-on:click="{{ $drawer }} = {{ $drawer }} === 'more' ? null : 'more'">
            <flux:icon.ellipsis-horizontal variant="micro" class="size-4" />
        </button>
        <div class="ml-auto flex shrink-0 items-center gap-1 pl-1">{{ $slot }}</div>
    </div>
</div>
