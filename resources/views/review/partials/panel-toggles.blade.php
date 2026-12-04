@php($markCount = $this->listedMarks->reject(fn ($row) => $row['mark']->isSettled())->count())
@php($hintCount = ($mode === 'owner' ? $this->openSecondOpinion->count() : 0) + $this->openGuestSuggestions->count())
<button
    type="button"
    class="hidden h-8 shrink-0 items-center gap-1.5 rounded-full px-3 text-sm font-medium transition-colors md:inline-flex"
    x-bind:class="$store.rmPanel?.open ? 'bg-chip text-zinc-900 hover:bg-chip-hover' : 'text-zinc-600 hover:bg-chip hover:text-zinc-900'"
    x-on:click="$store.rmPanel.toggle()"
    x-bind:aria-expanded="(!! $store.rmPanel?.open).toString()"
    aria-controls="rm-drawer"
    aria-label="Feedback"
>
    <flux:icon.chat-bubble-left-right variant="micro" class="size-4" />
    <span class="hidden lg:inline">Feedback</span>
    <span class="min-w-5 rounded-full bg-foreground/10 px-1.5 text-center text-xs leading-5 tabular-nums">{{ $markCount + $hintCount }}</span>
</button>
