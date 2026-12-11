<?php

use Livewire\Component;

/*
 * The homepage. Connecting lives in <livewire:connect-hub>, so the page
 * itself keeps no state. Everything past the essentials lives in the docs.
 */
new class extends Component
{
};
?>

<x-site-shell fathom="Start a review" header-event="Start a review header" :show-reviews-button="true">
    @php
        $pricingEnabled = (bool) config('billing.pricing_enabled', false);
        $freeCredits = (int) config('billing.plans.free.credits', 40);
        $plusCredits = (int) config('billing.plans.pro.credits', 150);
        $freeRetention = (int) config('billing.plans.free.review_retention_days', 7);
        $plusRetention = (int) config('billing.plans.pro.review_retention_days', 90);
        $plusPrice = (int) config('billing.plans.pro.price_usd', 10);
        $freeRenews = (bool) config('billing.plans.free.renews', true);
        $pack = collect(config('billing.packs', []))->first();
        $heading = 'text-[clamp(1.625rem,3.2vw,2rem)] font-semibold leading-[1.15] tracking-tight text-zinc-900';
    @endphp

    {{-- Hero: the yellow ground, with the review and the chat that opened it overlapping its foot. --}}
    <section class="@container/hero px-3 pt-3 sm:px-6 sm:pt-6" aria-labelledby="rm-hero-heading">
        <div class="rm-dot-ink rounded-[28px] bg-key px-6 pb-[clamp(9rem,20vw,13rem)] pt-12 text-accent-contrast sm:px-10 sm:pt-16">
            <div class="grid gap-8 @min-[52rem]/hero:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] @min-[52rem]/hero:items-end">
                <h1 id="rm-hero-heading" class="rm-fade-up text-[clamp(2.75rem,7.5vw,4.75rem)] font-bold leading-[0.98] tracking-[-0.035em]">
                    Mark it up.<br>
                    Your agent fixes.
                </h1>
                <div class="rm-fade-up-delay min-w-0">
                    <p class="max-w-md text-[17px] leading-relaxed text-pretty">
                        Visual feedback for agencies, their clients and the agents doing the work. Paste a link to try it.
                    </p>
                    <form action="{{ route('reviews.new') }}" method="get" class="mt-5 flex max-w-md flex-wrap gap-2 rounded-2xl bg-background p-1.5 shadow-xs">
                        <label for="rm-hero-url" class="sr-only">Page address</label>
                        <input
                            id="rm-hero-url"
                            name="url"
                            type="text"
                            inputmode="url"
                            autocomplete="url"
                            placeholder="your-site.com"
                            class="h-11 min-w-0 flex-1 basis-40 rounded-xl bg-transparent px-3 text-base text-zinc-900 placeholder:text-zinc-400 focus:outline-none"
                        >
                        <button
                            type="submit"
                            class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-xl bg-zinc-900 px-5 text-sm font-medium text-zinc-50 transition-colors hover:bg-zinc-800"
                            onclick="if(window.fathom)fathom.trackEvent('Start a review hero')"
                        >
                            Start a review
                            <flux:icon.arrow-right variant="micro" class="size-4" />
                        </button>
                    </form>
                    <p class="mt-3 text-[13px]">
                        Or <a href="{{ route('reviews.new') }}" class="underline underline-offset-2">add a screenshot, PDF or email</a>.
                        Already use an agent? <a href="#setup" class="underline underline-offset-2">Connect it</a>.
                    </p>
                </div>
            </div>
        </div>

        <div class="relative -mt-[clamp(7rem,16vw,10.5rem)] grid gap-4 px-2 sm:px-6 @min-[60rem]/hero:grid-cols-[minmax(0,1fr)_19rem] @min-[60rem]/hero:items-start">
            <div class="min-w-0 overflow-hidden rounded-2xl bg-raised shadow-lg ring-1 ring-border">
                <x-hero-loop-preview />
            </div>
            <div class="hidden rounded-2xl bg-raised p-4 shadow-lg ring-1 ring-border @min-[60rem]/hero:block">
                <p class="mb-3 text-xs font-medium text-muted-foreground">Your agent</p>
                <x-hero-preview-chat />
            </div>
        </div>
    </section>

    {{-- How it works: numbered rows between hairlines. --}}
    <section id="how" class="mt-16 scroll-mt-16 border-t border-border sm:mt-20" aria-labelledby="rm-how">
        <h2 id="rm-how" class="px-[var(--rm-pad)] pb-8 pt-16 {{ $heading }}">
            From a link to approved.<br><span class="text-zinc-400">Nobody has to guess.</span>
        </h2>
        <ol class="border-t border-border">
            @foreach ([
                ['Open a review', 'Paste a link or add a file. Or ask your agent, and it sends you the link.'],
                ['Mark what matters', 'Point to a spot, an area or an element, and say what should change.'],
                ['Bring in a client', 'Send a guest link. They mark and reply without an account.'],
                ['Check the next pass', 'Your agent fixes each mark. Verify it, reopen it, or approve the whole thing.'],
            ] as $i => [$title, $line])
                <li class="grid grid-cols-[2.5rem_minmax(0,1fr)] gap-x-3 gap-y-1 border-b border-border px-[var(--rm-pad)] py-5 text-[15px] leading-relaxed sm:grid-cols-[3.5rem_13rem_minmax(0,1fr)]">
                    <span class="tabular-nums text-zinc-400">{{ sprintf('%02d', $i + 1) }}</span>
                    <span class="font-medium text-zinc-900">{{ $title }}</span>
                    <span class="col-start-2 text-zinc-600 sm:col-start-auto">{{ $line }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Who it's for: two cells, each led by a picture. --}}
    <section id="who" class="scroll-mt-16" aria-labelledby="rm-who">
        <h2 id="rm-who" class="px-[var(--rm-pad)] pb-8 pt-16 {{ $heading }}">
            For the people giving feedback.<br><span class="text-zinc-400">And the agents acting on it.</span>
        </h2>
        <div class="grid gap-px border-y border-border bg-border md:grid-cols-2">
            <div class="flex flex-col gap-5 bg-background px-[var(--rm-pad)] pb-9 pt-8">
                <div class="rm-dot-ink relative h-64 overflow-hidden rounded-2xl bg-key text-accent-contrast" aria-hidden="true">
                    <div class="absolute inset-x-5 -bottom-5 top-5 rounded-xl bg-raised p-4 text-zinc-900 shadow-lg ring-1 ring-border sm:right-20">
                        <div class="flex justify-between text-[11px] text-zinc-500"><span>fieldnote.coffee</span><span>Guest · Sam</span></div>
                        <p class="mt-3 rounded-md border-2 border-dashed border-zinc-900 px-2 py-1 text-[17px] font-semibold leading-tight">Fresh beans every two weeks.</p>
                        <div class="mt-3 h-2 w-4/5 rounded bg-chip"></div>
                        <div class="mt-1.5 h-2 w-1/2 rounded bg-chip"></div>
                        <span class="mt-4 inline-block rounded-md bg-zinc-900 px-2.5 py-1.5 text-[11px] text-zinc-50">Choose a coffee plan</span>
                    </div>
                    <div class="absolute right-4 top-24 w-48 rounded-xl bg-zinc-900 p-3 text-xs leading-snug text-zinc-50 shadow-lg">
                        <p class="flex items-center gap-1.5 font-medium"><span class="grid size-[18px] place-items-center rounded-full bg-key text-[10px] font-semibold text-accent-contrast">S</span>Sam · client</p>
                        <p class="mt-1">Make the button say “Pick your roast”.</p>
                    </div>
                    <span class="absolute bottom-4 right-4 inline-flex items-center gap-1 rounded-full bg-raised px-3 py-1.5 text-xs font-medium text-zinc-900 ring-1 ring-border">
                        <flux:icon.check variant="micro" class="size-3.5 text-done" /> Approved by Sam
                    </span>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">Agencies and reviewers</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-zinc-600">Send a client a guest link. They mark it up without an account, and you get sign-off on the page itself.</p>
                </div>
                <ul class="flex flex-wrap gap-1.5 text-[13px] text-zinc-700">
                    @foreach (['Guest links', 'Before and after', 'PDF markup', 'Sign-off'] as $tag)
                        <li class="rounded-full px-2.5 py-1 ring-1 ring-border">{{ $tag }}</li>
                    @endforeach
                </ul>
                <a href="/guest-links" class="link text-[15px] font-medium">Share a review with a client →</a>
            </div>

            <div class="flex flex-col gap-5 bg-background px-[var(--rm-pad)] pb-9 pt-8">
                <div class="relative h-64 overflow-hidden rounded-2xl bg-zinc-900 p-5 font-mono text-zinc-200" aria-hidden="true">
                    <div class="rounded-xl bg-zinc-800 px-4 py-3 text-xs leading-relaxed ring-1 ring-zinc-700">
                        <p class="text-zinc-400"># ReviseMy connected</p>
                        <p><span class="text-key">create_review</span>(images: [desktop, phone])</p>
                        <p class="text-zinc-400">→ waiting on you</p>
                        <p><span class="text-key">get_review</span>() → next_action: <span class="text-zinc-50">fix</span></p>
                    </div>
                    <div class="absolute bottom-5 left-5 flex gap-2 font-sans text-xs font-medium">
                        <span class="rounded-lg bg-zinc-700 px-2.5 py-1.5 text-zinc-50">M1 · fix</span>
                        <span class="rounded-lg bg-zinc-700 px-2.5 py-1.5 text-zinc-50">M2 · reply</span>
                        <span class="rounded-lg bg-key px-2.5 py-1.5 text-accent-contrast">Pass 2 →</span>
                    </div>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">Builders and their agents</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-zinc-600">Put a person between “the agent made it” and “it ships”. Your agent reads the marks as work and opens the next pass.</p>
                </div>
                <ul class="flex flex-wrap gap-1.5 text-[13px] text-zinc-700">
                    @foreach (['MCP server', 'REST API', 'Webhooks', 'Open source'] as $tag)
                        <li class="rounded-full px-2.5 py-1 ring-1 ring-border">{{ $tag }}</li>
                    @endforeach
                </ul>
                <a href="/docs/developers" class="link text-[15px] font-medium">Read the developer docs →</a>
            </div>
        </div>
    </section>

    {{-- How an agent drives it: what it hears back after each review, as four small screens. --}}
    <section id="agents" class="scroll-mt-16" aria-labelledby="rm-agents">
        <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
            <h2 id="rm-agents" class="{{ $heading }}">
                A review your agent can drive.<br><span class="text-zinc-400">It always knows the next step.</span>
            </h2>
            <a href="/docs/review-loop" class="link text-[15px] font-medium">How the loop works →</a>
        </div>
        <ol class="rm-dot-grid grid gap-4 border-y border-border bg-well p-[var(--rm-pad)] sm:grid-cols-2 lg:grid-cols-4">
            <li class="flex flex-col gap-3">
                <div class="flex h-52 flex-col justify-center gap-2.5 rounded-2xl bg-raised p-4 shadow-sm ring-1 ring-border" aria-hidden="true">
                    <p class="self-end rounded-xl rounded-br-sm bg-zinc-900 px-3 py-2 text-xs text-zinc-50">Check the new page.</p>
                    <div class="rounded-xl p-2.5 text-xs leading-snug ring-1 ring-border">
                        <p class="font-medium text-zinc-900">Fieldnote Coffee</p>
                        <p class="text-zinc-500">Pass 1 · waiting on you</p>
                    </div>
                </div>
                <p class="flex items-center gap-2 text-[15px] font-medium text-zinc-900"><code class="rounded-full bg-raised px-2.5 py-0.5 font-mono text-[13px] font-normal ring-1 ring-border">wait</code> It sends you the link</p>
            </li>
            <li class="flex flex-col gap-3">
                <div class="relative h-52 rounded-2xl bg-raised p-4 shadow-sm ring-1 ring-border" aria-hidden="true">
                    <p class="rounded-md border-2 border-key bg-key/15 px-2 py-1 text-[15px] font-semibold leading-tight text-zinc-900">We roast coffee in Des Moines.</p>
                    <div class="mt-2.5 h-1.5 w-3/4 rounded bg-chip"></div>
                    <div class="mt-1.5 h-1.5 w-1/2 rounded bg-chip"></div>
                    <span class="absolute left-1.5 top-2 rounded-full bg-key px-1.5 text-[11px] font-bold text-accent-contrast">M1</span>
                    <p class="absolute inset-x-4 bottom-3.5 rounded-lg bg-zinc-900 px-2.5 py-2 text-xs text-zinc-50">Fixing M1 · Lead with the subscription</p>
                </div>
                <p class="flex items-center gap-2 text-[15px] font-medium text-zinc-900"><code class="rounded-full bg-key px-2.5 py-0.5 font-mono text-[13px] font-normal text-accent-contrast">fix</code> It works through your marks</p>
            </li>
            <li class="flex flex-col gap-3">
                <div class="grid h-52 grid-cols-2 grid-rows-[auto_minmax(0,1fr)] gap-2 rounded-2xl bg-raised p-4 shadow-sm ring-1 ring-border" aria-hidden="true">
                    <p class="text-[11px] text-zinc-500">Pass 1</p>
                    <p class="text-[11px] font-medium text-zinc-900">Pass 2</p>
                    <p class="rounded-lg bg-well p-2.5 text-[13px] font-semibold leading-tight text-zinc-400">We roast coffee in Des Moines.</p>
                    <p class="rounded-lg bg-key/15 p-2.5 text-[13px] font-semibold leading-tight text-zinc-900 ring-2 ring-key">Fresh beans every two weeks.</p>
                </div>
                <p class="flex items-center gap-2 text-[15px] font-medium text-zinc-900"><code class="whitespace-nowrap rounded-full bg-key/25 px-2.5 py-0.5 font-mono text-[13px] font-normal">next pass</code> You check before and after</p>
            </li>
            <li class="flex flex-col gap-3">
                <div class="rm-dot-ink flex h-52 flex-col items-center justify-center gap-2 rounded-2xl bg-key text-accent-contrast shadow-sm" aria-hidden="true">
                    <span class="grid size-14 place-items-center rounded-full bg-zinc-900 dark:bg-black">
                        <flux:icon.check class="size-7 text-key" />
                    </span>
                    <p class="text-xl font-bold">Approved</p>
                    <p class="text-xs">3 marks verified · Pass 2</p>
                </div>
                <p class="flex items-center gap-2 text-[15px] font-medium text-zinc-900"><code class="rounded-full bg-zinc-900 px-2.5 py-0.5 font-mono text-[13px] font-normal text-zinc-50">stop</code> You approve. It ships.</p>
            </li>
        </ol>
    </section>

    {{-- Memory and teams: what a project remembers, and who shares it. --}}
    <section id="decisions" class="scroll-mt-16" aria-labelledby="rm-decisions">
        <h2 id="rm-decisions" class="px-[var(--rm-pad)] pb-8 pt-16 {{ $heading }}">
            It remembers what you settled.<br><span class="text-zinc-400">So your agent never undoes it.</span>
        </h2>
        <div class="grid gap-px border-y border-border bg-border md:grid-cols-2">
            <div class="flex flex-col gap-5 bg-background px-[var(--rm-pad)] pb-9 pt-8">
                <div class="rm-dot-grid relative h-64 overflow-hidden rounded-2xl bg-well" aria-hidden="true">
                    <div class="absolute inset-x-5 -bottom-4 top-5 rounded-xl bg-raised p-4 shadow-lg ring-1 ring-border sm:right-16">
                        <div class="flex items-center justify-between text-[11px] text-zinc-500">
                            <span class="font-medium text-zinc-900">Decisions</span><span>fieldnote.coffee · 5</span>
                        </div>
                        <ul class="mt-3 space-y-2 text-[13px] leading-snug text-zinc-900">
                            @foreach ([
                                ['Rule', 'Buttons use sentence case', 'bg-zinc-900 text-zinc-50'],
                                ['Kept', 'Photo of the roaster in the hero', 'bg-key text-accent-contrast'],
                                ['Answered', 'Ship every one or two weeks', 'bg-key/25 text-zinc-900'],
                                ['Fixed', 'Button reads “Pick your roast”', 'bg-done-soft text-done-ink'],
                                ['Approved', 'Pass 3, by Sam', 'bg-chip text-zinc-700'],
                            ] as [$kind, $text, $chip])
                                <li class="flex items-center gap-2">
                                    <span class="inline-flex w-[4.75rem] shrink-0 justify-center rounded-full px-2 py-0.5 text-[11px] font-medium {{ $chip }}">{{ $kind }}</span>
                                    <span class="truncate">{{ $text }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <span class="absolute bottom-4 right-4 rounded-lg bg-zinc-900 px-2.5 py-1.5 font-mono text-[11px] text-zinc-50 shadow-lg dark:bg-black dark:ring-1 dark:ring-white/10"><span class="text-key">get_project_context</span>()</span>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">A decision record for every project</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-zinc-600">Reviews of the same site share a project. What you keep, answer, verify and approve is written down, and your agent reads it before every pass.</p>
                </div>
                <ul class="flex flex-wrap gap-1.5 text-[13px] text-zinc-700">
                    @foreach (['Rules', 'Kept', 'Answered', 'Approved'] as $tag)
                        <li class="rounded-full px-2.5 py-1 ring-1 ring-border">{{ $tag }}</li>
                    @endforeach
                </ul>
                <a href="/decisions" class="link text-[15px] font-medium">How decisions work →</a>
            </div>

            <div class="flex flex-col gap-5 bg-background px-[var(--rm-pad)] pb-9 pt-8">
                <div class="rm-dot-ink relative h-64 overflow-hidden rounded-2xl bg-key text-accent-contrast" aria-hidden="true">
                    <div class="absolute inset-x-5 -bottom-4 top-5 rounded-xl bg-raised p-4 text-zinc-900 shadow-lg ring-1 ring-border sm:left-16">
                        <p class="text-[11px] font-medium text-zinc-900">People</p>
                        <ul class="mt-3 space-y-2.5 text-[13px]">
                            @foreach ([['D', 'derek@studio.com', 'Owner'], ['S', 'sam@fieldnote.coffee', null], ['P', 'priya@studio.com', null]] as [$initial, $email, $role])
                                <li class="flex items-center gap-2">
                                    <span class="grid size-6 place-items-center rounded-full bg-key text-[11px] font-semibold text-accent-contrast">{{ $initial }}</span>
                                    <span class="truncate">{{ $email }}</span>
                                    @if ($role)<span class="text-[11px] text-zinc-500">{{ $role }}</span>@endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3.5 flex gap-1.5">
                            <span class="flex-1 rounded-lg bg-well px-2.5 py-1.5 text-[12px] text-zinc-400">name@studio.com</span>
                            <span class="rounded-full bg-zinc-900 px-3 py-1.5 text-[12px] font-medium text-zinc-50">Invite</span>
                        </div>
                    </div>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-zinc-900">Bring your team</h3>
                    <p class="mt-1.5 text-[15px] leading-relaxed text-zinc-600">
                        Log in with your email and invite people. Everyone sees the same reviews and decisions and spends the same credits.
                        @if ($pricingEnabled)
                            Teams come with Plus, with no price per person.
                        @else
                            There’s no price per person.
                        @endif
                    </p>
                </div>
                <ul class="flex flex-wrap gap-1.5 text-[13px] text-zinc-700">
                    @foreach (['Email login', 'Invites', 'Shared credits', 'No per-seat price'] as $tag)
                        <li class="rounded-full px-2.5 py-1 ring-1 ring-border">{{ $tag }}</li>
                    @endforeach
                </ul>
                <a href="/teams" class="link text-[15px] font-medium">Invite your team →</a>
            </div>
        </div>
    </section>

    {{-- Connect: the one list of ways to connect (shared with /connect and /connectors). --}}
    <section id="setup" class="scroll-mt-16" aria-labelledby="rm-setup" data-rm-end-cta>
        <h2 id="rm-setup" class="px-[var(--rm-pad)] pb-4 pt-16 {{ $heading }}">
            Connect in one paste.<br><span class="text-zinc-400">No account, no token to copy.</span>
        </h2>
        <p class="max-w-2xl px-[var(--rm-pad)] text-[15px] leading-relaxed text-pretty text-zinc-600">
            Pick the one you use. Most connect by pasting one address and clicking Connect.
        </p>
        <div class="px-[var(--rm-pad)] pb-16 pt-8">
            <livewire:connect-hub />
        </div>
    </section>

    {{-- Pricing --}}
    <section
        id="pricing"
        class="scroll-mt-16 border-t border-border"
        aria-labelledby="rm-pricing"
        x-data
        x-intersect.once.threshold.25="window.fathom && fathom.trackEvent('Pricing viewed')"
    >
        <h2 id="rm-pricing" class="px-[var(--rm-pad)] pb-4 pt-16 {{ $heading }}">
            @if ($pricingEnabled)
                Try it free.<br><span class="text-zinc-400">Keep it with Plus.</span>
            @else
                Free for now.<br><span class="text-zinc-400">No account to start.</span>
            @endif
        </h2>
        <p class="max-w-2xl px-[var(--rm-pad)] pb-8 text-[15px] leading-relaxed text-pretty text-zinc-600">
            @if ($pricingEnabled)
                No account to start. Same capture quality on every plan. When you like it, your agent opens checkout with
                <code class="font-mono text-[13px] text-zinc-900">create_checkout</code> without leaving the chat.
            @else
                {{ $freeCredits }} credits a month at full capture quality. Paid plans are paused while we work out pricing.
            @endif
        </p>

        <div @class(['grid gap-px border-y border-border bg-border', 'md:grid-cols-3' => $pricingEnabled && $pack, 'md:grid-cols-2' => $pricingEnabled && ! $pack])>
            <article class="flex flex-col bg-background px-[var(--rm-pad)] pb-9 pt-8">
                <p class="text-sm font-medium text-zinc-900">Try</p>
                <p class="mt-2 text-4xl font-semibold tracking-tight text-zinc-900">$0</p>
                <p class="mt-3 text-[15px] leading-relaxed text-pretty text-zinc-600">
                    @if ($freeRenews)
                        {{ $freeCredits }} credits each month, no rollover.
                    @else
                        {{ $freeCredits }} credits once, no monthly refill.
                    @endif
                    Reviews stick around {{ $freeRetention }}&nbsp;days.
                </p>
                <div class="mt-auto flex flex-wrap items-center gap-3 pt-6">
                    <a href="{{ route('reviews.new') }}" class="btn-lit inline-flex h-9 items-center rounded-full px-4 text-sm font-medium">Start a review</a>
                    <flux:modal.trigger name="credit-cost-breakdown">
                        <flux:button variant="ghost" size="sm" class="btn-quiet !rounded-full" onclick="if(window.fathom)fathom.trackEvent('Pricing credit costs')">
                            Credit costs
                        </flux:button>
                    </flux:modal.trigger>
                </div>
            </article>

            @if ($pricingEnabled)
                <article class="flex flex-col bg-raised px-[var(--rm-pad)] pb-9 pt-8 shadow-[inset_0_3px_0_var(--color-key)]">
                    <p class="text-sm font-medium text-zinc-900">Plus</p>
                    <p class="mt-2 text-4xl font-semibold tracking-tight text-zinc-900">${{ $plusPrice }}<span class="text-lg font-medium text-zinc-500">/mo</span></p>
                    <p class="mt-3 text-[15px] leading-relaxed text-pretty text-zinc-600">
                        {{ $plusCredits }} credits each month, shared by your team. Invite people at no extra cost. Reviews stick around {{ $plusRetention }}&nbsp;days. Cancel any time through your agent.
                    </p>
                    <div class="mt-auto pt-6">
                        <flux:button variant="ghost" size="sm" href="#setup" class="btn-quiet !rounded-full" onclick="if(window.fathom)fathom.trackEvent('Pricing plus cta')">
                            Upgrade through your agent
                        </flux:button>
                    </div>
                </article>

                @if ($pack)
                    <article class="flex flex-col bg-background px-[var(--rm-pad)] pb-9 pt-8">
                        <p class="text-sm font-medium text-zinc-900">Credit pack</p>
                        <p class="mt-2 text-4xl font-semibold tracking-tight text-zinc-900">${{ (int) $pack['price_usd'] }}<span class="text-lg font-medium text-zinc-500"> once</span></p>
                        <p class="mt-3 text-[15px] leading-relaxed text-pretty text-zinc-600">
                            {{ (int) $pack['credits'] }} extra credits that never expire. Works on Try or Plus, spent after your monthly credits.
                        </p>
                        <p class="mt-auto pt-6 text-[13px] leading-relaxed text-zinc-500">
                            Ask your agent for <code class="font-mono text-[12px] text-zinc-900">create_checkout</code> with a credit pack.
                        </p>
                    </article>
                @endif
            @endif
        </div>

        <flux:modal name="credit-cost-breakdown" class="max-w-md">
            <div class="space-y-1">
                <flux:heading size="lg">Credit costs</flux:heading>
                <flux:text class="text-[14px] !text-zinc-500">
                    @if ($pricingEnabled)
                        Try vs Plus. Burn is the same; only the pack size differs.
                    @else
                        Burn table for the free monthly pack.
                    @endif
                </flux:text>
            </div>
            <div class="mt-5">
                <x-billing.credit-costs :compare="$pricingEnabled" />
                <p class="mt-4 text-[14px] leading-relaxed text-zinc-500">
                    @if ($pricingEnabled)
                        Monthly credits reset each period (no rollover). Credit packs never expire and are spent last.
                    @else
                        Credits reset monthly (no rollover).
                    @endif
                </p>
            </div>
        </flux:modal>
    </section>

    {{-- Questions: one row each. Everything longer lives in the docs. --}}
    <section id="faq" class="scroll-mt-16" aria-labelledby="rm-faq">
        <div class="flex flex-wrap items-end justify-between gap-4 px-[var(--rm-pad)] pb-8 pt-16">
            <h2 id="rm-faq" class="{{ $heading }}">Questions</h2>
            <a href="/docs" class="link text-[15px] font-medium">Read the docs →</a>
        </div>
        <div class="border-t border-border">
            @foreach (\App\Support\HomeFaq::all() as [$question, $answer])
                <details class="group border-b border-border px-[var(--rm-pad)]">
                    <summary class="flex cursor-pointer list-none items-start justify-between gap-4 py-4 text-[15px] font-medium text-zinc-900 [&::-webkit-details-marker]:hidden">
                        <span>{{ $question }}</span>
                        <flux:icon.chevron-down variant="micro" class="mt-1 size-4 shrink-0 text-zinc-400 transition group-open:rotate-180" />
                    </summary>
                    <p class="max-w-2xl pb-5 text-[15px] leading-relaxed text-zinc-600">{!! $answer !!}</p>
                </details>
            @endforeach
        </div>
    </section>

    {{-- Closing: open source, with the repo marked up like a review, then the maker. --}}
    <section id="open-source" class="scroll-mt-16 px-[var(--rm-pad)] py-16" aria-labelledby="rm-open-source">
        @php
            $stars = \App\Support\GitHubStars::count();
        @endphp
        <h2 id="rm-open-source" class="{{ $heading }}">Built in the open.<br><span class="text-zinc-400">Run your own copy.</span></h2>
        <p class="mt-4 max-w-xl text-[15px] leading-relaxed text-zinc-600">
            Agents are getting fast at shipping what we see. ReviseMy keeps a person’s eye in that loop: your marks decide what ships. It’s open source so anyone can read how it works, run their own, and make it better.
        </p>

        <div class="rm-grid mt-6 flex flex-col items-start gap-5 rounded-2xl bg-card px-6 py-10 sm:flex-row sm:items-center sm:gap-6 sm:px-10 sm:py-12">
            {{-- The button, outlined as a mark: the M1 badge sits on the frame's corner. --}}
            <div class="relative shrink-0 border border-dashed border-key p-2">
                <span class="absolute -left-px -top-4 flex h-4 items-center bg-key px-1 text-[9px] font-semibold text-accent-contrast" aria-hidden="true">M1</span>
                <a
                    href="https://github.com/heyderekj/revisemy"
                    target="_blank"
                    rel="noreferrer"
                    onclick="if(window.fathom)fathom.trackEvent('GitHub star')"
                    class="group inline-flex h-9 items-stretch overflow-hidden rounded-full bg-zinc-900 text-sm font-medium text-white shadow-xs transition-colors hover:bg-zinc-800 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200"
                >
                    <span class="inline-flex items-center gap-2 pl-3.5 pr-3">
                        <svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.013 8.013 0 0016 8c0-4.42-3.58-8-8-8z"/></svg>
                        Star on GitHub
                    </span>
                    @if ($stars !== null)
                        <span class="inline-flex items-center gap-1 border-l border-white/20 pl-3 pr-3.5 tabular-nums dark:border-zinc-900/15">
                            <flux:icon.star variant="micro" class="size-3.5 text-key" />
                            {{ number_format($stars) }}
                            <span class="sr-only">{{ $stars === 1 ? 'star' : 'stars' }} so far</span>
                        </span>
                    @endif
                </a>
            </div>

            {{-- The note on the mark. --}}
            <p class="flex items-center gap-3 font-mono text-xs leading-relaxed text-muted-foreground">
                <span class="hidden h-px w-10 shrink-0 border-t border-dashed border-border-strong sm:block" aria-hidden="true"></span>
                <span>
                    <a href="https://osaasy.dev/" target="_blank" rel="noreferrer" class="text-zinc-700 underline decoration-border-strong underline-offset-2 transition-colors hover:text-zinc-900">O’Saasy License</a>.
                    Use it, fork it, run your own copy. Issues and PRs welcome.
                    Building on it? Read the <a href="/docs/developers" class="text-zinc-700 underline decoration-border-strong underline-offset-2 transition-colors hover:text-zinc-900">developer docs</a>.
                </span>
            </p>
        </div>

        <p class="mt-6 max-w-sm text-[15px] leading-relaxed text-pretty text-zinc-600">
            Made by <a href="https://heyderekj.com" target="_blank" rel="noreferrer" class="link">Derek</a>, who loves giving design feedback.
            Say hi at <a href="mailto:derekj@hey.com" class="link">derekj@hey.com</a>
            or <a href="https://x.com/heyderekj" target="_blank" rel="noreferrer" class="link">@heyderekj</a>.
        </p>
    </section>
</x-site-shell>
