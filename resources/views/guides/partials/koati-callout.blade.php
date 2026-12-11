{{-- The sibling product, named as a sibling: no link between the two, nothing sent either way (docs/positioning.md). --}}
<x-home-section>
    <div class="relative isolate overflow-hidden rounded-[28px] bg-[linear-gradient(140deg,var(--koati-canopy-from),var(--koati-canopy-to))] p-7 sm:p-10 text-koati-paper">
        <img src="{{ asset('images/koati-canopy.webp') }}" alt="" aria-hidden="true" loading="lazy" class="pointer-events-none absolute -inset-[6%] -z-10 h-[112%] w-[112%] max-w-none object-cover opacity-45 mix-blend-multiply">
        <div class="relative grid gap-8 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
            <div>
                <span class="flex size-10 items-center justify-center rounded-xl bg-koati-paper/90 p-2 shadow-xs">
                    <x-koati-mark class="size-full" />
                </span>
                <h2 class="mt-6 max-w-xl text-[clamp(1.5rem,3vw,2rem)] font-semibold leading-[1.12] tracking-tight text-pretty">ReviseMy remembers how the work looks. Koati remembers everything else.</h2>
                <p class="mt-3 max-w-xl text-[15px] leading-relaxed text-pretty text-koati-paper/85">
                    Koati is the inbox for agreed work: what clients asked for, what was agreed, and where the work lives. They work side by side, as separate products, so nothing moves between them unless you bring it.
                </p>
            </div>
            <div class="flex flex-col gap-4 md:w-72">
                <div class="rounded-2xl bg-koati-paper p-4 text-[13px] text-koati-ink shadow-sm" aria-hidden="true">
                    <p class="font-semibold">Autumn landing page</p>
                    <dl class="mt-3 space-y-2">
                        <div class="flex justify-between gap-3"><dt class="text-koati-ink/60">Asked</dt><dd>New hero, by Friday</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-koati-ink/60">Agreed</dt><dd class="font-medium">Yes, with Jenna</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-koati-ink/60">Lives in</dt><dd>Figma, Webflow</dd></div>
                    </dl>
                </div>
                <a href="https://gokoati.com" target="_blank" rel="noreferrer" class="inline-flex h-11 w-fit items-center gap-1.5 rounded-full bg-koati-ink px-5 text-sm font-medium text-koati-paper transition hover:opacity-90" onclick="if(window.fathom)fathom.trackEvent('Koati callout')">Visit Koati ↗</a>
            </div>
        </div>
    </div>
</x-home-section>
