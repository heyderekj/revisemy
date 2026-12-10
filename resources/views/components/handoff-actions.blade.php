{{-- One way to get a review's marks into any AI chat. Copy prompt is the
     whole brief (App\Support\MarkBrief): every open mark, its element and a
     picture, plus the review link, so it works whether or not ReviseMy is
     connected. Open in … starts a chat with a short prompt filled in
     (config/hosts.php `open`) and copies the brief too, for a chat that
     ignores the prefill. A connected agent gets the review link, so it takes
     the review over MCP; any other gets the brief's own link (prompt.md),
     which a chat that reads links opens. While no agent has the review, the
     page checks every few seconds until one opens the link
     (ReviewService::findOrAdopt), so the sheet turns over without a reload. --}}
@props(['review'])

@php
    $connected = $review->workspace?->assistantNames() ?? [];
    $hasWork = \App\Support\MarkBrief::workCount($review) > 0;
    $linkPrompt = $connected === [] && $hasWork
        ? 'Read my design review at '.route('reviews.prompt', ['token' => $review->token]).' and work through the marks in it.'
        : 'Open my ReviseMy review '.$review->reviewUrl().' and work through my marks.';
    $hosts = collect(config('hosts.connect'))
        ->filter(fn (array $host) => isset($host['open']))
        ->map(fn (array $host) => ['name' => $host['name'], 'url' => str_replace('{prompt}', rawurlencode($linkPrompt), $host['open'])]);
    // The one this browser already connected goes first; Claude otherwise.
    $first = $hosts->first(fn (array $host) => in_array($host['name'], $connected, true)) ?? $hosts->first();
    $others = $first ? $hosts->reject(fn (array $host) => $host['name'] === $first['name'])->values() : collect();
@endphp

<div
    x-data="{
        hasWork: @js($hasWork),
        linkPrompt: @js($linkPrompt),
        brief: '',
        state: 'idle',
        copied: false,
        status: '',
        async load() {
            if (! this.hasWork) {
                this.brief = this.linkPrompt;
                this.state = 'ready';
                return;
            }
            this.state = 'loading';
            try {
                this.brief = await $wire.markBrief();
                this.state = 'ready';
            } catch (e) {
                this.state = 'failed';
            }
        },
        async copy() {
            if (this.state !== 'ready') await this.load();
            if (this.state !== 'ready') return;
            try {
                await navigator.clipboard.writeText(this.brief);
                this.copied = true;
                this.status = 'Prompt copied';
                setTimeout(() => this.copied = false, 1800);
            } catch {
                this.$refs.details.open = true;
                this.$nextTick(() => { this.$refs.brief.focus(); this.$refs.brief.select(); });
                this.status = 'Copy the selected text, then paste it into your agent.';
            }
            this.watch();
        },
        watch() {
            if (window.rmHandoffWatch) return;
            const wire = $wire;
            const until = Date.now() + 180000;
            window.rmHandoffWatch = setInterval(() => {
                if (Date.now() > until || ! document.querySelector('[data-handoff=waiting]')) {
                    clearInterval(window.rmHandoffWatch);
                    window.rmHandoffWatch = null;
                    return;
                }
                wire.loadReview();
            }, 4000);
        },
    }"
    x-on:rm-handoff-open.window="copied = false; status = ''; load()"
    {{ $attributes }}
>
    <div class="grid gap-2 sm:flex sm:flex-wrap sm:items-center">
        <button type="button" x-on:click="copy()" x-bind:disabled="state === 'loading'"
            class="btn-lit inline-flex h-11 items-center justify-center gap-1.5 rounded-full px-4 text-sm font-semibold disabled:opacity-60 sm:h-9">
            <flux:icon.clipboard-document variant="micro" class="size-4" x-show="! copied" />
            <flux:icon.check variant="micro" class="size-4" x-show="copied" x-cloak />
            <span x-text="copied ? 'Copied' : 'Copy prompt'">Copy prompt</span>
        </button>
        @if ($first)
            <a href="{{ $first['url'] }}" target="_blank" rel="noopener" x-on:click="copy()"
                class="inline-flex h-11 items-center justify-center gap-1.5 rounded-full bg-chip px-4 text-sm font-medium text-zinc-700 transition-colors hover:bg-chip-hover sm:h-9">
                Open in {{ $first['name'] }}
                <flux:icon.arrow-up-right variant="micro" class="size-3.5 opacity-70" />
            </a>
        @endif
    </div>

    <p class="mt-2.5 text-xs text-pretty text-muted-foreground">
        @if ($others->isNotEmpty())
            Or open in
            @foreach ($others as $i => $host)
                <a href="{{ $host['url'] }}" target="_blank" rel="noopener" x-on:click="copy()" class="link">{{ $host['name'] }}</a>{{ $i < $others->count() - 2 ? ',' : ($i === $others->count() - 2 ? ' or' : '.') }}
            @endforeach
        @endif
        Any other agent takes a paste.
    </p>
    <p class="mt-1 text-xs text-muted-foreground" role="status" x-show="status" x-text="status" x-cloak></p>

    <details x-ref="details" class="group mt-3 border-t border-border pt-3">
        <summary class="flex cursor-pointer list-none items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground [&::-webkit-details-marker]:hidden">
            See the prompt
            <flux:icon.chevron-down variant="micro" class="size-3.5 transition group-open:rotate-180" />
        </summary>
        <p class="mt-2 rounded-xl bg-well px-3 py-4 text-center text-sm text-muted-foreground" x-show="state === 'loading'" x-cloak>Writing it up…</p>
        <p class="mt-2 rounded-xl bg-problem-soft px-3 py-2.5 text-sm text-problem-ink" x-show="state === 'failed'" x-cloak>
            Couldn’t write the prompt. <button type="button" class="link" x-on:click="load()">Try again</button>
        </p>
        <textarea
            x-ref="brief"
            x-show="state === 'ready'"
            x-bind:value="brief"
            readonly
            rows="8"
            aria-label="Prompt for your agent"
            class="mt-2 block w-full resize-y rounded-xl border border-border bg-well px-3 py-2 font-mono text-base leading-relaxed text-zinc-700 sm:text-xs"
        >{{ $hasWork ? '' : $linkPrompt }}</textarea>
    </details>

    @if ($connected === [])
        <p class="mt-3 text-xs text-pretty text-muted-foreground">
            <a href="/connectors" class="link">Connect ReviseMy</a> to your agent and it can mark each fix done here as it goes, so you only check what changed.
        </p>
    @endif
</div>
