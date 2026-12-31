{{-- Homepage: the feedback widget, drawn at work on a site. The pens, words and
     colours are the real ones (resources/js/widget.js); /widget has it live. --}}
<section id="widget" class="scroll-mt-16" aria-labelledby="rm-widget">
    <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
        <h2 id="rm-widget" class="{{ $heading }}">
            Put it on your own site.<br><span class="text-zinc-400">One line of code.</span>
        </h2>
        <a href="/widget" class="link text-[15px] font-medium">Get the feedback widget →</a>
    </div>
    <div class="rm-dot-grid border-y border-border bg-well p-[var(--rm-pad)]">
        <div class="relative h-[25rem] overflow-hidden sm:h-80 rounded-2xl bg-raised shadow-sm ring-1 ring-border" aria-hidden="true">
            <div class="flex justify-between border-b border-border px-5 py-3 text-xs text-zinc-500 sm:px-8"><span class="font-medium text-zinc-900">Fieldnote</span><span>Coffee · Plans</span></div>
            <div class="px-5 pt-6 sm:px-8 sm:pt-10">
                <p class="relative inline-block text-xl font-semibold leading-tight text-zinc-900 sm:text-3xl">
                    Fresh beans every two weeks.
                    <svg class="absolute -inset-x-4 -inset-y-3 h-[calc(100%+1.5rem)] w-[calc(100%+2rem)] text-done" viewBox="0 0 100 40" preserveAspectRatio="none" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path vector-effect="non-scaling-stroke" d="M12 7C40 1 92 2 97 17c4 14-34 21-62 20C12 36 1 28 3 18 5 9 24 4 46 4" /></svg>
                </p>
                <div class="mt-6 hidden h-2 w-2/5 rounded bg-chip sm:block"></div>
                <p class="mt-6"><span class="relative inline-block rounded-md bg-zinc-900 px-3 py-2 text-xs text-zinc-50">
                    Choose a coffee plan
                    <svg class="absolute -inset-x-3 -inset-y-2.5 h-[calc(100%+1.25rem)] w-[calc(100%+1.5rem)] text-problem" viewBox="0 0 100 40" preserveAspectRatio="none" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path vector-effect="non-scaling-stroke" d="M10 8C36 1 90 1 96 16c5 15-32 22-60 21C13 36 2 29 3 18 5 8 26 3 50 5" /></svg>
                </span></p>
            </div>
            <div class="absolute bottom-4 right-4 w-52 rounded-2xl bg-lift p-3 text-xs text-zinc-900 shadow-lg ring-1 ring-border sm:bottom-6 sm:right-6 sm:w-60 sm:p-4">
                <p class="text-sm font-semibold">Feedback</p>
                <div class="mt-2.5 grid grid-cols-2 gap-2 text-center font-medium">
                    @foreach (['Like' => 'text-done', 'Don’t like' => 'text-problem'] as $pen => $colour)
                        <span class="rounded-xl py-2 ring-1 ring-border">
                            <svg class="mx-auto mb-0.5 h-3 w-10 {{ $colour }}" viewBox="0 0 100 28" fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 20C14 10 23 4 29 6c8 3-4 15 4 17 10 3 19-17 29-15 8 2-2 13 6 15 9 2 18-6 27-12" /></svg>
                            {{ $pen }}
                        </span>
                    @endforeach
                </div>
                <p class="mt-2 rounded-xl bg-well px-3 py-2.5 leading-snug">Love the headline. The button gets lost.</p>
                <p class="btn-lit mt-2 rounded-full py-2 text-center font-medium">Send</p>
            </div>
        </div>
        <ul class="mt-6 grid gap-x-6 gap-y-2 text-[15px] text-zinc-600 sm:grid-cols-3">
            <li><span class="font-medium text-zinc-900">They draw on the page.</span> Green for what they like, red for what they don’t.</li>
            <li><span class="font-medium text-zinc-900">You decide what counts.</span> Each note is a suggestion until you accept it.</li>
            <li><span class="font-medium text-zinc-900">Show it to anyone, or a few.</span> Everyone sees the button, or only people with your link.</li>
        </ul>
    </div>
</section>
