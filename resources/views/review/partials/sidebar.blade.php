        {{-- Three panels: My marks (what the agent works from), Hints (suggestions
             until accepted), and the decision. Weight over chrome: what needs you
             sorts first, what's waiting is paler.

             A drawer, so the shot gets the room: docked beside it on wide
             screens, over it on narrow ones. --}}
        {{-- Below lg the drawer sits over the shot: a tap outside puts it away. --}}
        <div
            class="fixed inset-0 z-[45] bg-black/25 lg:hidden"
            x-show="$store.rmPanel?.open"
            x-cloak
            x-transition.opacity.duration.150ms
            x-on:click="$store.rmPanel.toggle()"
            aria-hidden="true"
        ></div>
        {{-- Phones: a sheet from the bottom, over the dock, with the top of the
             shot still in view. md: a panel from the right. lg: docked beside. --}}
        <div
            id="rm-drawer"
            class="fixed inset-x-0 bottom-0 z-[46] flex h-[min(78svh,44rem)] w-full flex-col overflow-hidden rounded-t-2xl bg-background shadow-[0_-16px_40px_-24px_rgba(0,0,0,0.45)] ring-1 ring-black/[0.07] md:absolute md:inset-x-auto md:inset-y-2 md:right-2 md:h-auto md:max-w-[24rem] md:rounded-2xl md:border md:border-border md:shadow-[-16px_0_40px_-24px_rgba(0,0,0,0.35)] md:ring-0 lg:relative lg:z-auto lg:my-2 lg:mr-2 lg:w-[24rem] lg:shrink-0 lg:border-0 lg:shadow-lg lg:shadow-black/10 lg:ring-1 lg:ring-black/[0.07]"
            x-show="$store.rmPanel?.open"
            x-cloak
            x-transition:enter="transition duration-200 ease-[cubic-bezier(0.32,0.72,0,1)]"
            x-transition:enter-start="max-md:translate-y-8 md:translate-x-4 opacity-0"
            x-transition:leave="transition duration-150"
            x-transition:leave-end="max-md:translate-y-8 md:translate-x-4 opacity-0"
            x-on:keydown.escape.window="if (window.innerWidth < 1024 && $store.rmPanel.open && ! $event.target.closest('input, textarea')) $store.rmPanel.toggle()"
            x-data="{
                startY: null,
                {{-- Swipe the handle down to put the sheet away. --}}
                grab(e) { this.startY = e.touches[0].clientY; },
                drop(e) {
                    if (this.startY !== null && e.changedTouches[0].clientY - this.startY > 48) $store.rmPanel.toggle();
                    this.startY = null;
                },
            }"
        >
            <button
                type="button"
                class="flex h-5 w-full shrink-0 items-center justify-center md:hidden"
                x-on:click="$store.rmPanel.toggle()"
                x-on:touchstart.passive="grab($event)"
                x-on:touchend="drop($event)"
                aria-label="Close marks and hints"
            ><span class="h-1 w-10 rounded-full bg-zinc-300"></span></button>
            <div class="flex shrink-0 items-center justify-between gap-2 px-4 pt-1 md:pt-3">
                <p class="text-xs font-medium text-muted-foreground">Feedback</p>
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900 md:size-7"
                    x-on:click="$store.rmPanel.toggle()"
                    aria-label="Close marks and hints"
                >
                    <flux:icon.x-mark variant="micro" class="size-4" />
                </button>
            </div>
        <aside class="relative flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto overscroll-contain px-3 pt-2 pb-[max(1rem,env(safe-area-inset-bottom))] [scroll-padding-top:1rem] md:pb-4 {{ $mode === 'owner' ? '!pb-24' : '' }}">
            {{-- Every mark on the pass, not only this shot's: what needs you first,
                 settled ones folded under Done. --}}
            @php($rows = $this->listedMarks)
            @php($pins = $rows->pluck('mark'))
            @php($openRows = $rows->reject(fn ($row) => $row['mark']->isSettled())->values())
            @php($doneRows = $rows->filter(fn ($row) => $row['mark']->isSettled())->values())
            @php($parent = $mode === 'owner' ? $review->parent : null)
            @php($previousMarks = $parent ? $parent->screenshots->flatMap->annotations->sortBy(fn ($p) => [$p->listRank(), $p->number])->values() : collect())
            @php($awaitingCount = $mode === 'owner' && $this->canManageMarks() ? $this->awaitingVerificationMarks()->count() : 0)
            @php($promptCount = $mode === 'owner' ? \App\Support\MarkBrief::workCount($review) : 0)
            @php($earlierPasses = $mode === 'owner' ? collect($this->passLedgerEntries())->reject(fn ($e) => $e['is_current'])->values() : collect())
            @php($secondOpinionCount = $mode === 'owner' ? $this->openSecondOpinion->count() : 0)
            @php($guestCount = $this->openGuestSuggestions->count())
            @php($hints = $this->visibleHints())
            @php($status = $shot?->second_opinion_status ?? 'idle')
            <div
                class="space-y-3 pb-4"
                x-data="{
                    panels: { marks: true, previous: false, done: false, hints: {{ $secondOpinionCount + $guestCount > 0 ? 'true' : 'false' }} },
                    init() {
                        this.$watch(() => this.$store.rmFocus.mark, (id) => {
                            if (! id) return;
                            {{-- Below lg the drawer would cover the shot the mark opened on. --}}
                            if (window.innerWidth >= 1024) {
                                this.$store.rmPanel?.show();
                            }
                            this.panels.marks = true;
                            if (document.getElementById('fb-mark-' + id)?.closest('[data-done-marks]')) this.panels.done = true;
                            this.$nextTick(() => document.getElementById('fb-mark-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
                        });
                        this.$watch(() => this.$store.rmFocus.finding, (id) => {
                            if (! id) return;
                            this.$store.rmPanel?.show();
                            this.panels.hints = true;
                            this.$nextTick(() => document.getElementById('fb-finding-' + id)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
                        });
                    }
                }"
            >
                @include('review.partials.handoff')

                {{-- My marks --}}
                <section class="border-b border-border" data-panel="marks">
                    <div class="flex items-center gap-2 px-3 py-3 sm:px-4">
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" x-on:click="panels.marks = ! panels.marks" x-bind:aria-expanded="panels.marks.toString()">
                            <flux:heading size="sm">{{ $mode === 'owner' ? 'My marks' : 'Owner marks' }}</flux:heading>
                            <span class="rounded-md bg-chip px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-zinc-600">{{ $pins->count() }}</span>
                        </button>
                        @if ($awaitingCount > 0)
                            <button type="button" wire:click="verifyAllResolved" class="inline-flex h-7 shrink-0 items-center gap-1 rounded-full bg-done-soft px-2.5 text-xs font-medium text-done-ink transition-colors hover:bg-emerald-200">
                                <flux:icon.check variant="micro" class="size-3.5" /> Verify all {{ $awaitingCount }}
                            </button>
                        @endif
                        <button type="button" class="shrink-0" x-on:click="panels.marks = ! panels.marks" aria-label="Show or hide marks">
                            <flux:icon.chevron-down variant="micro" class="size-4 text-zinc-400 transition" x-bind:class="panels.marks && 'rotate-180'" />
                        </button>
                    </div>

                    <div class="px-3 pb-3 sm:px-4 sm:pb-4" x-show="panels.marks">
                        @if ($awaitingCount > 0)
                            <p class="mb-3 text-xs text-muted-foreground">Your agent fixed {{ $awaitingCount }} {{ $awaitingCount === 1 ? 'mark' : 'marks' }}. Check each one, then verify or reopen.</p>
                        @endif

                        @if ($pins->isEmpty())
                            <p class="text-sm text-muted-foreground">
                                {{ $mode === 'owner' ? 'No marks yet. Click the shot to mark a spot, or drag to outline an area.' : 'Nothing marked yet.' }}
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
                    </div>
                </section>

                {{-- Hints: second opinion (owner) and guest suggestions, one list. --}}
                <section class="border-b border-border" data-panel="hints" @if ($mode === 'guest' && $guestCount === 0) hidden @endif>
                    <div class="flex items-center gap-2 px-3 py-3 sm:px-4">
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" x-on:click="panels.hints = ! panels.hints" x-bind:aria-expanded="panels.hints.toString()">
                            <flux:heading size="sm">{{ $mode === 'owner' ? 'Hints' : 'Suggestions' }}</flux:heading>
                            <span class="rounded-md bg-chip px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-zinc-600">{{ $secondOpinionCount + $guestCount }}</span>
                        </button>
                        @if ($mode === 'owner' && $review->isOpenForFeedback())
                            <button
                                type="button"
                                wire:click="refreshSecondOpinion"
                                wire:loading.attr="disabled"
                                class="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900 disabled:opacity-50"
                                title="Refresh the second opinion"
                                aria-label="Refresh the second opinion"
                            >
                                <flux:icon.arrow-path variant="micro" class="size-4" wire:loading.class="animate-spin" wire:target="refreshSecondOpinion" />
                            </button>
                            @if ($secondOpinionCount + $guestCount > 0)
                                <div class="relative shrink-0" x-data="{ open: false }">
                                    <button type="button" class="inline-flex size-7 items-center justify-center rounded-full text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900" x-on:click="open = ! open" aria-label="All hints">
                                        <flux:icon.ellipsis-horizontal variant="micro" class="size-4" />
                                    </button>
                                    <div x-show="open" x-cloak x-on:click.outside="open = false" class="absolute right-0 z-20 mt-1 w-44 overflow-hidden rounded-xl bg-lift py-1 shadow-lg ring-1 ring-black/[0.07]">
                                        <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-zinc-700 hover:bg-chip" wire:click="acceptOpenFindings('all')" x-on:click="open = false">Accept all as marks</button>
                                        <button type="button" class="block w-full px-3 py-1.5 text-left text-xs text-zinc-700 hover:bg-chip" wire:click="dismissOpenFindings('all')" x-on:click="open = false">Dismiss all</button>
                                    </div>
                                </div>
                            @endif
                        @endif
                        <button type="button" class="shrink-0" x-on:click="panels.hints = ! panels.hints" aria-label="Show or hide hints">
                            <flux:icon.chevron-down variant="micro" class="size-4 text-zinc-400 transition" x-bind:class="panels.hints && 'rotate-180'" />
                        </button>
                    </div>

                    <div class="px-3 pb-3 sm:px-4 sm:pb-4" x-show="panels.hints" x-cloak>
                        <div class="mb-3 flex items-start justify-between gap-2">
                            <p class="min-w-0 text-xs text-muted-foreground">
                                {{ $mode === 'owner' ? 'Suggestions until you accept them.' : 'Suggestions from you and other guests. The owner decides what becomes a mark.' }}
                            </p>
                            @if ($mode === 'owner')
                                <x-taste-craft-chip :taste="\App\Support\TasteLenses::forType($review->type)" />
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
                    </div>
                </section>
            </div>

            {{-- The decision. --}}
            @if ($this->showDecisionCallout() || $this->showStatusCallout())
                <div class="mt-auto space-y-3 pb-4 md:pb-6">
                    @if ($this->showDecisionCallout())
                        <div class="border-b border-border p-3 text-sm text-zinc-700 sm:p-4">
                            <span class="font-medium text-zinc-900">Your note:</span> {{ $review->decision_note }}
                        </div>
                    @endif

                    @if ($this->showStatusCallout())
                        <div class="rounded-2xl bg-well p-3 text-sm text-zinc-700 sm:p-4">
                            @if ($review->effectiveStatus() === 'changes_requested')
                                Your agent fixes the marks and sends the next pass. You’ll get a new link.
                            @else
                                Done for this pass. Ask your agent for another checkup when it changes again.
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </aside>

        {{-- The foot of the drawer: hand the marks over, then decide. Pinned, so
             it's where you land after reading the last mark, on any screen. --}}
        @if ($mode === 'owner' && ($promptCount > 0 || $review->isOpenForFeedback()))
            {{-- Floats over the bottom of the list, which scrolls under it. --}}
            <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-background via-background/80 to-transparent px-3 pt-6 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:pb-3" data-drawer-handoff>
                {{-- One row: note and ask-for-changes as icons, the handoff and the approval
                     labelled. Only the handoff gives way (truncates) when room runs out. --}}
                <div class="pointer-events-auto flex min-w-0 items-center gap-1 overflow-hidden rounded-full bg-raised p-1 shadow-lg shadow-black/10 ring-1 ring-black/[0.07]">
                    @if ($review->isOpenForFeedback())
                        <button type="button" x-on:click="$dispatch('modal-show', { name: 'review-decision-note' })"
                            class="inline-flex size-10 shrink-0 items-center justify-center rounded-full text-zinc-600 transition-colors hover:bg-chip hover:text-zinc-900"
                            aria-label="Add a note for your agent" title="Add a note for your agent">
                            <flux:icon.pencil-square variant="micro" class="size-4" />
                        </button>
                    @endif
                    @if ($promptCount > 0)
                        <button type="button" x-on:click="$dispatch('rm-copy-prompt')" data-action="copy-prompt"
                            aria-label="Copy as prompt" title="Copy your open marks as a prompt for any coding agent"
                            class="inline-flex h-10 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-full bg-foreground px-3 text-sm font-medium text-background transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-key">
                            <flux:icon.clipboard-document variant="micro" class="size-4 shrink-0" />
                            <span class="truncate">Copy prompt</span>
                        </button>
                    @endif
                    @if ($review->isOpenForFeedback())
                        <button type="button" x-on:click="$dispatch('rm-decide', { kind: 'changes' })" aria-label="Ask for changes" title="Ask for changes"
                            @class([
                                'inline-flex h-10 items-center justify-center gap-1.5 rounded-full bg-chip text-sm font-medium text-zinc-900 transition-colors hover:bg-chip-hover',
                                'w-10 shrink-0' => $promptCount > 0,
                                'min-w-0 flex-1 px-3' => $promptCount === 0,
                            ])>
                            <flux:icon.arrow-uturn-left variant="micro" class="size-4 shrink-0" />
                            @if ($promptCount === 0)
                                <span class="truncate">Ask for changes</span>
                            @endif
                        </button>
                        <button type="button" x-on:click="$dispatch('rm-decide', { kind: 'approve' })"
                            class="btn-lit inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-full px-4 text-sm font-medium">
                            <flux:icon.check variant="micro" class="size-4 shrink-0" /> Approve
                        </button>
                    @endif
                </div>
            </div>
        @endif
        </div>
