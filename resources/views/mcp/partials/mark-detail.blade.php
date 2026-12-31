{{-- The open mark: focus crop, the feedback, the fix, and verify/reopen. One
     copy for the screenshot and board views (parity with the board's sheet). --}}
<div data-mark-detail class="mt-3 scroll-mt-3 overflow-hidden rounded-2xl bg-lift shadow-[0_18px_50px_-24px_rgba(0,0,0,0.45)] ring-1 ring-black/[0.06]">
    <div class="flex items-start justify-between gap-3 px-3 py-3 sm:px-4">
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <span class="flex h-7 min-w-7 items-center justify-center rounded-full px-1.5 text-xs font-semibold" :class="markerBg()" x-text="activePin && ('M' + activePin.number)"></span>
            <span class="text-xs text-muted-foreground" x-text="activePin && severityLabel(activePin.severity)"></span>
            <span class="inline-flex items-center gap-1.5 rounded-md px-1.5 py-0.5 text-[11px] font-medium leading-4" :class="statusBadge(activePin ? activePin.status : '')" x-show="activePin && activePin.status !== 'open'"><span class="size-1.5 shrink-0 rounded-full" :class="statusDot(activePin ? activePin.status : '')" aria-hidden="true"></span><span x-text="activePin && statusLabel(activePin.status)"></span></span>
            <span class="inline-flex" x-show="agentSet(activePin)"><x-agent-tag /></span>
            <span class="text-xs text-zinc-400" x-show="activePin && activePin._from_parent" x-text="activePin && ('From pass ' + activePin._pass)"></span>
            <span class="text-xs text-muted-foreground" x-show="reviewingFixes && readyFixes().length"
                x-text="readyFixes().length + (readyFixes().length === 1 ? ' fix left to review' : ' fixes left to review')"></span>
        </div>
        <button type="button" class="inline-flex size-8 items-center justify-center rounded-full text-zinc-400 transition-colors hover:bg-chip hover:text-zinc-700" @click="closeDetail()" aria-label="Close">×</button>
    </div>

    @if ($detailView === 'board')
        <template x-if="activePin?.after_screenshot_url && activePin?.comparison_preview">
            @include('mcp.partials.mark-comparison')
        </template>
    @endif
    <template x-if="activePin && activePin.focus_preview{{ $detailView === 'board' ? ' && !(activePin.after_screenshot_url && activePin.comparison_preview)' : '' }}">
        <div class="w-full max-h-[min(40dvh,22rem)] overflow-hidden bg-well">
            <div class="relative w-full bg-no-repeat"
                :style="'aspect-ratio:' + Math.max(activePin.focus_preview.ratio || 1.6, 0.01) + ';' + bgStyle(activePin)"
                role="img" :aria-label="'Cropped screenshot focused on mark M' + activePin.number">
                <x-mark-drawing source="(activePin.parts || activePin.strokes || activePin.words ? cropDrawing(activePin) : null)" size="({ w: 1000, h: 1000 / Math.max(activePin.focus_preview.ratio || 1.6, 0.01) })" />
                <template x-if="activePin.focus_preview.overlay && !activePin.parts && !activePin.drawn && !activePin.words">
                    <div class="pointer-events-none absolute rounded-md border-2 border-key bg-key/15" :style="rectStyle(activePin.focus_preview.overlay)"></div>
                </template>
                <template x-if="activePin.focus_preview.point">
                    <span class="pointer-events-none absolute flex h-6 min-w-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full px-1 text-xs font-semibold shadow ring-2 ring-white"
                        :class="markerBg()" :style="pinStyle(activePin.focus_preview.point)" x-text="'M' + activePin.number"></span>
                </template>
            </div>
        </div>
    </template>

    <div class="space-y-3 px-3 py-3 sm:px-4">
        <div class="mb-1.5" x-show="activePin && activePin.element">@include('mcp.partials.element-chip', ['source' => 'activePin && activePin.element'])</div>
        <p class="text-sm leading-relaxed text-pretty whitespace-pre-line text-zinc-800" x-text="activePin && activePin.body"></p>
        {{-- Same as the web detail (components/mark-detail). --}}
        <div x-show="activePin?.pdf_anchor">
            <p class="text-xs font-medium text-muted-foreground" x-text="'Selected text · Page ' + (activePin?.pdf_anchor?.page || '')"></p>
            <blockquote class="mt-1 border-l-2 border-key px-2 text-sm text-zinc-700" x-text="activePin?.pdf_anchor?.quote"></blockquote>
        </div>
        <div x-show="activePin?.words">
            <p class="text-xs font-medium text-muted-foreground">Selected text</p>
            <blockquote class="mt-1 border-l-2 border-key px-2 text-sm text-zinc-700" x-text="activePin?.words?.quote"></blockquote>
        </div>
        <p class="text-xs font-medium text-muted-foreground" x-show="activePin?.whole_page">On the whole page</p>
        <p class="text-xs text-muted-foreground" x-show="activePin?.sizes" x-text="sizesLine(activePin?.sizes)" data-mark-sizes></p>
        <template x-if="activePin?.example_url">
            <div>
                <p class="text-xs text-muted-foreground">Example</p>
                <img class="mt-1 max-h-40 max-w-full rounded-lg bg-white object-contain ring-1 ring-black/[0.07]" :src="activePin.example_url" alt="The example added to this mark" loading="lazy">
            </div>
        </template>
        <div x-show="activePin && activePin.suggested_copy">
            <p class="text-xs text-muted-foreground">Suggested copy</p>
            <p class="mt-1 rounded-lg bg-well px-2.5 py-1.5 font-mono text-xs leading-relaxed text-zinc-700" x-text="activePin && activePin.suggested_copy"></p>
        </div>
        <div x-show="activePin && activePin.question_answer">
            <p class="text-xs text-muted-foreground">Answer</p>
            <p class="mt-1 rounded-lg bg-sky-50 px-2.5 py-1.5 text-xs leading-relaxed text-sky-900" x-text="activePin && activePin.question_answer"></p>
        </div>
        @if ($detailView === 'board')
            <div x-show="!activePin?.comparison_preview">
                @include('mcp.partials.before-after', ['pin' => 'activePin'])
            </div>
        @else
            @include('mcp.partials.before-after', ['pin' => 'activePin'])
        @endif
        @include('mcp.partials.element-reference-chips', ['references' => '(activePin?.element_references || [])'])
        @include('mcp.partials.element-inspect', ['source' => 'pinInspection', 'references' => 'replyReferences', 'requiresComments' => true])
        {{-- Who did what on this mark, then your reply. --}}
        @include('mcp.partials.mark-timeline', ['pin' => 'activePin'])
        <div x-show="activePin && payload.comments_enabled">
            @include('mcp.partials.element-reference-chips', ['references' => 'replyReferences', 'removable' => true])
        </div>
        <form class="rounded-xl bg-well p-1.5 ring-1 ring-border focus-within:ring-2 focus-within:ring-key" x-show="activePin && payload.comments_enabled" @submit.prevent="sendReply(activePin)">
            <label class="sr-only" for="rm-reply-{{ $detailView }}">Reply on this mark</label>
            <input id="rm-reply-{{ $detailView }}" type="text" maxlength="2000" class="h-8 w-full border-0 bg-transparent px-2 text-sm text-zinc-900 outline-none placeholder:text-zinc-500"
                x-model="replyBody" placeholder="Reply to your agent…">
            <div class="flex items-center justify-end gap-2">
                <button type="button" class="mr-auto inline-flex h-7 items-center rounded-full px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-chip hover:text-zinc-900"
                    x-show="activePin && !activePin._from_parent"
                    @click="openFullReview(false, true, activePin.id)">Request feedback</button>
                <button type="submit" class="inline-flex h-7 items-center rounded-full bg-chip px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-chip-hover disabled:opacity-50"
                    :disabled="busy || !replyBody.trim()">Send</button>
            </div>
        </form>
        <p class="text-xs text-zinc-400" x-show="activePin && payload.comments_enabled && activePin.awaiting_reply">Your agent sees this the next time it checks the review.</p>
        <div class="flex flex-wrap items-center gap-2" x-show="activePin && canManagePin(activePin)">
            <div class="ml-auto flex flex-wrap gap-2" x-show="activePin && canManagePin(activePin)">
                <button type="button" class="inline-flex h-8 items-center rounded-full bg-done-soft px-3 text-xs font-medium text-done-ink transition-colors hover:bg-emerald-200 disabled:opacity-50"
                    x-show="activePin && activePin.status === 'resolved'" :disabled="busy" @click="verifyMark(activePin, 'verify')"x-text="reviewingFixes ? 'Verify & next' : 'Verify'"></button>
                <button type="button" class="inline-flex h-8 items-center rounded-full bg-chip px-3 text-xs font-medium text-zinc-700 transition-colors hover:bg-chip-hover disabled:opacity-50"
                    x-show="activePin && activePin.status !== 'open'" :disabled="busy" @click="verifyMark(activePin, 'reopen')"x-text="reviewingFixes ? 'Reopen & next' : 'Reopen'"></button>
            </div>
        </div>
    </div>
</div>
