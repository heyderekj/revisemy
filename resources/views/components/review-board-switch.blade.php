{{-- The owner's two views of one review: the shot to mark, the board to track
     the marks. A trough with the active segment raised, as in the canvas
     toolbar. The count is the marks still open, so the board says when it has work. --}}
@props(['review', 'active' => 'review', 'count' => 0])

@php
    $segment = 'relative tap-y inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-[13px] font-medium whitespace-nowrap transition-colors';
    $on = 'bg-raised text-zinc-900 shadow-xs ring-1 ring-black/[0.06]';
    $off = 'text-zinc-500 hover:text-zinc-900';
@endphp

<nav {{ $attributes->class('inline-flex shrink-0 items-center rounded-full bg-chip p-0.5') }} aria-label="Review views" data-view-switch>
    <a href="{{ $review->reviewUrl() }}" aria-label="Review" @class([$segment, $active === 'review' ? $on : $off]) @if ($active === 'review') aria-current="page" @endif>
        <flux:icon.photo variant="micro" class="size-3.5" />
        <span class="hidden sm:inline">Review</span>
    </a>
    <a href="{{ $review->boardUrl() }}" aria-label="Board{{ $count > 0 ? ', '.$count.' open' : '' }}" @class([$segment, $active === 'board' ? $on : $off]) @if ($active === 'board') aria-current="page" @endif>
        <flux:icon.view-columns variant="micro" class="size-3.5" />
        <span class="hidden sm:inline">Board</span>
        @if ($count > 0)
            <span class="tabular-nums text-zinc-400">{{ $count }}</span>
        @endif
    </a>
</nav>
