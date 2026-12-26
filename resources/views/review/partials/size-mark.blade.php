{{-- A mark in the all-sizes view, or on a size it covers from another one (dashed). --}}
<div @class(['pointer-events-none absolute z-[7]', 'opacity-50' => $mark->isSettled()])
    style="left: {{ $box['x'] * 100 }}%; top: {{ $box['y'] * 100 }}%; width: {{ $box['w'] * 100 }}%; height: {{ $box['h'] * 100 }}%;"
    @if ($covering) data-covering-mark="{{ $mark->id }}" @endif>
    @if ($box['w'] > 0)
        <div @class(['absolute inset-0 rounded-md border-2 border-key/80', 'border-dashed' => $covering, 'bg-key/10' => ! $covering])></div>
    @endif
    <button type="button"
        class="pointer-events-auto absolute flex h-6 min-w-6 items-center justify-center rounded-full px-0.5 text-xs font-semibold shadow-sm ring-2 ring-white {{ $box['y'] < 0.03 ? 'top-0' : '-top-2' }} {{ $box['x'] < 0.03 ? 'left-0' : '-left-2' }} {{ $mark->markerClass() }}"
        aria-label="Open mark M{{ $mark->number }}{{ $covering ? ', made on '.$mark->pointing['sizes']['from'] : '' }}"
        @if ($covering) title="Made on {{ $mark->pointing['sizes']['from'] }}. It covers this size too." @endif
        x-on:click.stop="overview = false; $store.rmFocus.open({{ $mark->id }}, 'canvas')"
    >M{{ $mark->number }}</button>
</div>
