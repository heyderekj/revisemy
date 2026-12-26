{{-- A guest's way to say they've looked it over: the owner sees who
     finished and how many suggestions they left (Review::recordGuestFinish).
     After that, a quiet way to a review of their own. --}}
@if ($review->allowsGuestAccess() && $review->isOpenForFeedback())
    <footer
        class="relative z-10 mx-auto mb-2 w-[calc(100%-1.5rem)] max-w-2xl shrink-0 rounded-2xl bg-raised lg:m-0 lg:w-full lg:max-w-none lg:rounded-none lg:border-t lg:border-border lg:bg-transparent lg:p-3"
        x-bind:class="{ 'max-lg:p-2 max-lg:ring-1 max-lg:ring-border max-lg:shadow-sm': $store.rmPanel.open }"
        data-guest-actions
    >
        @if ($guestFinished)
            <div class="px-2 py-1.5" role="status">
                <p class="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                    <flux:icon.check-circle variant="micro" class="size-4 shrink-0 text-done-ink" />
                    Thanks, {{ $guestName }}
                </p>
                <p class="mt-0.5 text-xs text-pretty text-muted-foreground">The owner can see you’re done. You can still add a suggestion.</p>
                <a href="{{ route('reviews.new') }}" class="link mt-1.5 inline-block text-xs" onclick="if(window.fathom)fathom.trackEvent('Guest start review after done')">Start a review of your own</a>
            </div>
        @else
            <button
                type="button"
                x-on:click="$dispatch('modal-show', { name: 'guest-finish' })"
                aria-haspopup="dialog"
                class="flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-well px-3 text-sm font-semibold text-foreground transition-colors hover:bg-chip focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key lg:min-h-10"
            >
                <flux:icon.check variant="micro" class="size-4 shrink-0" /> I’m done
            </button>
        @endif
    </footer>

    <flux:modal name="guest-finish" class="w-full max-w-sm">
            <form class="space-y-3" wire:submit="finishGuestPass">
                <div>
                    <flux:heading size="lg">Tell them you’re done</flux:heading>
                    <p class="mt-1 text-sm text-pretty text-muted-foreground">The owner sees your name beside your suggestions, so they know you’ve looked it over.</p>
                </div>
                <flux:input
                    wire:model="guestName"
                    label="Your name"
                    maxlength="40"
                    x-data
                    x-init="if (! $wire.guestName) { $wire.guestName = localStorage.getItem('revisemy_guest_name') || '' }"
                    x-on:change="if ($event.target.value) { localStorage.setItem('revisemy_guest_name', $event.target.value) }"
                />
                <flux:button type="submit" variant="primary" class="w-full">I’m done</flux:button>
            </form>
        </flux:modal>
@endif
