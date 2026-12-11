@php
    $productShots = $page['product_shots'] ?? null;
    $hasProductShotUi = is_array($productShots)
        && (($productShots['stylized'] ?? null) === 'board' || ! empty($productShots['dir']));
    $isChangelog = ! empty($page['changelog']);
@endphp

<x-layouts.marketing :title="$page['title']" :description="$page['description']" :keywords="$page['keywords']" fathom="Connect guide" :end-cta="empty($page['hide_end_cta'])">
    <x-marketing-hero :eyebrow="$page['label']" :icon="$page['icon'] ?? null" :mark-icon="$page['mark_icon'] ?? null" :headline="$page['headline']" :subheadline="$page['subheadline']">
        @if ($hasProductShotUi)
            @include('guides.partials.product-shots')
        @endif
        @if (! empty($page['hero_partial']))
            @include($page['hero_partial'])
        @endif
    </x-marketing-hero>

    {{-- hosts_first: the connect hub is the page's job, so it comes straight after the hero. --}}
    @if (! empty($page['hosts']) && ! empty($page['hosts_first']))
        @include('guides.partials.hosts')
    @endif

    @if (($page['steps_style'] ?? null) === 'cards')
        @include('guides.partials.steps')
    @elseif (! $isChangelog)
        @include('guides.partials.problem-loop')
    @endif

    @if (! empty($page['hosts']) && empty($page['hosts_first']))
        @include('guides.partials.hosts')
    @endif

    @if (($page['sections_style'] ?? null) === 'cards' && ! empty($page['sections']))
        @include('guides.partials.section-cards')
    @else
        @foreach ($page['sections'] ?? [] as $section)
            <x-list-section :id="$section['id']" :heading="$section['heading']" :intro="$section['body']" :items="$section['items']" class="scroll-mt-8" />
        @endforeach
    @endif

    @if (! empty($page['features']))
        @include('use-cases.partials.features')
    @endif

    @if (! empty($page['koati_callout']))
        @include('guides.partials.koati-callout')
    @endif

    @if (! empty($page['checklist']))
        <x-list-section :heading="$page['checklist_heading'] ?? 'How it stays straight'" :intro="$page['checklist_intro'] ?? null" :items="$page['checklist']" />
    @endif

    @if (! empty($page['sources']))
        @include('guides.partials.sources', [
            'sources' => \App\Support\TasteLenses::allTypes(),
            'disclaimer' => \App\Support\TasteLenses::disclaimer(),
        ])
    @endif

    @if ($isChangelog)
        @include('guides.partials.changelog-entries')
    @endif

    @if (! empty($page['faq']))
        @include('use-cases.partials.faq')
    @endif

    <x-link-list data-no-toc heading="Keep going" :links="\App\Support\MarketingPages::more($page['path'])" />
</x-layouts.marketing>
