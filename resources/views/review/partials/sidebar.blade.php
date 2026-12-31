{{-- Marks cover the pass. Hints follow the selected screenshot. --}}
@php($rows = $this->listedMarks)
@php($openRows = $rows->reject(fn ($row) => $row['mark']->isSettled())->values())
@php($doneRows = $rows->filter(fn ($row) => $row['mark']->isSettled())->values())
@php($parent = $mode === 'owner' ? $review->parent : null)
@php($previousMarks = $parent ? $parent->screenshots->flatMap->annotations->sortBy(fn ($p) => [$p->listRank(), $p->number])->values() : collect())
@php($awaitingCount = $mode === 'owner' && $this->canManageMarks() ? $this->awaitingVerificationMarks()->count() : 0)
@php($earlierPasses = $mode === 'owner' ? collect($this->passLedgerEntries())->reject(fn ($e) => $e['is_current'])->values() : collect())
@php($secondOpinionCount = $mode === 'owner' ? $this->openSecondOpinion->count() : 0)
@php($guestCount = $this->openGuestSuggestions->count())
@php($hintCount = $secondOpinionCount + $guestCount)
@php($hints = $this->visibleHints())
@php($problems = $this->problems())
@php($status = $shot?->second_opinion_status ?? 'idle')

<aside
    aria-labelledby="review-feedback-title"
    class="relative flex max-h-[72%] min-h-0 min-w-0 shrink-0 flex-col border-t border-border bg-background pb-[env(safe-area-inset-bottom)] lg:my-2 lg:mr-2 lg:max-h-none lg:w-[clamp(21rem,27vw,25rem)] lg:rounded-2xl lg:border lg:pb-0 lg:shadow-sm"
    x-data="{
        {{-- Feedback from a site's widget is all suggestions until some are kept. --}}
        tab: @js($mode === 'owner' && $review->origin === \App\Models\Review::ORIGIN_WIDGET && $rows->isEmpty() ? 'hints' : 'marks'),
        panels: { previous: false, done: false },
        init() {
            this.$watch(() => this.$store.rmFocus.mark, (id) => this.revealMark(id));
            this.$watch(() => this.$store.rmFocus.finding, (id) => {
                if (! id) return;
                this.selectTab('hints');
                this.$store.rmPanel.open = true;
                this.$nextTick(() => document.getElementById('fb-finding-' + id)?.scrollIntoView({ block: 'nearest' }));
            });
            this.revealMark(this.$store.rmFocus.mark);
        },
        revealMark(id) {
            if (! id) return;
            this.selectTab('marks');
            this.$nextTick(() => {
                const mark = document.getElementById('fb-mark-' + id);
                if (mark?.closest('[data-done-marks]')) this.panels.done = true;
                this.$nextTick(() => mark?.scrollIntoView({ block: 'nearest' }));
            });
        },
        selectTab(tab) {
            if (this.tab === tab) return;
            this.tab = tab;
            this.$refs.feedbackList.scrollTop = 0;
            if (tab === 'marks') this.$store.rmFocus.finding = null;
        },
        tabKeys(event) {
            if (! ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const tabs = Array.from(event.currentTarget.querySelectorAll('[role=tab]'));
            const current = tabs.indexOf(event.target);
            const next = event.key === 'Home' ? 0
                : event.key === 'End' ? tabs.length - 1
                : (current + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
            tabs[next].click();
            tabs[next].focus();
        },
    }"
    x-on:keydown.escape="if ($store.rmPanel.minimize()) { $event.stopPropagation(); $refs.feedbackToggle.focus(); }"
    x-bind:class="{ 'max-lg:max-h-full': $store.rmPanel.full && $store.rmPanel.open }"
    data-drawer
>
    <h2 id="review-feedback-title" class="sr-only lg:not-sr-only lg:px-4 lg:pb-2 lg:pt-3 lg:text-base lg:font-semibold">Feedback</h2>

    {{-- Phones: pull this row up or down and the drawer follows, resting at closed, half or full (touch.js). --}}
    <div class="relative mx-auto flex w-full max-w-2xl shrink-0 touch-none items-center lg:hidden" data-sheet-handle>
        <span aria-hidden="true" class="pointer-events-none absolute top-1 left-1/2 h-1 w-9 -translate-x-1/2 rounded-full bg-border-strong"></span>
        <button
            type="button"
            x-ref="feedbackToggle"
            class="flex min-h-11 min-w-0 flex-1 items-center gap-2 px-4 py-1.5 text-left text-sm font-semibold text-foreground focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key lg:hidden"
            aria-label="Feedback"
            aria-expanded="false"
            aria-controls="rm-drawer"
            x-bind:aria-expanded="$store.rmPanel.open.toString()"
            x-on:click="$store.rmPanel.open = ! $store.rmPanel.open; if (! $store.rmPanel.open) $store.rmPanel.full = false"
        >
            <flux:icon.chat-bubble-left-right variant="micro" class="size-4 text-muted-foreground" />
            Feedback
            {{-- People's marks and suggestions; the second opinion's hints wait on their own tab. --}}
            <span class="rounded-full bg-chip px-1.5 text-xs font-medium tabular-nums text-muted-foreground">{{ $openRows->count() + $guestCount }}</span>
            <flux:icon.chevron-up variant="micro" class="ml-auto size-4 text-muted-foreground" x-bind:class="$store.rmPanel.open && 'rotate-180'" />
        </button>
        <button
            type="button"
            x-show="$store.rmPanel.open"
            x-cloak
            class="mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-chip hover:text-foreground focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key"
            x-on:click="$store.rmPanel.full = ! $store.rmPanel.full"
            x-bind:aria-label="$store.rmPanel.full ? 'Show the screenshot' : 'Fill the screen'"
            aria-label="Fill the screen"
        >
            <flux:icon.arrows-pointing-out variant="micro" class="size-4" x-show="! $store.rmPanel.full" />
            <flux:icon.arrows-pointing-in variant="micro" class="size-4" x-show="$store.rmPanel.full" x-cloak />
        </button>
    </div>

    <div
        id="rm-drawer"
        class="mx-auto flex h-[var(--rm-drawer,min(37svh,23rem))] min-h-0 w-full max-w-2xl flex-col max-lg:hidden max-lg:motion-safe:transition-[height] max-lg:motion-safe:duration-200 lg:h-auto lg:max-w-none lg:flex-1"
        x-bind:class="{ 'max-lg:hidden': ! $store.rmPanel.open, 'max-lg:[--rm-drawer:100svh]': $store.rmPanel.full }"
    >
        <div class="flex shrink-0 gap-5 border-b border-border px-4" role="tablist" aria-label="Feedback type" x-on:keydown="tabKeys($event)">
            @foreach (['marks' => [$mode === 'owner' ? 'My marks' : 'Owner marks', $rows->count()], 'hints' => [$mode === 'owner' ? 'Hints' : 'Suggestions', $hintCount + collect($problems)->whereNull('mark')->count()], 'brief' => ['Brief', null]] as $name => [$label, $count])
                <button
                    type="button"
                    id="feedback-tab-{{ $name }}"
                    role="tab"
                    aria-controls="feedback-{{ $name }}"
                    aria-selected="{{ $name === 'marks' ? 'true' : 'false' }}"
                    tabindex="{{ $name === 'marks' ? 0 : -1 }}"
                    x-bind:aria-selected="(tab === @js($name)).toString()"
                    x-bind:tabindex="tab === @js($name) ? 0 : -1"
                    x-on:click="selectTab(@js($name))"
                    class="relative tap -mb-px flex min-h-10 items-center gap-1.5 border-b-2 border-transparent text-sm whitespace-nowrap font-medium text-muted-foreground hover:text-foreground focus-visible:rounded-sm focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-key aria-selected:border-foreground aria-selected:text-foreground"
                >
                    {{ $label }}
                    @if ($count !== null)
                        <span class="rounded-full bg-chip px-1.5 text-xs tabular-nums">{{ $count }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        <div x-ref="feedbackList" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-3 [scroll-padding-block:0.75rem] lg:pr-[calc(1rem-var(--rm-bar,0px))] lg:[scrollbar-gutter:stable]">
            <section id="feedback-marks" role="tabpanel" aria-labelledby="feedback-tab-marks" tabindex="0" data-panel="marks" x-show="tab === 'marks'">
                {{-- Guests who said they were done with the guest link. --}}
                @foreach (array_slice($this->guestFinishes(), 0, 3) as $finish)
                    <p class="mb-2 flex items-center gap-1.5 rounded-xl bg-well px-2.5 py-2 text-xs text-muted-foreground" data-guest-finish title="{{ $finish['at']->toDayDateTimeString() }}">
                        <flux:icon.check-circle variant="micro" class="size-4 shrink-0 text-done-ink" />
                        <span class="min-w-0 flex-1"><span class="font-medium text-foreground">{{ $finish['name'] }}</span> is done · {{ $finish['at']->diffForHumans(short: true) }}</span>
                        @if ($finish['suggestions'] > 0)
                            <button type="button" class="link shrink-0 text-xs" x-on:click="selectTab('hints')">{{ $finish['suggestions'] }} {{ Str::plural('suggestion', $finish['suggestions']) }}</button>
                        @endif
                    </p>
                @endforeach

                @if ($awaitingCount > 0)
                    <div class="mb-3 flex items-center gap-2 rounded-xl bg-done-soft p-2.5">
                        <p class="flex-1 text-xs text-done-ink">{{ $awaitingCount }} {{ Str::plural('mark', $awaitingCount) }} ready to verify.</p>
                        <button type="button" wire:click="verifyAllResolved" class="inline-flex h-8 shrink-0 items-center gap-1 rounded-full bg-raised px-2.5 text-xs font-medium text-done-ink hover:bg-emerald-100">
                            <flux:icon.check variant="micro" class="size-3.5" /> Verify all {{ $awaitingCount }}
                        </button>
                    </div>
                @endif

                @if ($rows->isEmpty())
                    <p class="text-sm text-muted-foreground">
                        {{ $mode === 'owner' ? 'No marks yet. Mark a spot or outline a region on the screenshot.' : 'Nothing marked yet.' }}
                    </p>
                @else
                    @if ($openRows->isEmpty())
                        <p class="text-sm text-muted-foreground">Every mark here is verified.</p>
                    @else
                        <ul class="space-y-2.5">
                            @foreach ($openRows as $row)
                                @include('review.partials.mark-card', ['pin' => $row['mark'], 'shotLabel' => $row['label']])
                            @endforeach
                        </ul>
                    @endif

                    @if ($doneRows->isNotEmpty())
                        <div class="mt-3">
                            <button type="button" class="flex w-full items-center gap-2 text-left text-sm text-zinc-600 hover:text-zinc-900" x-on:click="panels.done = ! panels.done" x-bind:aria-expanded="panels.done.toString()" data-panel="done">
                                <span class="min-w-0 flex-1">Done</span>
                                <span class="tabular-nums text-zinc-400">{{ $doneRows->count() }}</span>
                                <flux:icon.chevron-down variant="micro" class="size-4 text-zinc-400 transition" x-bind:class="panels.done && 'rotate-180'" />
                            </button>
                            <ul class="mt-2.5 space-y-2.5" x-show="panels.done" x-cloak data-done-marks>
                                @foreach ($doneRows as $row)
                                    @include('review.partials.mark-card', ['pin' => $row['mark'], 'shotLabel' => $row['label']])
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif

                {{-- The pass before, paler: waiting on you, not new. --}}
                @if ($previousMarks->isNotEmpty())
                    <div class="mt-4">
                        <button type="button" class="flex w-full items-center gap-2 text-left text-sm text-zinc-600 hover:text-zinc-900" x-on:click="panels.previous = ! panels.previous" x-bind:aria-expanded="panels.previous.toString()" data-panel="previous">
                            <span class="min-w-0 flex-1">From pass {{ $parent->pass }}</span>
                            <span class="tabular-nums text-zinc-400">{{ $previousMarks->count() }}</span>
                            <flux:icon.chevron-down variant="micro" class="size-4 text-zinc-400 transition" x-bind:class="panels.previous && 'rotate-180'" />
                        </button>
                        <ul class="mt-2.5 space-y-2.5" x-show="panels.previous" x-cloak>
                            @foreach ($previousMarks as $pin)
                                @include('review.partials.mark-card', ['pin' => $pin, 'previous' => true])
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($earlierPasses->isNotEmpty())
                    <p class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                        <span>Earlier passes</span>
                        @foreach ($earlierPasses as $entry)
                            <a href="{{ $entry['review_url'] }}" class="link text-xs" title="{{ $entry['status_label'] }}">Pass {{ $entry['pass'] }}</a>
                        @endforeach
                    </p>
                @endif
            </section>

            <section id="feedback-hints" role="tabpanel" aria-labelledby="feedback-tab-hints" tabindex="0" data-panel="hints" x-show="tab === 'hints'" x-cloak>
                @if ($problems !== [])
                    @include('review.partials.problems')
                @endif

                <div class="mb-3 flex min-h-8 items-center gap-2">
                    <p class="min-w-0 flex-1 text-xs text-muted-foreground">
                        {{ $mode === 'owner' ? 'Accept a hint to turn it into a mark.' : 'The owner decides which suggestions become marks.' }}
                    </p>
                    @if ($mode === 'owner')
                        <x-taste-craft-chip :taste="\App\Support\TasteLenses::forType($review->type)" />
                    @endif
                    @if ($mode === 'owner' && $review->isOpenForFeedback())
                        <button
                            type="button"
                            wire:click="refreshSecondOpinion"
                            wire:loading.attr="disabled"
                            wire:target="refreshSecondOpinion"
                            class="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900 disabled:opacity-50"
                            title="Refresh the second opinion"
                            aria-label="Refresh the second opinion"
                        >
                            <flux:icon.arrow-path variant="micro" class="size-4" wire:loading.class="animate-spin" wire:target="refreshSecondOpinion" />
                        </button>
                        @if ($hintCount > 0)
                            <div class="relative shrink-0" x-data="{ open: false }">
                                <button type="button" class="inline-flex size-7 items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900" x-on:click="open = ! open" aria-label="Bulk hint actions" x-bind:aria-expanded="open.toString()" x-on:keydown.escape.stop="open = false">
                                    <flux:icon.ellipsis-horizontal variant="micro" class="size-4" />
                                </button>
                                <div x-show="open" x-cloak x-on:click.outside="open = false" class="absolute right-0 z-20 mt-1 w-44 overflow-hidden rounded-xl bg-lift py-1 shadow-lg ring-1 ring-black/[0.07]">
                                    <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-zinc-700 hover:bg-chip" wire:click="acceptOpenFindings('all')" x-on:click="open = false">Accept all as marks</button>
                                    <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-zinc-700 hover:bg-chip" wire:click="dismissOpenFindings('all')" x-on:click="open = false">Dismiss all</button>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>

                @if ($mode === 'owner' && $status === 'queued')
                    <p class="mb-3 text-sm text-sky-700">{{ $secondOpinionCount === 0 ? 'Getting hints…' : 'Adding vision hints…' }}</p>
                @elseif ($mode === 'owner' && $status === 'failed')
                    {{-- Provider error text stays in the log; a review link is not a debug console. --}}
                    <p class="mb-3 text-sm text-problem-ink">The second opinion couldn’t run on this shot. Your marks are fine — try Refresh.</p>
                @endif

                @if ($mode === 'owner' && $this->checklistElsewhereCount > 0)
                    <p class="mb-3 text-xs text-muted-foreground">
                        The checklist covers every shot, so it sits on the first one.
                        <button type="button" class="link" wire:click="selectScreenshot(0)">Show it</button>
                    </p>
                @endif

                @php($kinds = collect([
                    \App\Models\Finding::SEVERITY_SUGGESTION => 'Suggestion',
                    \App\Models\Finding::SEVERITY_A11Y => 'A11y',
                    \App\Models\Finding::SEVERITY_POLISH => 'Polish',
                ])->filter(fn ($label, $kind) => $mode === 'owner' && $this->openSecondOpinion->contains('severity', $kind)))
                @if ($kinds->count() + ($guestCount > 0 ? 1 : 0) > 1)
                    <div class="mb-3 flex flex-wrap items-center gap-1">
                        @foreach (['all' => 'All'] + $kinds->all() + ($guestCount > 0 ? ['guest' => 'Guests'] : []) as $kind => $label)
                            <button
                                type="button"
                                wire:click="setHintFilter('{{ $kind }}')"
                                @class([
                                    'inline-flex h-7 items-center rounded-full px-2.5 text-xs font-medium transition-colors',
                                    'bg-raised text-zinc-900 shadow-xs ring-1 ring-black/[0.06]' => $hintFilter === $kind,
                                    'text-zinc-500 hover:bg-chip hover:text-zinc-900' => $hintFilter !== $kind,
                                ])
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                @endif

                <div class="mb-2 flex items-center justify-between gap-2" x-show="$store.rmFocus?.finding" x-cloak>
                    <p class="text-xs text-muted-foreground">Showing one hint</p>
                    <button type="button" class="link text-xs" x-on:click="$store.rmFocus.finding = null">Show all</button>
                </div>

                @if ($hints->isEmpty())
                    <p class="text-sm text-muted-foreground">
                        @if ($mode === 'owner')
                            No hints open. Share a guest link for another set of eyes.
                        @else
                            Nothing yet. Mark the screenshot to suggest a change.
                        @endif
                    </p>
                @else
                    <ul class="space-y-2.5">
                        @foreach ($hints as $finding)
                            @include('review.partials.hint', ['finding' => $finding])
                        @endforeach
                    </ul>
                @endif

                @if ($mode === 'owner' && ! $this->visionEnabled())
                    <p class="mt-3 text-xs text-muted-foreground">Vision hints that mark regions need an <span class="font-mono">ANTHROPIC_API_KEY</span> or <span class="font-mono">OPENAI_API_KEY</span> on the server.</p>
                @endif
            </section>

            <section id="feedback-brief" role="tabpanel" aria-labelledby="feedback-tab-brief" tabindex="0" x-show="tab === 'brief'" x-cloak>
                @include('review.partials.brief')
            </section>

            @if ($this->showDecisionCallout() || $this->showStatusCallout())
                <div class="mt-4 space-y-2 border-t border-border pt-3 text-sm text-zinc-700">
                    @if ($this->showDecisionCallout())
                        <p><span class="font-medium text-zinc-900">Decision note</span><br>{{ $review->decision_note }}</p>
                    @endif

                    @if ($this->showStatusCallout())
                        <p class="text-muted-foreground">
                            @if ($review->effectiveStatus() === 'changes_requested')
                                Your agent fixes the marks and sends you the next pass.
                            @else
                                This pass is approved.
                            @endif
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($mode === 'owner')
        @include('review.partials.review-actions')
    @else
        @include('review.partials.guest-actions')
    @endif
</aside>
