@php
    $guestUntil = $review->guestAccessUntil();
@endphp

<flux:modal.trigger name="share-review"
    x-init="if (new URLSearchParams(location.search).get('share') === '1') $nextTick(() => $dispatch('modal-show', { name: 'share-review' }))">
    {{-- A plain button: Flux keeps text padding for the label phones hide, which left a gap beside the icon. --}}
    <button type="button" aria-label="Share"
        class="relative tap inline-flex size-8 shrink-0 items-center justify-center gap-1.5 rounded-full bg-chip text-sm font-medium text-zinc-800 transition-colors hover:bg-chip-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-key sm:w-auto sm:px-3">
        <flux:icon.link variant="micro" class="size-4" />
        <span class="hidden sm:inline">Share</span>
    </button>
</flux:modal.trigger>

<flux:modal name="share-review" class="w-full max-w-md">
    <div
        class="space-y-4"
        x-data="{
            status: '',
            async copyLink() {
                const input = this.$refs.guestLink;
                try {
                    await navigator.clipboard.writeText(input.value);
                    this.status = 'Guest link copied';
                } catch {
                    input.focus();
                    input.select();
                    this.status = 'Copy the selected link to share it.';
                }
            },
        }"
        x-on:share-url-updated.window="status = 'New guest link ready'"
    >
        <flux:heading size="lg">Share review</flux:heading>
        <button type="button" wire:click="startFeedbackRequest"
            class="flex w-full items-center gap-3 rounded-xl border border-border bg-well px-3 py-2.5 text-left hover:bg-chip">
            <flux:icon.envelope variant="mini" class="shrink-0 text-muted-foreground" />
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium text-zinc-900">Request feedback</span>
                <span class="block text-xs text-muted-foreground">Ask a question with a personal link.</span>
            </span>
            <flux:icon.chevron-right variant="micro" class="shrink-0 text-muted-foreground" />
        </button>
        <div>
            <label for="guest-link" class="text-sm font-medium">Guest link</label>
            <div class="mt-1.5 flex gap-2">
                <input
                    id="guest-link"
                    x-ref="guestLink"
                    class="min-w-0 flex-1 rounded-lg border border-border bg-well px-3 text-base text-zinc-700 sm:text-sm"
                    type="url"
                    value="{{ $review->shareUrl() }}"
                    readonly
                    x-on:focus="$el.select()"
                >
                <flux:button variant="primary" x-on:click="copyLink()" :disabled="! $review->allowsGuestAccess()">Copy link</flux:button>
            </div>
            <p class="mt-1.5 text-xs text-muted-foreground">
                @if ($review->isExpired())
                    This review has expired.
                @elseif ($review->isShareLinkExpired())
                    This link has expired. Change the expiry or generate a new link.
                @elseif ($guestUntil)
                    Anyone with the link can open the review until {{ $guestUntil->timezone(config('app.timezone'))->toFormattedDateString() }}.
                @else
                    Anyone with the link can open the review.
                @endif
            </p>
            <span role="status" class="text-xs text-muted-foreground" x-show="status" x-text="status"></span>
        </div>

        @unless ($review->isExpired())
            @php
                $tz = config('app.timezone');
                $expiryChoice = $review->shareExpiryChoice();
                $chip = 'inline-flex h-8 items-center rounded-full px-3 text-sm font-medium transition-colors';
                $chipOn = 'bg-foreground text-background';
                $chipOff = 'bg-chip text-zinc-700 hover:bg-chip-hover';
            @endphp
            <div class="space-y-2 border-t border-border pt-3" role="group" aria-labelledby="guest-expiry-label">
                <p id="guest-expiry-label" class="text-sm font-medium">Link expiry</p>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($review->shareExpiryOptions() as $preset => $days)
                        <button type="button" wire:click="setShareExpiry('{{ $preset }}')" aria-pressed="{{ $expiryChoice === $preset ? 'true' : 'false' }}"
                            class="{{ $chip }} {{ $expiryChoice === $preset ? $chipOn : $chipOff }}">{{ $days }} days</button>
                    @endforeach
                    <button type="button" wire:click="setShareExpiry('never')" aria-pressed="{{ $expiryChoice === 'review' ? 'true' : 'false' }}"
                        class="{{ $chip }} {{ $expiryChoice === 'review' ? $chipOn : $chipOff }}">{{ $review->expires_at ? 'When the review closes' : 'Never' }}</button>
                    <input id="guest-expiry" type="date" aria-label="Guest link ends on"
                        wire:key="guest-expiry-{{ $guestUntil?->timestamp ?? 'none' }}"
                        class="h-8 rounded-full border px-3 text-base sm:text-sm {{ $expiryChoice === 'date' ? 'border-foreground bg-well' : 'border-border bg-well' }}"
                        min="{{ now()->timezone($tz)->format('Y-m-d') }}"
                        @if ($review->expires_at) max="{{ $review->expires_at->timezone($tz)->format('Y-m-d') }}" @endif
                        value="{{ $guestUntil?->timezone($tz)->format('Y-m-d') }}"
                        x-on:change.debounce.600ms="if ($el.value && $el.validity.valid) $wire.setShareExpiryDate($el.value)"
                        x-on:blur="if (! $el.validity.valid) $el.value = $el.defaultValue"
                    >
                </div>
                <flux:error name="shareExpiryDate" />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
                <flux:button size="sm" variant="ghost" wire:click="toggleComments">
                    {{ $review->allowsComments() ? 'Turn off comments and reactions' : 'Turn on comments and reactions' }}
                </flux:button>
                <flux:button size="sm" variant="ghost" wire:click="regenerateShareToken" wire:confirm="Generate a new guest link? The current link will stop working.">New link</flux:button>
            </div>
        @endunless
    </div>
</flux:modal>
