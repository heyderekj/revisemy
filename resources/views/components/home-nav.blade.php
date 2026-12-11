{{-- The site links, once: a row in the top bar on a wide screen, and in the
     phone drawer a list followed by the docs. In the drawer a tap also closes
     it. --}}
@props(['drawer' => false])

@php
    // The page's own path, also during a Livewire update on it (e.g. /reviews).
    $path = trim(\Livewire\Livewire::originalPath(), '/');

    $links = [
        ['/docs', 'Docs'],
        ['/connectors', 'Connect'],
        ['/#pricing', config('billing.pricing_enabled') ? 'Pricing' : 'Credits'],
        ['/changelog', 'Changelog'],
        ['https://github.com/heyderekj/revisemy', 'GitHub ↗'],
    ];

    // The page you're on, or the section it belongs to (/docs/mcp → Docs).
    $current = fn (string $href) => str_starts_with($href, '/') && ! str_contains($href, '#')
        && ($path === ltrim($href, '/') || str_starts_with($path, ltrim($href, '/').'/'));
@endphp

<nav {{ $attributes->class($drawer ? 'flex flex-col gap-8 text-[15px]' : 'items-center gap-6 text-[14px]') }} aria-label="Site">
    @if ($drawer)
        <ul class="space-y-3 text-zinc-700">
            <li><a href="/reviews" class="block py-0.5 font-medium text-zinc-900" x-on:click="mobileNav = false">Your reviews</a></li>
            @unless (auth('account')->check())
                <li><a href="{{ route('account.sign-in') }}" class="block py-0.5 transition-colors hover:text-zinc-900" x-on:click="mobileNav = false">Log in</a></li>
            @endunless
            @foreach ($links as [$href, $text])
                <li>
                    <a
                        href="{{ $href }}"
                        @class(['block py-0.5 transition-colors hover:text-zinc-900', 'font-medium text-zinc-900' => $current($href)])
                        @if ($current($href)) aria-current="page" @endif
                        @if (str_starts_with($href, 'http')) target="_blank" rel="noreferrer" @endif
                        x-on:click="mobileNav = false"
                    >{{ $text }}</a>
                </li>
            @endforeach
        </ul>

        <x-docs-nav drawer />
    @else
        @foreach ($links as [$href, $text])
            <a
                href="{{ $href }}"
                @class(['text-zinc-600 transition-colors hover:text-zinc-900', '!text-zinc-900 font-medium' => $current($href)])
                @if ($current($href)) aria-current="page" @endif
                @if (str_starts_with($href, 'http')) target="_blank" rel="noreferrer" @endif
            >{{ $text }}</a>
        @endforeach
    @endif
</nav>
