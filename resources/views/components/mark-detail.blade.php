{{-- One mark, opened: the crop of where it sits, what was said, the part of
     the page, suggested copy and answer, before/after, and what happened.
     Shared by the review page's mark popover and the board's mark sheet.
     Each caller brings its own buttons and reply box (slots), since those
     call its own Livewire methods. The inline review draws the same from
     mcp/partials/mark-detail. --}}
@props(['mark', 'ownerView' => true, 'context' => null, 'compact' => false, 'compare' => false, 'referenceAction' => null, 'selectedReferences' => [], 'referenceMarkId' => null, 'sizesAction' => null])

<div {{ $attributes->class(['min-w-0', 'space-y-4' => ! $compact]) }}>
    @if ($compare && $mark->screenshot && $mark->afterScreenshot)
        <x-mark-comparison :mark="$mark" wire:key="mark-comparison-{{ $mark->id }}-{{ $mark->after_screenshot_id }}" />
    @elseif ($mark->screenshot && ! $compact)
        <x-mark-focus-preview :mark="$mark" />
    @endif

    <dl @class(['space-y-3 text-sm', 'rounded-xl bg-card p-4 sm:p-5' => ! $compact])>
        <div>
            <dt @class(['text-xs text-muted-foreground', 'sr-only' => $compact])>Feedback</dt>
            <dd @class(['leading-relaxed text-pretty whitespace-pre-line text-zinc-800', 'text-[15px]' => $compact, 'mt-1 sm:text-[15px]' => ! $compact])>{{ $mark->body }}</dd>
            <x-element-reference-chips :references="$mark->element_references" class="mt-2" />
        </div>
        @if ($mark->pdf_anchor)
            <div>
                <dt class="text-xs font-medium text-muted-foreground">Selected text · Page {{ $mark->pdf_anchor['page'] }}</dt>
                <dd class="mt-1 border-l-2 border-key px-2 text-sm text-zinc-700">{{ $mark->pdf_anchor['quote'] }}</dd>
            </div>
        @endif
        @if (isset($mark->pointing['words']))
            <div>
                <dt class="text-xs font-medium text-muted-foreground">Selected text</dt>
                <dd class="mt-1 border-l-2 border-key px-2 text-sm text-zinc-700">{{ $mark->pointing['words']['quote'] }}</dd>
            </div>
        @elseif (isset($mark->pointing['whole']))
            <div><dt class="text-xs font-medium text-muted-foreground">On the whole page</dt></div>
        @endif
        @if ($sizes = $mark->pointing['sizes'] ?? null)
            <div>
                <dt class="sr-only">Screen sizes</dt>
                <dd class="flex items-center gap-1 text-xs text-muted-foreground" data-mark-sizes>
                    {{ \App\Support\MarkSizes::says($sizes) }}
                    @if ($sizesAction)
                        <button type="button" class="h-9 rounded-md px-1.5 font-medium text-zinc-700 transition-colors hover:bg-chip hover:text-zinc-900 md:h-6"
                            wire:click="{{ $sizesAction }}({{ $mark->id }}, {{ $sizes['also'] === [] ? 'true' : 'false' }})">{{ $sizes['also'] === [] ? 'Every size' : 'Only '.$sizes['from'] }}</button>
                    @endif
                </dd>
            </div>
        @endif
        @if ($mark->example)
            <div>
                <dt class="text-xs text-muted-foreground">Example</dt>
                <dd class="mt-1"><a href="{{ $mark->example->url() }}" target="_blank" rel="noopener" class="inline-block max-w-full"><img src="{{ $mark->example->url() }}" alt="The example added to this mark" loading="lazy" class="max-h-40 max-w-full rounded-lg bg-white object-contain ring-1 ring-black/[0.07]"></a></dd>
            </div>
        @endif
        @if ($mark->suggested_copy)
            <div>
                <dt class="text-xs text-muted-foreground">Suggested copy</dt>
                <dd class="mt-1 rounded-lg bg-well px-2.5 py-1.5 font-mono text-xs leading-relaxed text-zinc-700">{{ $mark->suggested_copy }}</dd>
            </div>
        @endif
        @if ($mark->question_answer)
            <div>
                <dt class="text-xs text-muted-foreground">Answer</dt>
                <dd class="mt-1 rounded-lg bg-sky-50 px-2.5 py-1.5 text-xs leading-relaxed text-sky-900">{{ $mark->question_answer }}</dd>
            </div>
        @endif
        @if ($mark->target && ! $compact)
            <div>
                <dt class="text-xs text-muted-foreground">On the page</dt>
                <dd class="mt-1 space-y-1.5">
                    <x-element-chip :target="$mark->target" />
                    <x-element-inspect :target="$mark->target" :screenshot="$mark->screenshot" :reference-action="$referenceAction" :selected-references="$selectedReferences" :mark-id="$referenceMarkId" />
                </dd>
            </div>
        @endif
        @if ($context)
            <div>
                <dt class="text-xs text-muted-foreground">What to look at</dt>
                <dd class="mt-1 whitespace-pre-wrap text-pretty text-zinc-700">{{ $context }}</dd>
            </div>
        @endif
        @if ($mark->afterScreenshot && ! $compare)
            <div>
                <dt class="text-xs text-muted-foreground">Before / after</dt>
                <dd class="mt-1"><x-mark-before-after :mark="$mark" /></dd>
            </div>
        @endif
    </dl>

    {{-- The mark sits right beside its place on the shot, so the words lead and the rest waits. --}}
    @if ($compact && ($mark->target || $mark->screenshot))
        <details wire:ignore.self class="group/details mt-1 text-xs" data-mark-details>
            <summary class="flex w-fit cursor-pointer list-none items-center gap-1 rounded-md py-1.5 font-medium text-muted-foreground transition-colors hover:text-zinc-900 max-md:min-h-10 [&::-webkit-details-marker]:hidden">
                Details
                <flux:icon.chevron-down variant="micro" class="size-3.5 text-zinc-400 transition group-open/details:rotate-180" />
            </summary>
            <div class="space-y-1.5 pt-1">
                @if ($mark->screenshot)
                    <x-mark-focus-preview :mark="$mark" compact />
                @endif
                @if ($mark->target)
                    <x-element-chip :target="$mark->target" />
                    <x-element-inspect :target="$mark->target" :screenshot="$mark->screenshot" :reference-action="$referenceAction" :selected-references="$selectedReferences" :mark-id="$referenceMarkId" quiet />
                @endif
            </div>
        </details>
    @endif

    {{ $slot }}
</div>
