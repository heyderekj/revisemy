{{-- The feedback widget at work on somebody's site, drawn with tokens. The pens,
     words and colours are the real ones (resources/js/widget.js). On the
     homepage and /widget; give it a height. --}}
<div {{ $attributes->class('relative overflow-hidden rounded-2xl bg-raised shadow-sm ring-1 ring-border') }} aria-hidden="true">
    <div class="flex justify-between border-b border-border px-5 py-3 text-xs text-zinc-500 sm:px-8"><span class="font-medium text-zinc-900">Fieldnote</span><span>Coffee · Plans</span></div>
    <div class="px-5 pt-6 sm:px-8 sm:pt-10">
        <p class="relative inline-block text-xl font-semibold leading-tight text-zinc-900 sm:text-3xl">
            Fresh beans every two weeks.
            <svg class="absolute -inset-x-5 -inset-y-3 h-[calc(100%+1.5rem)] w-[calc(100%+2.5rem)] text-done" viewBox="0 0 100 40" preserveAspectRatio="none" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path vector-effect="non-scaling-stroke" d="M15 5C40 1 82 1 93 6c7 5 7 23 0 28-12 6-73 6-85 0C0 29 1 11 8 6 18 2 36 3 50 5" /></svg>
        </p>
        <div class="mt-6 hidden h-2 w-2/5 rounded bg-chip sm:block"></div>
        <p class="mt-6"><span class="relative inline-block rounded-md bg-zinc-900 px-3 py-2 text-xs text-zinc-50">
            Choose a coffee plan
            <svg class="absolute -inset-x-3 -inset-y-2.5 h-[calc(100%+1.25rem)] w-[calc(100%+1.5rem)] text-problem" viewBox="0 0 100 40" preserveAspectRatio="none" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path vector-effect="non-scaling-stroke" d="M13 6C38 1 84 1 93 7c7 6 6 22-1 27-12 6-72 5-84 0C0 28 2 11 9 6c10-4 27-3 43 0" /></svg>
        </span></p>
    </div>
    <div class="absolute bottom-4 right-4 w-52 rounded-2xl bg-lift p-3 text-xs text-zinc-900 shadow-lg ring-1 ring-border sm:bottom-6 sm:right-6 sm:w-60 sm:p-4">
        <p class="flex items-center gap-2 text-sm font-semibold"><x-revisemy-logo class="!size-5" />Feedback</p>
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
