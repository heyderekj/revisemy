{{-- The asks that need no typing (App\Support\MarkAsk): Remove it, Move it,
     Bigger, Smaller, and four more behind More. A mark on several parts has
     its own set. Shared by the note on the review page and in the inline
     review, as JS expressions: `model` is where the ask is kept, `placing`
     starts pointing at the other part, `place` is where a move goes, `canPoint`
     says whether the shot knows its parts, `several` whether the mark is on
     more than one, and `reset` runs on every press. --}}
@props(['model', 'placing', 'place', 'canPoint' => 'true', 'severity', 'several' => 'false', 'reset' => ''])
@use('App\Support\MarkAsk')
@php
    $icons = [
        MarkAsk::REMOVE => 'M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5',
        MarkAsk::MOVE => 'M8 2.5v11M5.5 5L8 2.5 10.5 5M5.5 11L8 13.5l2.5-2.5',
        MarkAsk::BIGGER => 'M9.5 3H13v3.5M13 3L9 7M6.5 13H3V9.5M3 13l4-4',
        MarkAsk::SMALLER => 'M12.5 6.5H9.5V3.5M9.5 6.5L13 3M3.5 9.5h3v3M6.5 9.5L3 13',
        MarkAsk::INSIDE => 'M2.5 5.5v-3h11v11h-11v-3M2.5 8H9M7 5.8L9.2 8 7 10.2',
        MarkAsk::MATCH => 'M2.5 2.5h7v7h-7zM6.5 12v1.5h7v-7H12',
        MarkAsk::ROOMIER => 'M3 2.5h10M3 13.5h10M8 5v6M6.3 6.5L8 4.8l1.7 1.7M6.3 9.5L8 11.2l1.7-1.7',
        MarkAsk::TIGHTER => 'M3 8h10M8 1.8v4M6.3 4.2L8 5.9l1.7-1.7M8 14.2v-4M6.3 11.8L8 10.1l1.7 1.7',
        MarkAsk::ALIGN => 'M2.5 2.5v11M5 4.5h8v2.5H5zM5 9.5h5V12H5z',
        MarkAsk::ORDER => 'M7 4h6.5M7 8h6.5M7 12h6.5M2.8 3.2l1-.7v3M2.5 10.5h1.8L2.5 13.5h2',
        MarkAsk::SAME => 'M3 5.8h10M3 10.2h10',
    ];
    $one = [];
    foreach (MarkAsk::labels() as $do => $label) {
        $one[] = [$do, $label, $do];
        if ($do === MarkAsk::SMALLER) {
            $one[] = [MarkAsk::MOVE, 'Put it inside', MarkAsk::INSIDE];
        }
    }
@endphp
<div {{ $attributes->class('flex flex-wrap items-center gap-1') }} role="group" aria-label="Ask without typing" data-mark-asks x-data="{ more: false }">
    @foreach ([[$one, false], [array_map(null, array_keys(MarkAsk::severalLabels()), MarkAsk::severalLabels(), array_keys(MarkAsk::severalLabels())), true]] as [$asks, $forSeveral])
        @foreach ($asks as $at => [$do, $label, $kind])
            @php
                $points = in_array($do, [MarkAsk::MOVE, MarkAsk::MATCH], true);
                $on = "{$model} === '{$do}'".($do === MarkAsk::MOVE ? ' && ('.$place.($kind === MarkAsk::INSIDE ? ' === ' : ' !== ')."'inside')" : '');
                $shown = array_filter([
                    $forSeveral ? $several : "! ({$several})",
                    $points ? $canPoint : null,
                    ! $forSeveral && $at > 3 ? "(more || {$on})" : null,
                ]);
            @endphp
            <button type="button"
                class="inline-flex h-9 items-center gap-1 rounded-full px-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-7 md:text-xs"
                x-bind:class="{{ $on }} ? 'bg-key text-accent-contrast' : 'bg-chip text-zinc-700 hover:bg-chip-hover'"
                x-bind:aria-pressed="({{ $on }}).toString()"
                x-show="{{ implode(' && ', $shown) }}"
                x-on:click="
                    if ({{ $on }}) { {{ $model }} = null; } else { {!! $points ? "{$placing} = '{$kind}'" : "{$model} = '{$do}'" !!}; }
                    {{ $reset }};
                    if ({{ $model }} && {{ $severity }} === '{{ \App\Models\Annotation::SEVERITY_KEEP }}') {{ $severity }} = '{{ \App\Models\Annotation::SEVERITY_MUST_FIX }}';
                ">
                <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-3.5 shrink-0"><path d="{{ $icons[$kind] }}" /></svg>{{ $label }}
            </button>
        @endforeach
    @endforeach
    <button type="button" x-show="! more && ! ({{ $several }})" x-on:click="more = true" aria-label="More asks" title="More asks"
        class="inline-flex size-9 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-chip hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-key md:size-7"><svg aria-hidden="true" viewBox="0 0 16 16" fill="currentColor" class="size-4"><path d="M4.5 8a1.25 1.25 0 1 1-2.5 0 1.25 1.25 0 0 1 2.5 0zM9.25 8a1.25 1.25 0 1 1-2.5 0 1.25 1.25 0 0 1 2.5 0zM14 8a1.25 1.25 0 1 1-2.5 0 1.25 1.25 0 0 1 2.5 0z" /></svg></button>
</div>
