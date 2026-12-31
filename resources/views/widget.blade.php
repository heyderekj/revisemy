@php
    $field = 'w-full rounded-xl bg-well px-3 py-2.5 text-sm text-foreground outline-none ring-1 ring-transparent placeholder:text-zinc-400 focus:ring-zinc-400';
    $heading = 'text-xl font-semibold tracking-tight text-zinc-900 sm:text-2xl';
    $squiggle = 'M5 20C14 10 23 4 29 6c8 3-4 15 4 17 10 3 19-17 29-15 8 2-2 13 6 15 9 2 18-6 27-12';
    $shots = \App\Services\WidgetInbox::MAX_SHOTS;
    $cost = config('billing.costs.images').' '.\Illuminate\Support\Str::plural('credit', config('billing.costs.images'));
    $page = [
        'features_heading' => 'Made for real sites',
        'features' => [
            ['icon' => 'users', 'title' => 'Nothing for them to set up', 'body' => 'No sign-in and no extension. They open the button, draw and send. A name is optional.'],
            ['icon' => 'link', 'title' => 'Show it to a few people', 'body' => "Keep the button hidden and share your page with ?\u{2060}feedback at the end of its address. Only people with that link see it."],
            ['icon' => 'computer-desktop', 'title' => 'Previews and localhost too', 'body' => 'One widget covers your site, everything under it, your own machine and preview addresses that change.'],
            ['icon' => 'bookmark', 'title' => 'Likes count as much as fixes', 'body' => 'Accept a Like and it joins your decisions, so your agent knows what to leave alone.'],
        ],
        'faq' => [
            ['q' => 'Where can I add it?', 'a' => 'Any website where you can add a script tag, such as Webflow, WordPress, Astro or Laravel. It isn’t for native phone apps. A site with strict security rules may need to allow revisemy.com first.'],
            ['q' => 'Will it slow my site down?', 'a' => 'The button is one small script that loads after your page does. The part that takes the picture only loads when someone opens it.'],
            ['q' => 'What gets sent?', 'a' => 'A picture of the part of the page they could see, the text and layout of what’s in it, what they drew and wrote, their name if they gave one, and the page’s address. Nothing is sent until they press Send.'],
            ['q' => 'What does it cost?', 'a' => "Up to {$shots} notes share a review, and each review costs {$cost}. The widget itself is on every plan."],
            ['q' => 'Can anyone fill my reviews with junk?', 'a' => 'A widget only takes notes from the addresses you gave it, with a limit for each person and each day. Every note waits as a suggestion until you accept it.'],
        ],
    ];
@endphp

<x-layouts.app
    title="Feedback widget — ReviseMy"
    description="Put a feedback button on your site. People draw on the page to show what they like and what they don’t."
>
    <x-site-shell :cta="false">
        <x-home-section first>
            <div class="rm-fade-up grid items-center gap-x-12 gap-y-10 lg:mt-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
                <div class="min-w-0">
                    <div class="flex items-center gap-3">
                        <x-use-case-icon name="chat-bubble-left-ellipsis" size="lg" />
                        <p class="text-sm font-medium text-muted-foreground">Feedback widget</p>
                    </div>
                    <h1 class="mt-5 text-[clamp(2rem,5vw,2.75rem)] font-semibold leading-[1.08] tracking-tight text-zinc-900">Feedback on your own site</h1>
                    <p class="mt-5 text-[15px] leading-relaxed text-pretty text-zinc-600 sm:text-base">
                        One line of code adds a Feedback button. People draw on the page, green for what they like and red for what they don’t, and it lands in your reviews.
                    </p>

                    <form method="POST" action="{{ route('widget.store') }}" class="mt-8">
                        @csrf
                        <label for="hosts" class="text-sm font-medium text-zinc-700">Your site’s address</label>
                        <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                            <input id="hosts" name="hosts" type="text" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false" required maxlength="1000" value="{{ old('hosts') }}" placeholder="example.com, my-site-*.vercel.app" class="min-w-0 flex-1 {{ $field }}">
                            <button type="submit" class="btn-lit inline-flex h-11 shrink-0 items-center justify-center rounded-full px-6 text-sm font-medium">Get the code</button>
                        </div>
                        @error('hosts')
                            <p class="mt-2 text-sm text-problem-ink" role="alert">{{ $message }}</p>
                        @enderror
                        <p class="mt-2 text-xs text-muted-foreground">Anything under it works too, and so does localhost. Use a * for preview addresses that change.</p>
                        @if (! $hasWorkspace && app(\App\Services\Turnstile::class)->enabled())
                            <div class="cf-turnstile mt-3" data-sitekey="{{ app(\App\Services\Turnstile::class)->siteKey() }}" data-appearance="interaction-only" data-size="flexible"></div>
                            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                        @endif
                    </form>
                </div>

                <div class="rm-dot-grid rounded-3xl bg-well p-4 ring-1 ring-border sm:p-6">
                    <x-widget-preview class="h-[26rem]" />
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 sm:mt-5">
                        <p class="text-sm text-zinc-600">It’s on this page too, in the corner.</p>
                        <button type="button" class="btn-quiet inline-flex h-9 items-center rounded-full px-4 text-sm font-medium"
                            x-data x-on:click.stop="document.querySelector('[data-rm-capture=widget]')?.shadowRoot.querySelector('.pill[aria-expanded=false]')?.click()">Try it here</button>
                    </div>
                </div>
            </div>
        </x-home-section>

        @if ($widgets->isNotEmpty())
            <x-home-section joined id="yours" class="!scroll-mt-16">
                <h2 class="{{ $heading }}">Your widgets</h2>
                <ul class="mt-6 grid items-start gap-3 lg:grid-cols-2">
                    @foreach ($widgets as $widget)
                        <li class="min-w-0 rounded-2xl bg-surface p-4 ring-1 ring-border sm:p-5" x-data="{ show: 'everyone' }">
                            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                <div class="min-w-0">
                                    <h3 class="text-base font-semibold text-zinc-900 [overflow-wrap:anywhere]">{{ implode(', ', $widget->hosts) }}</h3>
                                    <p class="mt-0.5 text-sm text-muted-foreground">
                                        @if ($widget->last_used_at)
                                            Last feedback {{ $widget->last_used_at->diffForHumans() }}
                                            @if ($widget->review)
                                                · <a href="{{ $widget->review->reviewUrl() }}" class="link">Open the review</a>
                                            @endif
                                        @else
                                            Nothing sent yet
                                        @endif
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('widget.destroy', $widget) }}" x-on:submit="if (! confirm('Remove this widget? Its button stops sending. The reviews stay.')) $event.preventDefault()">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link text-sm">Remove</button>
                                </form>
                            </div>

                            <div class="mt-4 inline-flex rounded-lg bg-chip p-0.5 text-sm" role="group" aria-label="Who sees the button">
                                @foreach (['everyone' => 'Everyone sees it', 'link' => 'Only with a link'] as $value => $label)
                                    <button
                                        type="button"
                                        x-on:click="show = @js($value)"
                                        x-bind:aria-pressed="(show === @js($value)).toString()"
                                        x-bind:class="show === @js($value) ? 'bg-background text-zinc-900 shadow-sm' : 'text-zinc-500 hover:text-zinc-900'"
                                        class="rounded-md px-3 py-1 font-medium transition-colors"
                                    >{{ $label }}</button>
                                @endforeach
                            </div>

                            <div class="mt-3">
                                <x-copy-field x-show="show === 'everyone'" :value="$widget->snippet()" :connect="false" />
                                <x-copy-field x-show="show === 'link'" x-cloak :value="$widget->snippet(linkOnly: true)" :connect="false" />
                            </div>
                            <p class="mt-2 text-xs text-muted-foreground">
                                Paste it before &lt;/body&gt;, or ask your agent to.
                                <span x-show="show === 'link'" x-cloak>Then share your page with ?feedback at the end of its address.</span>
                            </p>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 text-sm text-muted-foreground">Up to {{ $shots }} notes share a review, which costs {{ $cost }}. <a href="{{ route('reviews.index') }}" class="link">Your reviews</a></p>
            </x-home-section>
        @endif

        <x-home-section>
            <h2 class="{{ $heading }}">From their screen to your agent</h2>
            <ol class="mt-8 grid gap-3 md:grid-cols-3">
                @foreach ([
                    ['Paste one line', 'Give your site’s address, copy the line and put it before </body>. Or ask your agent to.'],
                    ['They draw and send', 'They scroll to the part they mean, pick a pen and draw. Words are welcome, not required.'],
                    ['You keep what counts', 'Each note arrives as a suggestion on a picture of their screen. Accept the ones you agree with, and your agent works from those.'],
                ] as $index => [$title, $text])
                    <li class="flex flex-col rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
                        <div class="rm-dot-grid flex h-40 flex-col justify-center rounded-2xl bg-well p-4 ring-1 ring-border" aria-hidden="true">
                            @if ($index === 0)
                                <div class="rounded-xl bg-zinc-900 p-3.5 font-mono text-[12px] leading-relaxed text-zinc-400 dark:bg-black">
                                    <p>&lt;script <span class="text-zinc-50">src=".../widget.js"</span></p>
                                    <p class="pl-4"><span class="text-zinc-50">data-key="w_…"</span> async&gt;</p>
                                    <p>&lt;/script&gt;</p>
                                </div>
                            @elseif ($index === 1)
                                <div class="grid grid-cols-2 gap-2.5 text-center text-sm font-semibold text-zinc-900">
                                    @foreach (['Like' => 'text-done', 'Don’t like' => 'text-problem'] as $pen => $colour)
                                        <span @class(['rounded-xl bg-raised py-4 ring-1 ring-border', '!bg-done-soft !ring-2 !ring-done' => $loop->first])>
                                            <svg class="mx-auto mb-2 h-4 w-14 {{ $colour }}" viewBox="0 0 100 28" fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $squiggle }}" /></svg>
                                            {{ $pen }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <div class="space-y-2 text-xs">
                                    @foreach ([['G1', 'Alex · Like', 'Love the headline.', true], ['G2', 'Alex · Don’t like', 'The button gets lost.', false]] as [$badge, $who, $note, $accepted])
                                        <div class="flex items-center gap-2.5 rounded-xl bg-raised p-2.5 ring-1 ring-border">
                                            <span class="flex size-6 shrink-0 items-center justify-center rounded-full border border-dashed border-zinc-500 text-[10px] font-semibold text-zinc-700">{{ $badge }}</span>
                                            <span class="min-w-0 flex-1 leading-snug"><span class="block truncate text-muted-foreground">{{ $who }}</span><span class="block truncate text-zinc-900">{{ $note }}</span></span>
                                            <span @class(['shrink-0 rounded-full px-2.5 py-1 font-medium', 'bg-key text-ink' => $accepted, 'bg-chip text-zinc-700' => ! $accepted])>{{ $accepted ? 'Accepted' : 'Accept' }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        <h3 class="mt-5 text-[15px] font-semibold text-zinc-900">{{ $title }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-zinc-600">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </x-home-section>

        @include('use-cases.partials.features')
        @include('use-cases.partials.faq')

        <x-link-list heading="Keep going" :links="\App\Support\MarketingPages::more('/widget')" />
    </x-site-shell>
    <script src="{{ route('widget.script') }}" data-key="{{ \App\Models\Widget::DEMO_KEY }}" async></script>
</x-layouts.app>
