{{-- The docs sidebar: every group from App\Support\DocsNav, the page you're
     on marked. Drawn beside the docs on a wide screen and in the phone
     drawer. --}}
@props(['drawer' => false])

@php
    $path = trim(\Livewire\Livewire::originalPath(), '/');
@endphp

<nav {{ $attributes->class('flex flex-col gap-6 text-[14px]') }} aria-label="Docs">
    @foreach (\App\Support\DocsNav::groups() as $label => $links)
        <div>
            <p class="mb-2 text-xs font-semibold text-muted-foreground">{{ $label }}</p>
            <ul class="space-y-0.5">
                @foreach ($links as $link)
                    @php($isCurrent = \App\Support\DocsNav::isCurrent($link['href'], $path))
                    <li>
                        <a
                            href="{{ $link['href'] }}"
                            @class([
                                'block rounded-lg px-2.5 py-1.5 transition-colors',
                                'bg-key/20 font-medium text-zinc-900' => $isCurrent,
                                'text-zinc-600 hover:bg-chip hover:text-zinc-900' => ! $isCurrent,
                            ])
                            @if ($isCurrent) aria-current="page" @endif
                            @if (str_starts_with($link['href'], 'http')) target="_blank" rel="noreferrer" @endif
                            @if ($drawer) x-on:click="mobileNav = false" @endif
                        >{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
