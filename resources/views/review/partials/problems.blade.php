{{-- What the capture found broken on this shot (PageProblems). Owner only.
     Mark one and it joins the marks; the agent gets the rest either way. --}}
@php($canMark = $review->isOpenForFeedback())
@php($unmarked = collect($problems)->whereNull('mark'))
<div class="mb-5" data-problems>
    <div class="mb-2 flex min-h-7 items-center justify-between gap-2">
        <h3 class="text-xs font-medium text-zinc-700">Found on this page</h3>
        @if ($canMark && $unmarked->count() > 1)
            <button type="button" class="relative tap link text-xs" wire:click="markProblem(null)" wire:loading.attr="disabled" wire:target="markProblem">Mark all {{ $unmarked->count() }}</button>
        @endif
    </div>
    <ul class="divide-y divide-border rounded-xl bg-raised shadow-xs ring-1 ring-black/[0.04]">
        @foreach ($problems as $problem)
            <li class="flex items-start gap-3 p-3" wire:key="problem-{{ $problem['key'] }}">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-zinc-900">{{ $problem['title'] }}</p>
                    <p class="text-xs leading-relaxed text-muted-foreground [overflow-wrap:anywhere]">{{ $problem['detail'] }}</p>
                </div>
                @if ($problem['mark'] !== null)
                    <span class="inline-flex h-7 shrink-0 items-center text-xs text-muted-foreground">Marked M{{ $problem['mark'] }}</span>
                @elseif ($canMark)
                    <button
                        type="button"
                        wire:click="markProblem('{{ $problem['key'] }}')"
                        wire:loading.attr="disabled"
                        wire:target="markProblem"
                        aria-label="Mark it: {{ $problem['title'] }}"
                        class="relative tap inline-flex h-7 shrink-0 items-center rounded-full bg-chip px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-chip-hover disabled:opacity-50"
                    >Mark it</button>
                @endif
            </li>
        @endforeach
    </ul>
</div>
