{{-- Every size of this page side by side, with its marks and the ones made on
     another size that cover the same part. Click a size to mark it up. --}}
<div class="min-h-0 flex-1 overflow-auto overscroll-contain px-3 pt-3 pb-20 md:pl-6 md:pr-[calc(1.5rem-var(--rm-bar,0px))] md:[scrollbar-gutter:stable]" data-all-sizes x-show="overview" x-cloak x-on:keydown.escape.window="overview = false"
    x-data="{ seen: [], init() { try { this.seen = JSON.parse(localStorage.getItem('rm-seen-{{ $review->public_id }}')) || []; } catch (e) {} } }">
    <div class="mx-auto flex w-max min-w-full items-start justify-center gap-4 md:w-auto md:gap-6">
        @foreach ($sizeShots as $sizeShot)
            @php($at = $review->screenshots->search(fn ($other) => $other->id === $sizeShot->id))
            @php($covering = $this->coveringMarks($sizeShot))
            @php($count = $sizeShot->annotations->count() + $covering->count())
            <div class="min-w-32 max-md:shrink-0 max-md:!basis-auto max-md:w-[60vw]" wire:key="size-{{ $sizeShot->id }}"
                style="flex: {{ max(1, (int) round(sqrt((int) $sizeShot->meta['css_width']) * 10)) }} 1 0%; max-width: {{ (int) $sizeShot->meta['css_width'] }}px">
                <div class="mb-2 flex flex-col whitespace-nowrap">
                    <span class="text-sm font-medium text-zinc-900">{{ \App\Support\MarkSizes::label($sizeShot) }}</span>
                    <span class="text-xs text-muted-foreground">
                        {{ $count === 0 ? 'No marks' : $count.' '.\Illuminate\Support\Str::plural('mark', $count) }}<span x-cloak x-show="! seen.includes({{ $sizeShot->id }})"> · Not opened yet</span>
                    </span>
                </div>
                <div class="relative overflow-hidden rounded-lg bg-raised shadow-[0_1px_3px_rgba(0,0,0,0.06),0_8px_24px_rgba(0,0,0,0.05)]">
                    <button type="button" class="block w-full cursor-pointer focus-visible:outline-key" aria-label="Open {{ \App\Support\MarkSizes::label($sizeShot) }}"
                        x-on:click="overview = false; changeShot({{ $at }})">
                        <img class="block h-auto w-full" src="{{ $sizeShot->url() }}" alt="" loading="lazy"
                            @if ($sizeShot->width) width="{{ $sizeShot->width }}" height="{{ $sizeShot->height }}" @endif>
                    </button>
                    @foreach ($sizeShot->annotations->reject(fn ($mark) => isset($mark->pointing['whole'])) as $mark)
                        @php($box = $mark->region() ?? ['x' => $mark->x, 'y' => $mark->y, 'w' => 0, 'h' => 0])
                        @include('review.partials.size-mark', ['covering' => false])
                    @endforeach
                    @foreach ($covering as $mark)
                        @php($box = \App\Support\MarkSizes::areaOn($mark->pointing['sizes'], $sizeShot))
                        @include('review.partials.size-mark', ['covering' => true])
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</div>
