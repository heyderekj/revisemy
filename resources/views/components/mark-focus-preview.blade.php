@props(['mark', 'compact' => false, 'imageUrl' => null])

@php
    $focus = \App\Support\MarkFocus::forMark($mark, $imageUrl);
    $overlay = $focus['overlay'];
    $point = $focus['point'];
    $ratio = max($focus['ratio'], 0.01);
@endphp

{{--
  Full image width, vertical band only. Outer max-height may clip; inner keeps
  true crop aspect so the capture never stretches and never loses horizontal content.
--}}
{{-- compact: the review page's popover and phone sheet, where the words matter more than the crop. --}}
<div @class([
    'w-full overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100',
    'max-h-[min(48dvh,28rem)] lg:max-h-[min(62dvh,36rem)]' => ! $compact,
    'max-h-[min(26svh,13rem)] md:max-h-[min(30svh,16rem)]' => $compact,
])>
    <div
        class="relative w-full bg-zinc-100 bg-no-repeat"
        style="aspect-ratio: {{ $ratio }}; {{ $focus['bg_style'] }}"
        role="img"
        aria-label="Cropped screenshot focused on mark M{{ $mark->number }}"
    >
        @if (isset($focus['parts']) || isset($focus['strokes']) || isset($focus['words']))
            <div class="contents" x-data="{ drawn: @js(\Illuminate\Support\Arr::only($focus, ['parts', 'strokes', 'pen', 'words'])), size: { w: 1000, h: @js(1000 / $ratio) } }">
                <x-mark-drawing source="drawn" size="size" />
            </div>
        @elseif ($overlay)
            <div
                class="pointer-events-none absolute rounded-md border-2 border-key bg-key/15"
                style="left: {{ $overlay['x'] * 100 }}%; top: {{ $overlay['y'] * 100 }}%; width: {{ $overlay['w'] * 100 }}%; height: {{ $overlay['h'] * 100 }}%;"
            ></div>
        @elseif ($point)
            <span
                class="pointer-events-none absolute flex h-6 min-w-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full px-1 text-[10px] font-semibold shadow ring-2 ring-white {{ $mark->markerClass() }}"
                style="left: {{ $point['x'] * 100 }}%; top: {{ $point['y'] * 100 }}%;"
            >M{{ $mark->number }}</span>
        @endif
    </div>
</div>
