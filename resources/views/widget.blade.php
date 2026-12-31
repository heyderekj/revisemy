@php
    $field = 'w-full rounded-xl bg-well px-3 py-2.5 text-sm text-foreground outline-none ring-1 ring-transparent placeholder:text-zinc-400 focus:ring-zinc-400';
@endphp

<x-layouts.app
    title="Feedback widget — ReviseMy"
    description="Put a feedback button on your site. People draw on the page to show what they like and what they don’t."
    robots="noindex, nofollow"
    schema="none"
>
    <x-site-shell :cta="false">
        <x-home-section first>
            <div class="rm-fade-up max-w-xl lg:mt-6">
                <h1 class="text-[clamp(2rem,5vw,2.75rem)] font-semibold leading-[1.08] tracking-tight text-zinc-900">Feedback on your own site</h1>
                <p class="mt-5 text-[15px] leading-relaxed text-pretty text-zinc-600 sm:text-base">
                    One line of code adds a Feedback button. People draw on the page, green for what they like and red for what they don’t, and it lands in your reviews with a picture of what they saw. You keep what matters, and your agent works from that.
                </p>
                <p class="mt-3 text-sm text-muted-foreground">Try it now: the button is in the corner of this page.</p>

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

                @if ($widgets->isNotEmpty())
                    <ul class="mt-8 space-y-3">
                        @foreach ($widgets as $widget)
                            <li class="rounded-2xl bg-card p-4 sm:p-5" x-data="{ show: 'everyone' }">
                                <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                    <div class="min-w-0">
                                        <h2 class="text-base font-semibold text-zinc-900 [overflow-wrap:anywhere]">{{ implode(', ', $widget->hosts) }}</h2>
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
                    <p class="mt-4 text-sm text-muted-foreground">Up to {{ \App\Services\WidgetInbox::MAX_SHOTS }} notes share a review, which costs {{ config('billing.costs.images') }} {{ \Illuminate\Support\Str::plural('credit', config('billing.costs.images')) }}. <a href="{{ route('reviews.index') }}" class="link">Your reviews</a></p>
                @endif
            </div>
        </x-home-section>
    </x-site-shell>
    <script src="{{ route('widget.script') }}" data-key="{{ \App\Models\Widget::DEMO_KEY }}" async></script>
</x-layouts.app>
