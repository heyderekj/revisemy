    @if ($mode === 'guest' && ! $review->allowsGuestAccess())
        <header class="shrink-0 bg-well px-3 py-2">
            <a href="/" class="inline-flex" aria-label="ReviseMy home"><x-revisemy-logo size="sm" /></a>
        </header>
    @else
    <header class="relative z-40 shrink-0 bg-well">
        <div class="flex items-center gap-2 px-3 py-1.5 sm:gap-3 md:pr-2 md:pl-6">
            <div class="flex shrink-0 items-center gap-1">
                <a href="/" class="relative tap inline-flex shrink-0 items-center hover:opacity-90" aria-label="ReviseMy home">
                    <x-revisemy-logo size="sm" />
                </a>
                @if ($this->canListReviews())
                    <a href="/reviews" class="relative tap inline-flex size-8 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-chip hover:text-zinc-900" aria-label="Your reviews">
                        <flux:icon.queue-list variant="micro" class="size-4" />
                        <span class="sr-only">Your reviews</span>
                    </a>
                @endif
            </div>

            <div class="min-w-0 flex-1">
                @if ($editingTitle && $this->isOwner() && $review->isOpenForFeedback())
                    <div class="flex min-w-0 items-center gap-1" wire:key="title-editor">
                        <h1 class="sr-only">{{ $review->title }}</h1>
                        <input
                            type="text"
                            wire:model="titleDraft"
                            maxlength="200"
                            class="min-w-0 flex-1 rounded-md bg-raised px-1.5 text-base font-semibold text-zinc-900 outline-none focus-visible:ring-2 focus-visible:ring-key/60"
                            x-data
                            x-init="$el.focus(); $el.select()"
                            x-on:keydown.enter.prevent="$wire.saveTitle()"
                            x-on:keydown.escape.prevent="$wire.cancelEditTitle()"
                            x-on:blur="$wire.blurSaveTitle()"
                            aria-label="Review title"
                        />
                        <button type="button" wire:click="saveTitle" x-on:mousedown.prevent
                            class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-zinc-900 hover:bg-chip" aria-label="Save title">
                            <flux:icon.check variant="micro" class="size-3.5" />
                        </button>
                        <button type="button" wire:click="cancelEditTitle" x-on:mousedown.prevent
                            class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-zinc-500 hover:bg-chip" aria-label="Cancel">
                            <flux:icon.x-mark variant="micro" class="size-3.5" />
                        </button>
                    </div>
                @else
                    <h1 class="min-w-0 truncate text-[15px] leading-[1.125rem] font-semibold tracking-tight text-zinc-900" wire:key="review-title">
                        @if ($this->isOwner() && $review->isOpenForFeedback())
                            <button type="button" wire:click="startEditTitle"
                                class="block max-w-full truncate rounded text-left hover:text-zinc-600 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key"
                                title="Edit title: {{ $review->title }}">{{ $review->title }}</button>
                        @else
                            {{ $review->title }}
                        @endif
                    </h1>
                @endif

                @php
                    $openUntil = $this->isOwner() ? $review->openUntil() : $review->guestAccessUntil();
                    $closingSoon = $openUntil?->lt(now()->addHours(48));
                    $domain = $review->sourceKind() === \App\Models\Review::SOURCE_URL ? $review->sourceDomain() : null;
                    $source = $domain ?: $review->sourceKindLabel();
                    $siteUrl = $domain && preg_match('#^https?://#i', $review->page_url ?? '') ? $review->page_url : null;
                    $titled = $domain && strcasecmp(trim($review->title), $domain) === 0;
                    $capture = $this->activeScreenshot;
                    $captureStatus = $capture?->captureQuality()['status'] ?? null;
                    $captureState = $review->screenshots->count() === 1 ? ($capture?->meta['state'] ?? null) : null;
                    $captureLabel = match ($captureStatus) {
                        'failed' => 'Capture failed',
                        'partial' => 'Partial capture',
                        'unverified' => 'Capture unverified',
                        default => null,
                    };
                    $captureIcon = match ($captureStatus) {
                        'failed' => 'x-circle',
                        'partial' => 'exclamation-triangle',
                        default => 'question-mark-circle',
                    };
                @endphp
                <div class="flex min-w-0 items-center gap-2.5 whitespace-nowrap text-xs leading-4 text-muted-foreground">
                    @if ($openUntil)
                        @php($localDeadline = $openUntil->timezone(config('app.timezone')))
                        <time
                            datetime="{{ $openUntil->toIso8601String() }}"
                            title="{{ $localDeadline->toDayDateTimeString() }}"
                            @class([
                                'inline-flex shrink-0 items-center gap-1 tabular-nums',
                                'font-medium text-attention-ink' => $closingSoon,
                            ])
                        >
                            <flux:icon.clock variant="micro" class="size-3.5" />
                            {{-- Phones keep just the date, so the status has room for its word. --}}
                            <span><span class="max-sm:sr-only">{{ $this->isOwner() ? 'Open until' : 'Guest access until' }} </span>{{ $localDeadline->format('M j') }}</span>
                        </time>
                    @endif
                    @if ($this->isOwner())
                        @include('review.partials.status-menu', ['showDecisionActions' => false, 'quiet' => true])
                    @elseif (! $review->isOpenForFeedback())
                        <span class="inline-flex shrink-0" title="{{ $review->statusTag()['label'] }}">
                            @include('review.partials.status-icon')
                            <span class="sr-only">{{ $review->statusTag()['label'] }}</span>
                        </span>
                    @endif
                    @if ($review->pass > 1)
                        <span class="hidden shrink-0 sm:inline">Pass {{ $review->pass }}</span>
                    @endif
                    {{-- The source, and for a live page the way back to it. --}}
                    @if ($siteUrl)
                        {{-- Phones drop it when the title already names the site, so the status keeps its words. --}}
                        <a href="{{ $siteUrl }}" target="_blank" rel="noopener noreferrer"
                            class="group {{ $titled ? 'max-sm:hidden' : '' }} inline-flex min-w-0 items-center gap-0.5 rounded transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-key"
                            aria-label="Open live site: {{ $domain }}" title="Open {{ $review->page_url }}">
                            <span class="truncate">{{ $titled ? 'Open site' : $domain }}</span>
                            <flux:icon.arrow-up-right variant="micro" class="size-3 shrink-0 opacity-60 group-hover:opacity-100" />
                        </a>
                    @else
                        <span class="hidden min-w-0 truncate sm:inline" title="{{ $source }}">{{ $source }}</span>
                    @endif
                    @if ($captureState)
                        <span class="min-w-0 truncate" title="{{ $captureState }}">{{ $captureState }}</span>
                    @endif
                    {{-- Only when something's off: a capture that worked says nothing. --}}
                    @if ($captureLabel)
                        <span data-capture-status role="status" title="{{ $captureLabel }}" @class([
                            'inline-flex shrink-0',
                            'text-problem-ink' => $captureStatus === 'failed',
                            'text-attention-ink' => in_array($captureStatus, ['partial', 'unverified'], true),
                        ])>
                            <span class="sr-only">{{ $captureLabel }}</span>
                            <span wire:key="capture-status-icon-{{ $captureStatus }}" class="rm-status-icon inline-flex" aria-hidden="true">
                                <flux:icon :name="$captureIcon" variant="micro" class="size-4" />
                            </span>
                        </span>
                    @endif
                </div>
            </div>

            @if ($mode !== 'guest' && $this->isOwner())
                <x-review-board-switch :review="$review" active="review" :count="$this->openMarkCount()" />
            @endif
            @if ($mode === 'guest')
                <div class="flex shrink-0 items-center gap-3">
                    @if ($review->allowsGuestAccess())
                        <x-signal-tag>Guest</x-signal-tag>
                    @endif
                    {{-- A guest's way to a review of their own. Quiet, and no account. --}}
                    <a
                        href="{{ route('reviews.new') }}"
                        class="relative tap inline-flex shrink-0 items-center gap-1 text-xs text-muted-foreground transition-colors hover:text-zinc-900"
                        aria-label="Start your own review"
                        onclick="if(window.fathom)fathom.trackEvent('Guest start review')"
                    >
                        <flux:icon.plus variant="micro" class="size-4 sm:hidden" />
                        <span class="hidden sm:inline">Start your own review</span>
                    </a>
                </div>
            @elseif ($this->isOwner())
                <div class="flex shrink-0 flex-nowrap items-center justify-end gap-2">
                    @include('review.partials.share')
                </div>
            @endif
        </div>
        {{-- A guest arriving from a link: what this is and what to do, once. --}}
        @if ($mode === 'guest' && $review->allowsGuestAccess() && $review->isOpenForFeedback())
            <div
                x-data="{ shown: (() => { try { return ! localStorage.getItem(@js('rm-guest-welcome-'.$review->public_id)); } catch (e) { return true; } })() }"
                x-show="shown"
                x-cloak
                class="mx-3 mb-2 flex items-start gap-2 rounded-xl bg-raised px-3 py-2 text-sm ring-1 ring-border md:mx-6"
                data-guest-welcome
            >
                <p class="min-w-0 flex-1 text-pretty text-muted-foreground">
                    <span class="font-medium text-foreground">You’re invited to give feedback.</span>
                    Point at anything that needs work, then choose I’m done.
                </p>
                <button type="button" class="relative tap -mr-1 flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-chip hover:text-foreground"
                    aria-label="Dismiss"
                    x-on:click="shown = false; try { localStorage.setItem(@js('rm-guest-welcome-'.$review->public_id), '1') } catch (e) {}">
                    <flux:icon.x-mark variant="micro" class="size-4" />
                </button>
            </div>
        @endif
    </header>
    @endif
