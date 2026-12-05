@php($canEditBrief = $this->isOwner() && $review->isOpenForFeedback())

@if ($editingContext && $canEditBrief)
    <div class="space-y-2" wire:key="review-brief-editor">
        <textarea
            wire:model="contextDraft"
            rows="5"
            maxlength="5000"
            aria-label="Review brief"
            placeholder="What should they look at on this pass?"
            class="block w-full resize-y rounded-xl border border-border bg-well px-3 py-2 text-base leading-relaxed text-foreground focus-visible:outline-2 focus-visible:outline-key sm:text-sm"
            x-data
            x-init="$nextTick(() => { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length); })"
            x-on:keydown.meta.enter.prevent="$wire.saveContext()"
            x-on:keydown.ctrl.enter.prevent="$wire.saveContext()"
            x-on:keydown.escape.stop.prevent="$wire.cancelEditContext()"
            x-on:blur="$wire.blurSaveContext()"
        ></textarea>
        <flux:error name="contextDraft" />
        <div class="flex justify-end gap-2">
            <flux:button size="sm" variant="ghost" wire:click="cancelEditContext" x-on:mousedown.prevent>Cancel</flux:button>
            <flux:button size="sm" variant="primary" wire:click="saveContext" x-on:mousedown.prevent>Save brief</flux:button>
        </div>
    </div>
@else
    <div class="space-y-3" wire:key="review-brief-read">
        @if ($review->context)
            <p class="whitespace-pre-wrap break-words text-sm leading-relaxed text-foreground">{{ $review->context }}</p>
        @else
            <p class="text-sm text-muted-foreground">No brief for this pass.</p>
        @endif

        @if ($canEditBrief)
            <flux:button size="sm" variant="ghost" icon="pencil-square" class="!bg-well hover:!bg-chip" wire:click="startEditContext">
                {{ $review->context ? 'Edit brief' : 'Add brief' }}
            </flux:button>
        @endif
    </div>
@endif
