{{-- Homepage: the decision record, beside what the agent reads. The fifth loop card (home.decisions-step) points here. --}}
<section id="decisions" class="scroll-mt-16" aria-labelledby="rm-decisions">
    <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
        <h2 id="rm-decisions" class="text-[clamp(1.625rem,3.2vw,2rem)] font-semibold leading-[1.15] tracking-tight text-zinc-900">
            It remembers what you decided.<br><span class="text-zinc-400">So you never fix the same thing twice.</span>
        </h2>
        <a href="/decisions" class="link text-[15px] font-medium">How decisions work →</a>
    </div>
    <div class="rm-dot-grid border-y border-border bg-well p-[var(--rm-pad)]">
        <div class="-mt-10">@include('guides.partials.decisions-hero')</div>
        <ul class="mt-6 grid gap-x-6 gap-y-2 text-[15px] text-zinc-600 sm:grid-cols-3">
            <li><span class="font-medium text-zinc-900">Fills itself.</span> Every keep, answer and approval lands in the record.</li>
            <li><span class="font-medium text-zinc-900">Add your own rules.</span> “Buttons stay fully round” holds on every page.</li>
            <li><span class="font-medium text-zinc-900">Free on every plan.</span> Shared with your team on Plus.</li>
        </ul>
    </div>
</section>
