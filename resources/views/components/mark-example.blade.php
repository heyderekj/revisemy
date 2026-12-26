{{-- Show an example: a picture pasted or picked to go with the note, on the
     review page and in the inline review. `model` is the JS expression that
     holds it as a data URL. `show` draws the picture itself; without it this is
     the button that adds one. --}}
@props(['model', 'show' => false])
@if ($show)
    <div class="flex items-center gap-2 rounded-lg bg-well p-1.5" x-show="{{ $model }}" x-cloak data-mark-example>
        <img x-bind:src="{{ $model }} || ''" alt="Your example" class="h-14 w-20 shrink-0 rounded-md bg-white object-contain ring-1 ring-black/[0.07]">
        <span class="min-w-0 flex-1 text-sm text-zinc-700 md:text-xs">Like this</span>
        <button type="button" class="h-9 shrink-0 rounded-md px-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-chip hover:text-zinc-900 md:h-6 md:text-xs" x-on:click="{{ $model }} = null">Remove</button>
    </div>
@else
    <div {{ $attributes->class('shrink-0') }}
        x-data="{ failed: false, async take(file) { const picture = await window.rmPicture(file); this.failed = ! picture; if (picture) {{ $model }} = picture; } }"
        x-on:paste.window="
            const file = Array.from($event.clipboardData?.files || []).find((item) => item.type.startsWith('image/'));
            if (file && $root.offsetParent) { $event.preventDefault(); take(file); }
        ">
        <button type="button" x-on:click="$refs.file.click()"
            class="flex size-11 items-center justify-center rounded-full text-zinc-600 transition-colors hover:bg-chip hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-key md:size-8"
            aria-label="Show an example" x-bind:title="failed ? 'That file isn’t a picture we can read' : 'Show an example: pick a picture, or paste one'"
            x-bind:class="failed && 'text-problem-ink'">
            <flux:icon.photo variant="micro" class="size-4" />
        </button>
        <input type="file" accept="image/*" class="hidden" x-ref="file" aria-label="Pick a picture" x-on:change="take($event.target.files[0]); $event.target.value = ''">
    </div>
@endif
