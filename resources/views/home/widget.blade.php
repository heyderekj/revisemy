{{-- Homepage: the feedback widget, drawn at work on a site; /widget has it live. --}}
<section id="widget" class="scroll-mt-16" aria-labelledby="rm-widget">
    <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
        <h2 id="rm-widget" class="{{ $heading }}">
            Put it on your own site.<br><span class="text-zinc-400">One line of code.</span>
        </h2>
        <a href="/widget" class="link text-[15px] font-medium">Get the feedback widget →</a>
    </div>
    <div class="rm-dot-grid border-y border-border bg-well p-[var(--rm-pad)]">
        <x-widget-preview class="h-[25rem] sm:h-80" />
        <ul class="mt-6 grid gap-x-6 gap-y-2 text-[15px] text-zinc-600 sm:grid-cols-3">
            <li><span class="font-medium text-zinc-900">They draw on the page.</span> Green for what they like, red for what they don’t.</li>
            <li><span class="font-medium text-zinc-900">You decide what counts.</span> Each note is a suggestion until you accept it.</li>
            <li><span class="font-medium text-zinc-900">Show it to anyone, or a few.</span> Everyone sees the button, or only people with your link.</li>
        </ul>
    </div>
</section>
