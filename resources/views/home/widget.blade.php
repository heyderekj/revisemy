{{-- Homepage: the feedback widget, drawn at work on a site; /widget has it live. --}}
<section id="widget" class="scroll-mt-16" aria-labelledby="rm-widget">
    <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
        <h2 id="rm-widget" class="{{ $heading }}">
            Put it on your own site.<br><span class="text-zinc-400">One line of code.</span>
        </h2>
        <a href="/widget" class="link text-[15px] font-medium">Get the feedback widget →</a>
    </div>
    <div class="grid gap-px border-y border-border bg-border lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
        <div class="rm-dot-grid bg-well p-[var(--rm-pad)]">
            <x-widget-preview class="h-[25rem]" />
        </div>
        <ul class="grid gap-px text-[15px] leading-relaxed text-zinc-600">
            @foreach ([
                ['They draw on the page', 'Green for what they like, red for what they don’t.'],
                ['You decide what counts', 'Each note is a suggestion until you accept it.'],
                ['Show it to anyone, or a few', 'Everyone sees the button, or only people with your link.'],
            ] as [$title, $line])
                <li class="flex flex-col justify-center gap-1 bg-background px-[var(--rm-pad)] py-6">
                    <span class="font-medium text-zinc-900">{{ $title }}</span>
                    <span class="text-pretty">{{ $line }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
