{{-- The tools for pointing at things on the picture, on the review page and in
     the inline review. One slot holds the tool in hand, and pressing it fans
     the others out above it, like a stack in the Mac's Dock: pick one and it
     takes the slot. Whole page and Snap stay out beside it.

     `tool` is a JS expression for the one in hand, `pick` the function that
     takes one up, and `canPoint` says whether the shot knows its parts:
     without them only Point, Draw and Whole page work, and there is no Snap.
     Both hosts name the rest alike: `pickOn` and `togglePick()`. --}}
@props(['tool' => 'tool', 'pick' => 'setTool', 'canPoint' => 'elements'])
@php($tools = [
    'point' => ['Point', 'Click a part to mark it, drag across words, or drag a box', 'M3.5 2.5l9 4.2-3.8 1.3-1.5 3.9z'],
    'several' => ['Several', 'One note on several parts', 'M2.5 2.5h5v5h-5zM8.5 8.5h5v5h-5zM10.5 2.5h3v3M2.5 10.5v3h3'],
    'move' => ['Move', 'Click a part, then where it goes', 'M8 2.5v11M5.5 5L8 2.5 10.5 5M5.5 11L8 13.5l2.5-2.5'],
    'inside' => ['Put inside', 'Click a part, then the one it goes in', 'M2.5 5.5v-3h11v11h-11v-3M2.5 8H9M7 5.8L9.2 8 7 10.2'],
    'match' => ['Match', 'Click a part, then the one it should look like', 'M2.5 2.5h7v7h-7zM6.5 12v1.5h7v-7H12'],
    'size' => ['Size', 'Click a part, then pull it to the size you mean', 'M9.5 3H13v3.5M13 3L9 7M6.5 13H3V9.5M3 13l4-4'],
    'draw' => ['Draw', 'Draw on the picture', 'M3 13l.7-2.9 7-7a1.5 1.5 0 0 1 2.2 2.2l-7 7z'],
])
@php($button = 'flex h-10 items-center gap-1.5 rounded-full px-3 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-key md:h-7 md:px-2.5 md:text-xs')
@php($icon = 'size-4 shrink-0 md:size-3.5')
<div {{ $attributes->class('flex items-center gap-0.5') }} role="toolbar" aria-label="Ways to point" data-mark-tools
    x-data="{
        fanOpen: false,
        {{-- The tools fanned out, nearest first. Kept while it closes, so nothing jumps on the way back in. --}}
        fan: [],
        {{-- Which way it opens (up is -1), and how far apart the tools sit. --}}
        fanWay: -1,
        fanStep: 42,
        fanTools: @js(array_map(fn ($t) => ['label' => $t[0], 'icon' => $t[2]], $tools)),
        openFan(inHand, canPoint, focus) {
            this.fan = Object.keys(this.fanTools).filter((name) => name !== inHand && (canPoint || ['point', 'draw'].includes(name)));
            {{-- Up, unless a short picture in a chat leaves more room below. Closer together where neither side has the room. --}}
            const slot = this.$refs.fanSlot.getBoundingClientRect();
            const [above, below] = [slot.top, window.innerHeight - slot.bottom];
            this.fanWay = above < this.fan.length * 42 + 12 && below > above ? 1 : -1;
            this.fanStep = Math.min(42, (Math.max(above, below) - 12) / this.fan.length);
            this.fanOpen = true;
            if (focus) this.$nextTick(() => this.fanItem(0)?.focus());
        },
        closeFan(refocus = true) {
            if (! this.fanOpen) return;
            this.fanOpen = false;
            if (refocus) this.$refs.fanSlot.focus({ preventScroll: true });
        },
        fanItem(at) {
            return this.$refs.fan.querySelector(`[data-tool='${this.fan[at]}']`);
        },
        fanKey(event) {
            {{-- The page listens for Enter, Escape and the arrows too. --}}
            event.stopPropagation();
            const at = this.fan.indexOf(event.target.closest('[data-tool]')?.dataset.tool);
            const last = this.fan.length - 1;
            const [further, nearer] = [at === last ? 0 : at + 1, at <= 0 ? last : at - 1];
            const to = { ArrowUp: this.fanWay < 0 ? further : nearer, ArrowDown: this.fanWay < 0 ? nearer : further, Home: 0, End: last }[event.key];
            if (to !== undefined) { event.preventDefault(); this.fanItem(to)?.focus(); }
            if (event.key === 'Escape') { event.preventDefault(); this.closeFan(); }
            if (event.key === 'Tab') this.closeFan();
        },
        {{-- Each one a little further round than the last. --}}
        fanPlace(name) {
            const step = this.fan.indexOf(name) + 1;
            return this.fanOpen && step
                ? { transform: `translate(${step * step * 1.1}px, ${this.fanWay * (6 + step * this.fanStep)}px) rotate(${step * -1.2 * this.fanWay}deg)`, opacity: 1 }
                : { transform: 'translate(0px, 0px) scale(0.96)', opacity: 0 };
        },
    }"
    x-on:click.outside="closeFan(false)"
    x-on:keydown.escape.window="closeFan()">
    {{-- A press beside the fan only puts it away: it never leaves a mark. --}}
    <div class="fixed inset-0" x-show="fanOpen" x-cloak x-on:click="closeFan()" data-fan-scrim></div>
    <div class="relative">
        <div x-ref="fan" id="rm-tool-fan" role="menu" aria-label="Swap the tool" x-on:keydown="fanKey($event)">
            @foreach ($tools as $name => [$label, $what, $path])
                <button type="button" role="menuitem" tabindex="-1" inert data-tool="{{ $name }}" title="{{ $what }}"
                    class="group absolute bottom-0 left-0 flex h-9 origin-left items-center gap-1.5 text-sm font-medium whitespace-nowrap text-foreground opacity-0 outline-none transition-[transform,opacity] duration-200 ease-out-strong motion-reduce:transition-opacity"
                    x-bind:style="fanPlace('{{ $name }}')"
                    x-bind:inert="! fanOpen || ! fan.includes('{{ $name }}')"
                    x-on:click="closeFan(); {{ $pick }}('{{ $name }}')">
                    <span class="flex size-9 items-center justify-center rounded-full bg-raised shadow-md shadow-black/15 ring-1 ring-black/[0.08] transition-colors group-hover:bg-foreground group-hover:text-background group-focus-visible:bg-foreground group-focus-visible:text-background">
                        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-4"><path d="{{ $path }}" /></svg>
                    </span>
                    <span class="rounded-full bg-raised px-2.5 py-1 text-xs shadow-md shadow-black/15 ring-1 ring-black/[0.08] transition-colors group-hover:bg-foreground group-hover:text-background group-focus-visible:bg-foreground group-focus-visible:text-background">{{ $label }}</span>
                </button>
            @endforeach
        </div>
        <button type="button" x-ref="fanSlot" data-tool-slot aria-haspopup="menu" aria-controls="rm-tool-fan" aria-expanded="false"
            title="Swap for another tool"
            class="{{ $button }} relative bg-foreground text-background"
            x-bind:aria-expanded="fanOpen.toString()"
            x-bind:aria-label="fanTools[{{ $tool }}].label + ', swap the tool'"
            x-on:keydown.up.prevent.stop="openFan({{ $tool }}, {{ $canPoint }}, true)"
            x-on:click="fanOpen ? closeFan() : openFan({{ $tool }}, {{ $canPoint }}, $event.detail === 0)">
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="{{ $icon }}"><path d="{{ $tools['point'][2] }}" x-bind:d="fanTools[{{ $tool }}].icon" /></svg>
            <span x-text="fanTools[{{ $tool }}].label">Point</span>
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="-mr-0.5 size-3 shrink-0 opacity-60 transition-transform motion-reduce:transition-none" x-bind:class="fanOpen && 'rotate-180'"><path d="M4 10l4-4 4 4" /></svg>
        </button>
    </div>
    <button type="button" data-tool="page" aria-label="Whole page" title="One note on all of it"
        class="{{ $button }} text-zinc-600 hover:bg-chip hover:text-zinc-900"
        x-on:click="closeFan(false); {{ $pick }}('page')">
        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="{{ $icon }}"><path d="M3.5 2h9v12h-9zM6 5h4M6 8h4M6 11h2" /></svg>Page
    </button>
    <button type="button" data-pick-toggle x-show="{{ $canPoint }}" x-cloak title="When on, a click marks the whole part of the page under it"
        class="{{ $button }}"
        x-bind:class="pickOn ? 'bg-chip text-foreground' : 'text-zinc-500 hover:bg-chip/60 hover:text-zinc-900'"
        x-bind:aria-pressed="pickOn.toString()"
        x-on:click="togglePick()">
        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="{{ $icon }}"><path d="M2.5 5.5v-3h3M10.5 2.5h3v3M13.5 10.5v3h-3M5.5 13.5h-3v-3M6 6h4v4H6z" /></svg>Snap
    </button>
</div>
