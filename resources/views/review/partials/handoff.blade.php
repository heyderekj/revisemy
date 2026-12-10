{{-- Send to your agent: the one place a review's marks leave the page for
     an AI chat. Opened from the foot of the marks drawer, and on its own
     right after the owner sends changes on a review made on the site.
     Any `rm-handoff` event opens it. --}}
@php
    $awaitingAgent = $review->isAwaitingAgent();
    $holder = $review->handed_off_to ?: 'Your agent';
@endphp

<flux:modal
    name="review-handoff"
    class="w-full max-w-md motion-reduce:!transition-none motion-reduce:backdrop:!transition-none"
    x-data="{ asked: false }"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'review-handoff-title')"
    x-on:handoff-ready.window="asked = !! $event.detail?.asked; $dispatch('modal-show', { name: 'review-handoff' }); $dispatch('rm-handoff-open')"
    x-on:rm-handoff.window="asked = false; $dispatch('modal-show', { name: 'review-handoff' }); $dispatch('rm-handoff-open')"
>
    @if ($awaitingAgent)
        <flux:heading size="lg" id="review-handoff-title" class="pr-8" x-text="asked ? 'Changes sent. Now hand them over' : 'Send to your agent'">Send to your agent</flux:heading>
        <p class="mt-1 text-sm text-pretty text-muted-foreground">Paste the prompt into any AI chat. It has every open mark, the element it sits on and a picture of the spot.</p>
    @else
        <flux:heading size="lg" id="review-handoff-title" class="pr-8">{{ $review->origin === \App\Models\Review::ORIGIN_WEB ? $holder.' has this review' : 'Send to your agent' }}</flux:heading>
        <p class="mt-1 text-sm text-pretty text-muted-foreground">
            {{ $review->origin === \App\Models\Review::ORIGIN_WEB ? 'It sees your marks the next time it checks.' : 'Your agent sees your marks the next time it checks.' }}
            If that chat has ended, paste this into a new one.
        </p>
    @endif
    <x-handoff-actions :review="$review" class="mt-4" />
</flux:modal>
