{{-- The leaves are a black, alpha-only image (no blend mode: a blended layer that moves gets clipped to its unmoved box in Chromium). The sibling product, named as a sibling: no link between the two, nothing sent either way (docs/positioning.md). --}}
<x-home-section>
    <div class="relative isolate flex [clip-path:inset(0_round_1rem)] flex-col gap-4 overflow-hidden rounded-2xl bg-[linear-gradient(140deg,var(--koati-canopy-from),var(--koati-canopy-to))] p-5 text-koati-paper sm:flex-row sm:items-center sm:gap-5 sm:px-6">
        <img src="{{ asset('images/koati-canopy.webp') }}" alt="" aria-hidden="true" loading="lazy" class="pointer-events-none absolute inset-0 -z-10 size-full max-w-none object-cover opacity-45 rm-canopy-sway">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-koati-paper/90 p-2 shadow-xs">
            <x-koati-mark class="size-full" />
        </span>
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-semibold leading-snug text-pretty">ReviseMy remembers how the work looks. Koati remembers everything else.</h2>
            <p class="mt-0.5 text-sm leading-snug text-pretty text-koati-paper/85">Koati is the inbox for agreed work, a separate product from the same team.</p>
        </div>
        <a href="https://gokoati.com" target="_blank" rel="noreferrer" class="inline-flex h-10 w-fit shrink-0 items-center gap-1.5 rounded-full bg-koati-ink px-4 text-sm font-medium text-koati-paper transition hover:opacity-90" onclick="if(window.fathom)fathom.trackEvent('Koati callout')">Visit Koati ↗</a>
    </div>
</x-home-section>
