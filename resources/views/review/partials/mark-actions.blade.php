{{-- A mark's buttons and its comment / answer box. Shared by the sidebar
     card and the mark popover; the box shows in only one of them at a time
     ($inPopover says which this is). --}}
@php($previous = $previous ?? false)
@php($inPopover = $inPopover ?? false)
@php($canManage = $mode === 'owner' && $pin->severity !== \App\Models\Annotation::SEVERITY_KEEP && $this->canManageMarks())
@php($boxHere = $inPopover === ($openMarkId === $pin->id))
@if (! $previous && $boxHere && $mode === 'owner' && $answeringMarkId === $pin->id)
    <div class="mt-2 space-y-2">
        <flux:textarea wire:model="questionAnswerDraft" rows="2" placeholder="Answer for the agent…" />
        <flux:error name="questionAnswerDraft" />
        <div class="flex gap-2">
            <flux:button size="sm" variant="primary" wire:click="answerQuestion({{ $pin->id }})">Save answer</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="cancelAnswerQuestion">Cancel</flux:button>
        </div>
    </div>
@else
    {{-- Quiet controls: the only filled button on the page is Approve. --}}
    <div class="mt-2 flex flex-wrap items-center gap-1.5">
        @if ($canManage && $pin->awaitsVerification())
            <button type="button" class="inline-flex h-9 items-center md:h-7 gap-1 rounded-full bg-done-soft px-2.5 text-xs font-medium text-done-ink transition-colors hover:bg-emerald-200" wire:click="verifyMark({{ $pin->id }})">
                <flux:icon.check variant="micro" class="size-3.5" /> Verify
            </button>
        @endif
        @if ($canManage && $pin->status !== \App\Models\Annotation::STATUS_OPEN)
            <button type="button" class="inline-flex h-9 items-center md:h-7 rounded-full bg-chip px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-chip-hover" wire:click="reopenMark({{ $pin->id }})">Reopen</button>
        @endif
        @if (! $previous && $mode === 'owner' && $pin->severity === \App\Models\Annotation::SEVERITY_QUESTION && $review->isOpenForFeedback())
            <button type="button" class="inline-flex h-9 items-center md:h-7 rounded-full bg-chip px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-chip-hover" wire:click="startAnswerQuestion({{ $pin->id }})">{{ $pin->question_answer ? 'Edit answer' : 'Answer' }}</button>
        @endif
        @if (! $previous && $mode === 'owner' && ! $review->isExpired() && $review->allowsComments())
            <button type="button" class="inline-flex h-9 items-center rounded-full px-2 text-xs font-medium text-zinc-500 transition-colors hover:bg-chip hover:text-zinc-900 md:h-7"
                wire:click="startFeedbackRequest({{ $pin->id }})">Request feedback</button>
        @endif
    </div>
@endif

{{-- The reply box is always there on an open mark: type and press Enter.
     Shift+Enter starts a new line. A guest signs once; the name is kept. --}}
@if (! $previous && $boxHere && $activeCommentMarkId === $pin->id && $answeringMarkId !== $pin->id)
    <div class="mt-2 space-y-2" data-mark-reply
        @if ($mode === 'guest')
            x-data="{ named: false }"
            x-init="if (! $wire.guestName) { $wire.guestName = localStorage.getItem('revisemy_guest_name') || '' } named = !! $wire.guestName"
        @endif
    >
        @if ($mode === 'guest')
            <div x-show="! named">
                <flux:input
                    wire:model="guestName"
                    placeholder="Your name"
                    maxlength="40"
                    size="sm"
                    class="max-md:[&_input]:!text-base"
                    x-on:change="if ($event.target.value) { localStorage.setItem('revisemy_guest_name', $event.target.value) }"
                />
            </div>
            <p class="text-xs text-muted-foreground" x-show="named" x-cloak>
                Replying as <span class="font-medium text-zinc-700" x-text="$wire.guestName"></span>
                · <button type="button" class="link text-xs" x-on:click="named = false">Change</button>
            </p>
            <flux:error name="guestName" />
        @endif
        <x-element-reference-chips :references="$markCommentBodyReferences" action="toggleCommentElementReference" :mark-id="$pin->id" />
        <div class="flex items-end gap-2">
            <div class="min-w-0 flex-1">
                <flux:textarea
                    wire:model="markCommentBody"
                    rows="auto"
                    resize="none"
                    aria-label="Reply on this mark"
                    placeholder="Reply…"
                    class="max-h-40 !py-2 max-md:!text-base"
                    x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.addMarkComment({{ $pin->id }}) }"
                />
            </div>
            <flux:button size="sm" variant="primary" wire:click="addMarkComment({{ $pin->id }})" class="shrink-0 !rounded-full">Reply</flux:button>
        </div>
        <flux:error name="markCommentBody" />
    </div>
@endif
