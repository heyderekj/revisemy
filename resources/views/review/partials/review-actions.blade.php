@php($canDecide = $this->showDecisionNote())
@php($awaitingAgent = $review->isAwaitingAgent())
@php($handedOff = $review->origin === \App\Models\Review::ORIGIN_WEB && ! $awaitingAgent)
@php($hasWork = \App\Support\MarkBrief::workCount($review) > 0)
{{-- With open marks, sending them is the next step, so it leads and Approve steps back. --}}
@php($sendLeads = $canDecide && $hasWork)
@php($hasHandoff = $awaitingAgent || $handedOff || $hasWork)

@if ($canDecide || $hasHandoff)
    <footer
        @class([
            'relative z-10 mx-auto mb-2 w-[calc(100%-1.5rem)] max-w-2xl shrink-0 rounded-2xl bg-raised lg:m-0 lg:w-full lg:max-w-none lg:rounded-none lg:border-t lg:border-border lg:bg-transparent lg:p-3',
            'max-lg:hidden' => ! $canDecide,
        ])
        x-bind:class="{
            'max-lg:hidden': @js(! $canDecide) && ! $store.rmPanel.open,
            'max-lg:p-2 max-lg:ring-1 max-lg:ring-border max-lg:shadow-sm': $store.rmPanel.open,
        }"
        data-drawer-handoff
        @if ($awaitingAgent) data-handoff="waiting" @endif
    >
        @if ($handedOff)
            <p class="flex items-center gap-1.5 px-2 pb-2 text-xs text-muted-foreground {{ $canDecide ? '' : 'pt-1' }}" title="{{ $review->handed_off_at?->diffForHumans() }}" data-handoff="taken">
                <flux:icon.check-circle variant="micro" class="size-4 shrink-0 text-done-ink" />
                {{ $review->handed_off_to ?: 'Your agent' }} has this review
            </p>
        @endif

        {{-- Once decided, or with nothing to decide yet: the way to hand the marks over. --}}
        @if (! $sendLeads && ($awaitingAgent || $hasWork))
            <div
                class="max-lg:hidden {{ $canDecide ? 'mb-2 border-b border-border pb-2' : '' }}"
                x-bind:class="{ 'max-lg:hidden': ! $store.rmPanel.open }"
            >
                <button
                    type="button"
                    class="flex min-h-10 w-full items-center gap-2 rounded-xl bg-well px-3 py-2 text-left text-sm font-semibold text-foreground transition-colors hover:bg-chip focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key"
                    x-on:click="$dispatch('rm-handoff')"
                    aria-haspopup="dialog"
                >
                    <flux:icon.paper-airplane variant="micro" class="size-4 shrink-0 text-muted-foreground" />
                    <span class="flex-1">{{ $hasWork ? 'Copy prompt for your agent' : 'Send to your agent' }}</span>
                    <flux:icon.chevron-right variant="micro" class="size-4 shrink-0 text-muted-foreground" />
                </button>
            </div>
        @endif

        @if ($canDecide)
            <div class="grid {{ $sendLeads ? 'grid-cols-[auto_minmax(0,1fr)_minmax(max-content,1.25fr)]' : 'grid-cols-[auto_minmax(0,1.25fr)_minmax(0,1fr)]' }} gap-1.5">
                <button
                    type="button"
                    x-on:click="$dispatch('modal-show', { name: 'review-decision-note' })"
                    class="inline-flex size-11 items-center justify-center rounded-xl bg-well text-muted-foreground transition-colors hover:bg-chip hover:text-foreground focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key lg:size-10"
                    aria-label="Add a note for your agent"
                    aria-haspopup="dialog"
                    title="Add a note for your agent"
                >
                    <flux:icon.pencil-square variant="micro" class="size-4" />
                </button>
                @if ($sendLeads)
                    <button
                        type="button"
                        x-on:click="$dispatch('rm-decide', { kind: 'approve' })"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-well px-2 text-sm font-semibold text-foreground transition-colors hover:bg-chip focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key lg:min-h-10"
                    >
                        <flux:icon.check variant="micro" class="size-4 shrink-0" /> Approve
                    </button>
                    <button
                        type="button"
                        x-on:click="$dispatch('rm-decide', { kind: 'changes' })"
                        class="btn-lit inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-2.5 text-sm font-semibold whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-key lg:min-h-10"
                        title="Ask for changes and hand your marks to your agent"
                    >
                        <flux:icon.paper-airplane variant="micro" class="size-4 shrink-0" /> Send to agent
                    </button>
                @else
                    <button
                        type="button"
                        x-on:click="$dispatch('rm-decide', { kind: 'changes' })"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-well px-2 text-sm font-semibold text-foreground transition-colors hover:bg-chip focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key lg:min-h-10"
                    >
                        <flux:icon.arrow-uturn-left variant="micro" class="size-4 shrink-0" /> Ask for changes
                    </button>
                    <button
                        type="button"
                        x-on:click="$dispatch('rm-decide', { kind: 'approve' })"
                        class="btn-lit inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-2 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-key lg:min-h-10"
                    >
                        <flux:icon.check variant="micro" class="size-4 shrink-0" /> Approve
                    </button>
                @endif
            </div>
        @endif
    </footer>
@endif

@if ($canDecide)
    <flux:modal name="review-decision-note" class="w-full max-w-md">
        <div class="space-y-3">
            <flux:heading size="lg">Note for your agent</flux:heading>
            <flux:textarea wire:model="decisionNote" rows="3" label="Decision note" />
            <flux:modal.close><flux:button variant="primary">Done</flux:button></flux:modal.close>
        </div>
    </flux:modal>
@endif

@if ($hasHandoff)
    @include('review.partials.handoff')
@endif
