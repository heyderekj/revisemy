{{-- What the agent asked on a mark, with its answers to tap, right above the
     box for saying something else. Gone once somebody replies. The inline
     review draws the answers in its timeline (mcp/partials/mark-timeline). --}}
@props(['mark'])
@if ($mark->needsAnswer())
    @php($question = $mark->comments->last())
    <div {{ $attributes }} data-mark-question>
        <p class="line-clamp-3 text-sm leading-relaxed text-pretty text-zinc-800"><x-agent-tag class="mr-1.5 align-middle" />{{ $question->body }}</p>
        <div class="mt-1.5 flex flex-wrap gap-1.5" role="group" aria-label="Answer your agent">
            @foreach ($question->options as $at => $option)
                <button type="button" wire:click="pickOption({{ $mark->id }}, {{ $question->id }}, {{ $at }})" wire:loading.attr="disabled"
                    class="min-h-11 rounded-xl bg-raised px-3 py-1.5 text-left text-sm font-medium text-zinc-900 ring-1 ring-border transition-colors ring-inset hover:bg-chip focus-visible:outline-2 focus-visible:outline-key md:min-h-8">{{ $option }}</button>
            @endforeach
        </div>
    </div>
@endif
