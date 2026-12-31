{{-- Homepage: everything a review can do, as cells of the page's hairline
     grid, after Koati's /features, a tab for each half. The first row's icons are the tool strip's
     own (components/mark-tools). List only what works on every review;
     anything that needs a capture says so in the guide it links to. --}}
@php
    $tools = [
        'Ways to point' => [
            ['Point at a part', 'Click it. The mark takes its exact edges.', 'M3.5 2.5l9 4.2-3.8 1.3-1.5 3.9z'],
            ['Pick out words', 'Drag across a line to mark just those words.', 'M2.5 4h11M2.5 12h6M2.5 8h1.5M12 8h1.5M5.5 6.2h5v3.6h-5z'],
            ['Several at once', 'Leave one note on every part it’s about.', 'M2.5 2.5h5v5h-5zM8.5 8.5h5v5h-5zM10.5 2.5h3v3M2.5 10.5v3h3'],
            ['Draw on it', 'Circle something, or draw a line to it.', 'M3 13l.7-2.9 7-7a1.5 1.5 0 0 1 2.2 2.2l-7 7z'],
            ['Move it', 'Click where it should go instead.', 'M8 2.5v11M5.5 5L8 2.5 10.5 5M5.5 11L8 13.5l2.5-2.5'],
            ['Resize it', 'Pull a part to the size you mean.', 'M9.5 3H13v3.5M13 3L9 7M6.5 13H3V9.5M3 13l4-4'],
            ['Match it', 'Point at the one it should look like.', 'M2.5 2.5h7v7h-7zM6.5 12v1.5h7v-7H12'],
            ['Mark the whole page', 'For a note that isn’t about one spot.', 'M3.5 2h9v12h-9zM6 5h4M6 8h4M6 11h2'],
        ],
        'Around the mark' => [
            ['Ask in one press', 'Remove, move, bigger, more room. No typing.', 'M8.8 2L3.5 9H8l-.8 5L12.5 7H8z'],
            ['Show an example', 'Add a picture of what you have in mind.', 'M2.5 3h11v10h-11zM2.5 11l3-3 2.5 2.5 2-2 3.5 3.5M10.5 6h.01'],
            ['Keep what’s right', 'Mark it Keep this, and your agent leaves it alone.', 'M8 13.2S2.5 10 2.5 6.1A2.9 2.9 0 0 1 8 4.9a2.9 2.9 0 0 1 5.5 1.2C13.5 10 8 13.2 8 13.2z'],
            ['Answer with a tap', 'Your agent asks which one. You pick.', 'M2.5 3h11v8H8l-3 2.5V11H2.5zM5.8 7l1.5 1.5 3-3'],
            ['See every size', 'Desktop, tablet and phone, side by side. One mark can cover them all.', 'M1.5 3h9v7h-9zM4 13h3M12 6h2.5v7H11v-2'],
            ['Know what broke', 'Missing pictures, stopped scripts and faint text, found for you.', 'M8 2.5l6 11H2zM8 6.5v3.2M8 11.6h.01'],
            ['Check the fix', 'Before and after, side by side. Only you verify it.', 'M2.5 3h4.5v10H2.5zM9 3h4.5v10H9zM10.3 8l1 1 1.4-1.8'],
            ['Stay in the chat', 'Mark it up inside Claude, or on the web.', 'M2.5 3h11v8H8l-3 2.5V11H2.5zM5.5 6h5M5.5 8.2h3'],
        ],
    ];
@endphp
<section id="tools" class="scroll-mt-16" aria-labelledby="rm-tools"
    x-data="{
        tab: 0,
        go(event) {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            if (! step) return;
            event.preventDefault();
            this.tab = (this.tab + step + {{ count($tools) }}) % {{ count($tools) }};
            event.currentTarget.children[this.tab].focus();
        },
    }">
    <div class="px-[var(--rm-pad)] pb-8 pt-16">
        <h2 id="rm-tools" class="{{ $heading }}">
            Point at what you mean.<br><span class="text-zinc-400">Your agent gets the exact part.</span>
        </h2>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-4">
            <div class="inline-flex gap-0.5 rounded-full bg-trough p-1 ring-1 ring-border/60" role="tablist" aria-label="Tools" x-on:keydown="go($event)">
                @foreach (array_keys($tools) as $at => $group)
                    <button type="button" role="tab" id="rm-tools-tab-{{ $at }}" aria-controls="rm-tools-{{ $at }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}" x-bind:aria-selected="(tab === {{ $at }}).toString()"
                        tabindex="{{ $loop->first ? 0 : -1 }}" x-bind:tabindex="tab === {{ $at }} ? 0 : -1"
                        class="h-9 rounded-full px-4 text-[15px] font-medium whitespace-nowrap text-zinc-600 transition-colors hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-key aria-selected:bg-raised aria-selected:text-zinc-900 aria-selected:shadow-xs"
                        x-on:click="tab = {{ $at }}">{{ $group }}</button>
                @endforeach
            </div>
            <a href="/precise-marks" class="link text-[15px] font-medium">How marking works →</a>
        </div>
    </div>
    {{-- Both sit in the same place, so the page below doesn't move when the tab changes. --}}
    <div class="grid border-y border-border">
        @foreach (array_values($tools) as $at => $cells)
            <div id="rm-tools-{{ $at }}" role="tabpanel" aria-labelledby="rm-tools-tab-{{ $at }}"
                class="col-start-1 row-start-1 grid {{ $loop->first ? '' : 'invisible' }}" x-bind:class="{ invisible: tab !== {{ $at }} }">
            <ul class="grid grid-cols-2 gap-px bg-border lg:grid-cols-4">
                @foreach ($cells as [$title, $line, $icon])
                    <li class="flex flex-col gap-1 bg-background px-4 py-6 odd:pl-[var(--rm-pad)] even:pr-[var(--rm-pad)] sm:px-6 lg:px-6 lg:odd:pl-6 lg:even:pr-6 lg:[&:nth-child(4n)]:pr-[var(--rm-pad)] lg:[&:nth-child(4n+1)]:pl-[var(--rm-pad)]">
                        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round" class="mb-3 -ml-1 size-7 text-zinc-900"><path d="{{ $icon }}" /></svg>
                        <span class="text-[15px] font-medium leading-snug text-zinc-900">{{ $title }}</span>
                        <span class="text-sm leading-relaxed text-pretty text-zinc-600">{{ $line }}</span>
                    </li>
                @endforeach
            </ul>
            </div>
        @endforeach
    </div>
</section>
