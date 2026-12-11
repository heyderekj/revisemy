{{-- What people already settled on this project, floating over the work:
     a quiet pill that grows upward into a panel. Owners only. Mouse and
     trackpad only for now; on touch the Mark button holds this corner. --}}
@php($record = $this->projectRecord)
@if ($record)
    @php($decisions = collect($record['decisions'] ?? []))
    @php($onPage = $decisions->filter(fn ($d) => ($d['page'] ?? null) === $record['page'] || ($d['kind'] ?? null) === 'approval')->values())
    <div
        data-decisions-dock
        x-data="{ open: false, scope: @js($onPage->isNotEmpty() ? 'page' : 'all') }"
        x-show="! coarse && ! live"
        x-cloak
        x-on:keydown.escape.window="open = false"
        class="absolute right-3 bottom-3 z-30 flex flex-col items-end"
    >
        <div
            x-show="open"
            x-transition:enter="transition duration-150 ease-out"
            x-transition:enter-start="translate-y-1 opacity-0"
            x-transition:leave="transition duration-100 ease-in"
            x-transition:leave-end="translate-y-1 opacity-0"
            x-on:click.outside="open = false"
            role="dialog"
            aria-label="Project decisions"
            class="mb-2 flex max-h-[min(28rem,60vh)] w-[22rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl bg-raised/90 shadow-lg shadow-black/[0.08] ring-1 ring-black/[0.07] backdrop-blur-md"
        >
            <div class="flex items-center justify-between gap-2 px-4 pt-3.5">
                <p class="min-w-0 truncate text-sm font-semibold text-foreground">{{ $record['name'] }}</p>
                <div class="flex shrink-0 rounded-full bg-chip p-0.5 text-xs font-medium" role="tablist" aria-label="Which decisions">
                    <button type="button" role="tab" class="rounded-full px-2.5 py-1 transition-colors" x-bind:class="scope === 'page' ? 'bg-raised text-foreground shadow-sm' : 'text-zinc-600'" x-bind:aria-selected="(scope === 'page').toString()" x-on:click="scope = 'page'">This page</button>
                    <button type="button" role="tab" class="rounded-full px-2.5 py-1 transition-colors" x-bind:class="scope === 'all' ? 'bg-raised text-foreground shadow-sm' : 'text-zinc-600'" x-bind:aria-selected="(scope === 'all').toString()" x-on:click="scope = 'all'">All</button>
                </div>
            </div>
            <p class="px-4 pt-1 text-xs text-muted-foreground">What people already settled. Your agent reads these before each pass.</p>

            @foreach (['page' => $onPage, 'all' => $decisions] as $scope => $list)
                <div x-show="scope === @js($scope)" class="mt-2 min-h-0 overflow-y-auto px-2 pb-2">
                    @forelse ($list as $decision)
                        <div class="rounded-xl px-2 py-2 hover:bg-chip/60">
                            <p class="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                                {{ ['keep' => 'Kept', 'answer' => 'Answered', 'approval' => 'Approved'][$decision['kind']] ?? $decision['kind'] }}
                                @if (! empty($decision['page']) && $scope === 'all')
                                    <span class="normal-case tracking-normal">· {{ $decision['page'] }}</span>
                                @endif
                            </p>
                            @if (($decision['kind'] ?? null) === 'answer' && ! empty($decision['detail']))
                                <p class="mt-0.5 text-xs text-pretty text-muted-foreground">{{ $decision['detail'] }}</p>
                            @endif
                            <p class="mt-0.5 text-sm text-pretty text-foreground">{{ $decision['text'] }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ $decision['decided_by'] ?? 'Someone' }}@if (! empty($decision['pass'])), pass {{ $decision['pass'] }}@endif @if (! empty($decision['decided_at']))· {{ \Illuminate\Support\Carbon::parse($decision['decided_at'])->format('M j') }}@endif
                            </p>
                        </div>
                    @empty
                        <div class="px-2 py-4">
                            <p class="text-sm font-medium text-foreground">{{ $scope === 'page' ? 'Nothing settled on this page' : 'Nothing settled yet' }}</p>
                            <p class="mt-0.5 text-xs text-muted-foreground">Marks you keep, questions you answer and passes you approve land here.</p>
                        </div>
                    @endforelse
                    @if ($scope === 'all' && ! empty($record['more_decisions']))
                        <p class="px-2 pt-1 text-xs text-muted-foreground">And {{ $record['more_decisions'] }} older.</p>
                    @endif
                </div>
            @endforeach
        </div>

        <button
            type="button"
            data-decisions-pill
            x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()"
            class="inline-flex h-8 items-center gap-1.5 rounded-full bg-raised/95 px-3 text-xs font-medium text-zinc-700 shadow-md shadow-black/[0.06] ring-1 ring-black/[0.07] backdrop-blur transition-colors hover:text-foreground"
        >
            <flux:icon.bookmark variant="micro" class="size-3.5" />
            <span>{{ $decisions->count() + ($record['more_decisions'] ?? 0) }} {{ \Illuminate\Support\Str::plural('decision', $decisions->count() + ($record['more_decisions'] ?? 0)) }}</span>
            <span class="max-w-[9rem] truncate text-muted-foreground">· {{ $record['name'] }}</span>
        </button>
    </div>
@endif
