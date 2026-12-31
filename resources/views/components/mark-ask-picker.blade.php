{{-- The asks that need no typing (App\Support\MarkAsk), in one short row behind
     the second button of components/mark-options: Remove, Move, and a minus and
     plus each for Size and Room. Match and Put inside start from the tool strip,
     so they show here only while the mark has one, to press again and drop it.
     A mark on several parts has its own four. Shared by the note on the review
     page and in the inline review, as JS expressions: `model` is where the ask
     is kept, `placing` starts pointing at the other part, `place` is where a
     move goes, `canPoint` says whether the shot knows its parts, `several`
     whether the mark is on more than one, and `reset` runs on every press. --}}
@props(['model', 'placing', 'place', 'canPoint' => 'true', 'severity', 'several' => 'false', 'reset' => ''])
@use('App\Models\Annotation')
@use('App\Support\MarkAsk')
@php
    $chip = 'inline-flex h-9 items-center rounded-full text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-7 md:text-xs';
    $look = fn (string $on) => "{$on} ? 'bg-foreground text-background' : 'bg-chip text-zinc-700 hover:bg-chip-hover'";
    $is = fn (string $do) => "{$model} === '{$do}'";
    $press = fn (string $on, string $ask) => "if ({$on}) { {$model} = null; } else { {$ask}; } {$reset}; if ({$model} && {$severity} === '".Annotation::SEVERITY_KEEP."') {$severity} = '".Annotation::SEVERITY_MUST_FIX."';";
    $labels = MarkAsk::labels();
    $inside = $is(MarkAsk::MOVE)." && {$place} === '".MarkAsk::INSIDE."'";
    $moved = $is(MarkAsk::MOVE)." && {$place} !== '".MarkAsk::INSIDE."'";
    $one = [
        [$labels[MarkAsk::REMOVE], $is(MarkAsk::REMOVE), "{$model} = '".MarkAsk::REMOVE."'", 'true'],
        [$labels[MarkAsk::MOVE], $moved, "{$placing} = '".MarkAsk::MOVE."'", $canPoint],
        [$labels[MarkAsk::MATCH], $is(MarkAsk::MATCH), '', $is(MarkAsk::MATCH)],
        ['Put inside', $inside, '', $inside],
    ];
@endphp
<div {{ $attributes }} role="group" aria-label="Ask without typing" data-mark-asks>
    <div class="flex flex-wrap items-center gap-1" x-show="! ({{ $several }})">
        @foreach ($one as [$label, $on, $ask, $shown])
            <button type="button" class="{{ $chip }} px-2.5 max-md:px-2" x-bind:class="{{ $look($on) }}" x-bind:aria-pressed="({{ $on }}).toString()"
                x-show="{{ $shown }}" x-on:click="{{ $press($on, $ask) }}">{{ $label }}</button>
        @endforeach
        @foreach (MarkAsk::STEPS as $name => $steps)
            <div class="flex items-center rounded-full bg-chip pl-2.5 text-sm font-medium text-zinc-700 md:text-xs" role="group" aria-label="{{ $name }}">
                <span aria-hidden="true" class="pr-0.5">{{ $name }}</span>
                @foreach ($steps as $do)
                    <button type="button" class="{{ $chip }} w-8 justify-center md:w-7" x-bind:class="{{ $look($is($do)) }}" x-bind:aria-pressed="({{ $is($do) }}).toString()"
                        aria-label="{{ $labels[$do] }}" title="{{ $labels[$do] }}" x-on:click="{{ $press($is($do), "{$model} = '{$do}'") }}">
                        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" class="size-3.5"><path d="{{ $loop->first ? 'M4 8h8' : 'M4 8h8M8 4v8' }}" /></svg>
                    </button>
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="flex flex-wrap items-center gap-1" x-show="{{ $several }}">
        @foreach (MarkAsk::severalLabels() as $do => $label)
            <button type="button" class="{{ $chip }} px-2.5" x-bind:class="{{ $look($is($do)) }}" x-bind:aria-pressed="({{ $is($do) }}).toString()"
                x-on:click="{{ $press($is($do), "{$model} = '{$do}'") }}">{{ $label }}</button>
        @endforeach
    </div>
</div>
