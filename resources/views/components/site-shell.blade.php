{{-- The site around every public page: a column between two hairline rails,
     a top bar with the site links, and the footer. On a phone the links fold
     into a drawer. Sections inside draw their own rules across the rails. --}}
@props([
    /** The Start a review button in the bar. Off for pages that are already past it. */
    'cta' => true,
    'ctaHref' => null,
    'fathom' => 'Start a review',
    'stickyEvent' => null,
    'headerEvent' => null,
    'showReviewsButton' => true,
])

@php
    $ctaHref ??= route('reviews.new');
@endphp

<div
    {{ $attributes->class('relative min-h-screen') }}
    x-data="{
        mobileNav: false,
        init() {
            this.$watch('mobileNav', (open) => document.documentElement.classList.toggle('overflow-hidden', open));
            window.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.mobileNav) this.mobileNav = false;
            });
        },
    }"
>
    <div class="relative z-10 mx-auto min-h-screen max-w-[1200px] border-border sm:border-x">
        <header class="sticky top-0 z-40 flex items-center justify-between gap-4 border-b border-border bg-background/90 px-4 py-3 backdrop-blur-md sm:px-6 lg:px-10">
            <a href="/" class="inline-flex shrink-0 items-center hover:opacity-90" aria-label="ReviseMy home">
                <x-revisemy-logo variant="wordmark" size="lg" />
            </a>

            <x-home-nav class="hidden lg:flex" />

            <div class="flex shrink-0 items-center gap-2">
                @unless (auth('account')->check())
                    <a href="{{ route('account.sign-in') }}" class="hidden h-9 items-center px-2 text-sm text-zinc-600 transition-colors hover:text-zinc-900 sm:inline-flex">Log in</a>
                @endunless
                @if ($showReviewsButton)
                    <x-your-reviews-button class="max-sm:!hidden" />
                @endif
                @if ($cta)
                    <a
                        href="{{ $ctaHref }}"
                        class="btn-lit inline-flex h-9 items-center justify-center gap-1.5 rounded-full px-4 text-sm font-medium"
                        onclick="if(window.fathom)fathom.trackEvent({{ \Illuminate\Support\Js::from($headerEvent ?? $fathom.' header') }})"
                    >
                        Start a review
                    </a>
                @endif
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-md text-zinc-800 transition hover:bg-zinc-100 active:scale-[0.97] lg:hidden"
                    x-on:click="mobileNav = ! mobileNav"
                    x-bind:aria-expanded="mobileNav.toString()"
                    x-bind:aria-label="mobileNav ? 'Close menu' : 'Open menu'"
                    aria-controls="rm-mobile-nav"
                >
                    <span class="relative flex h-[14px] w-[18px] flex-col justify-between" aria-hidden="true">
                        <span class="block h-[1.5px] w-full origin-center rounded-full bg-current transition duration-200 ease-[cubic-bezier(0.32,0.72,0,1)]" x-bind:class="mobileNav && 'translate-y-[6.25px] rotate-45'"></span>
                        <span class="block h-[1.5px] w-full origin-center rounded-full bg-current transition duration-200 ease-[cubic-bezier(0.32,0.72,0,1)]" x-bind:class="mobileNav && '-translate-y-[6.25px] -rotate-45'"></span>
                    </span>
                </button>
            </div>
        </header>

        <main id="top" class="min-w-0 [--rm-pad:1rem] sm:[--rm-pad:1.5rem] lg:[--rm-pad:2.5rem]">
            {{ $slot }}
        </main>

        <x-site-footer />
    </div>

    {{-- Phone nav drawer --}}
    <div class="lg:hidden" x-cloak>
        <div
            class="fixed inset-0 z-50 bg-black/25 backdrop-blur-[2px]"
            x-show="mobileNav"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-on:click="mobileNav = false"
            aria-hidden="true"
        ></div>
        <aside
            id="rm-mobile-nav"
            class="fixed inset-y-0 right-0 z-50 flex w-[min(100%,20rem)] flex-col bg-card shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-label="Site menu"
            x-show="mobileNav"
            x-transition:enter="transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)]"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition duration-200 ease-[cubic-bezier(0.32,0.72,0,1)]"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
        >
            <div class="flex items-center justify-between gap-3 px-5 py-3">
                <a href="/" class="inline-flex items-center hover:opacity-90" aria-label="ReviseMy home" x-on:click="mobileNav = false">
                    <x-revisemy-logo variant="wordmark" size="lg" />
                </a>
                <button
                    type="button"
                    class="inline-flex size-9 items-center justify-center rounded-md text-zinc-800 transition hover:bg-zinc-100 active:scale-[0.97]"
                    x-on:click="mobileNav = false"
                    aria-label="Close menu"
                >
                    <span class="relative flex h-[14px] w-[18px]" aria-hidden="true">
                        <span class="absolute left-0 top-[6.25px] block h-[1.5px] w-full rotate-45 rounded-full bg-current"></span>
                        <span class="absolute left-0 top-[6.25px] block h-[1.5px] w-full -rotate-45 rounded-full bg-current"></span>
                    </span>
                </button>
            </div>

            <x-home-nav drawer class="flex-1 overflow-y-auto px-5 py-6" />

            <p class="px-5 py-5 font-mono text-[11px] text-zinc-400">v{{ config('revisemy.version') }}</p>
        </aside>
    </div>
</div>
