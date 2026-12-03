{{-- Copy as prompt: the open marks as one prompt for any coding agent
     (App\Support\MarkBrief). Read when the dialog opens, so the page never
     builds it on a render. Opened by any `rm-copy-prompt` event. The inline
     review has the same thing under Share (mcp/partials/share). --}}
@if ($mode === 'owner')
    <flux:modal name="copy-prompt" class="w-full max-w-lg">
        <div
            class="space-y-3"
            x-data="{
                text: '',
                state: 'idle',
                status: '',
                async load() {
                    this.state = 'loading';
                    this.status = '';
                    try {
                        this.text = await $wire.markBrief();
                        this.state = 'ready';
                    } catch (e) {
                        this.state = 'failed';
                    }
                },
                async copy() {
                    const field = this.$refs.prompt;
                    try {
                        await navigator.clipboard.writeText(this.text);
                        this.status = 'Prompt copied';
                    } catch (e) {
                        field.focus();
                        field.select();
                        this.status = 'Copy the selected text to paste it into your agent.';
                    }
                },
            }"
            x-on:rm-copy-prompt.window="$dispatch('modal-show', { name: 'copy-prompt' }); load()"
        >
            <div>
                <flux:heading size="lg">Copy as prompt</flux:heading>
                <p class="mt-1 text-sm text-pretty text-zinc-500">Paste it into any coding agent. It lists your open marks, most important first, with the element and a picture of each spot.</p>
            </div>

            <p class="rounded-xl bg-well px-3 py-6 text-center text-sm text-muted-foreground" x-show="state === 'loading'">Writing it up…</p>
            <p class="rounded-xl bg-problem-soft px-3 py-2.5 text-sm text-problem-ink" x-show="state === 'failed'" x-cloak>
                Couldn’t write the prompt. <button type="button" class="link" x-on:click="load()">Try again</button>
            </p>

            <textarea
                x-ref="prompt"
                x-show="state === 'ready'"
                x-cloak
                x-bind:value="text"
                readonly
                rows="12"
                aria-label="Prompt for your agent"
                class="block w-full resize-y rounded-xl border border-border bg-well px-3 py-2 font-mono text-xs leading-relaxed text-zinc-700"
            ></textarea>

            <div class="flex flex-wrap items-center gap-2">
                <flux:button variant="primary" icon="clipboard-document" x-on:click="copy()" x-bind:disabled="state !== 'ready'">Copy prompt</flux:button>
                <span role="status" class="text-xs text-muted-foreground" x-show="status" x-text="status"></span>
            </div>

            <p class="border-t border-border pt-3 text-xs text-muted-foreground">
                An agent that reads links can open it too: <a href="{{ route('reviews.prompt', ['token' => $review->token]) }}" target="_blank" rel="noopener" class="link break-all">{{ route('reviews.prompt', ['token' => $review->token]) }}</a>. It carries your review link, so share it like one.
            </p>
        </div>
    </flux:modal>
@endif
