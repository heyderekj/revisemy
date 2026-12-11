{{-- Every secondary marketing page (guides, /for, alternatives): the site
     shell around the page, ending with a call to connect. --}}
@props([
    'title',
    'description',
    'keywords' => [],
    'fathom' => 'Connect',
    // Off on pages whose whole job is connecting.
    'endCta' => true,
])

<x-layouts.app :title="$title" :description="$description" :keywords="$keywords" schema="page">
    <x-site-shell :fathom="$fathom">
        {{ $slot }}
        @if ($endCta)
            @include('use-cases.partials.cta')
        @endif
    </x-site-shell>
</x-layouts.app>
