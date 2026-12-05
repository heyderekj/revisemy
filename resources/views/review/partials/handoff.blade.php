{{-- Opened from the feedback footer or immediately after requesting changes. --}}
<flux:modal
    name="review-handoff"
    class="w-full max-w-md motion-reduce:!transition-none motion-reduce:backdrop:!transition-none"
    x-data="{ asked: false }"
    x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'review-handoff-title')"
    x-on:handoff-ready.window="asked = !! $event.detail?.asked; $dispatch('modal-show', { name: 'review-handoff' })"
    x-on:rm-copy-prompt.window="$dispatch('modal-close', { name: 'review-handoff' })"
>
    <flux:heading size="lg" id="review-handoff-title" class="pr-8" x-text="asked ? 'Changes requested' : 'Hand this to your agent'">Hand this to your agent</flux:heading>
    <p class="mt-1 text-sm text-pretty text-muted-foreground">The first agent to open this link gets the review and its marks.</p>
    <x-handoff-actions :review="$review" class="mt-4" />
</flux:modal>
