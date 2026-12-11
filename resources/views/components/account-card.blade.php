@props([
    // The flux icon on the tile above the heading.
    'icon' => 'arrow-right-end-on-rectangle',
])

{{-- The one card every sign-in and invite screen sits in: the wordmark home,
     then a lifted card on the same dot grid a review sits on, with a mark
     pinned to its tile, then a quiet footer. --}}
<div class="rm-desk flex min-h-svh flex-col">
    <main class="rm-shell rm-dot-grid overflow-y-auto bg-well">
        <div class="flex min-h-full flex-1 flex-col items-center justify-center px-5 py-12 sm:px-8 sm:py-16">
            <div class="w-full max-w-sm">
                <a href="{{ url('/') }}" class="inline-flex rounded-lg" aria-label="ReviseMy home">
                    <x-revisemy-logo variant="wordmark" size="sm" />
                </a>

                <div class="mt-6 rounded-3xl bg-raised p-6 shadow-sm ring-1 ring-black/[0.06] sm:p-7 dark:bg-card dark:shadow-none dark:ring-white/[0.08]">
                    <span class="relative inline-flex size-11 items-center justify-center rounded-2xl bg-well text-foreground ring-1 ring-black/[0.05] dark:ring-white/[0.06]">
                        <flux:icon :name="$icon" variant="outline" class="size-5" />
                        <span class="absolute -top-2 -right-3 flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-[0.625rem] font-semibold shadow-sm ring-2 ring-raised dark:ring-card {{ (new \App\Models\Annotation)->markerClass() }}" aria-hidden="true">M1</span>
                    </span>

                    <div {{ $attributes->class('mt-5') }}>
                        {{ $slot }}
                    </div>
                </div>

                @isset($footer)
                    <div class="mt-5 px-1 text-center text-xs leading-relaxed text-pretty text-muted-foreground">
                        {{ $footer }}
                    </div>
                @endisset
            </div>
        </div>
    </main>
</div>
