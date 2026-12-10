@props([
    'title' => null,
    'description' => null,
    'keywords' => null,
    'ogImage' => null,
    // Alt text for a page's own og image, and Slack's extra label/data rows.
    'ogImageAlt' => null,
    'labels' => [],
    'ogUrl' => null,
    'canonical' => null,
    'robots' => 'index, follow',
    'schema' => 'page',
])

@php
    use App\Support\Seo;

    $siteName = config('seo.name');
    $siteUrl = rtrim(config('app.url'), '/');
    $pageTitle = $title ?? $siteName;
    $pageDescription = $description ?? config('seo.description');
    $pageOgImage = Seo::ogImageUrl($ogImage);
    $pageOgImageAlt = $ogImage && $ogImageAlt ? $ogImageAlt : $siteName.' — '.config('seo.tagline');
    // Always the main host, so a preview or *.laravel.cloud copy never claims to be the page.
    $path = '/'.trim(request()->path(), '/');
    $pageOgUrl = $ogUrl ?? $siteUrl.($path === '/' ? '/' : $path);
    $pageCanonical = $canonical ?? $pageOgUrl;
    $keywords = implode(', ', $keywords ?? config('seo.keywords', []));
    $mcpUrl = \App\Support\McpCatalog::endpoint();
    $markdownTwin = in_array($path, \App\Support\PageMarkdown::paths(), true) ? \App\Support\PageMarkdown::url($path) : null;
    $faq = $schema === 'none' ? [] : \App\Support\PageSchema::faq($path);
    $faqNode = $faq === [] ? null : [
        '@type' => 'FAQPage',
        '@id' => $pageOgUrl.'#faq',
        'mainEntity' => array_map(fn (array $item) => [
            '@type' => 'Question',
            'name' => $item['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
        ], $faq),
    ];
    $website = [
        '@type' => 'WebSite',
        '@id' => $siteUrl.'/#website',
        'url' => $siteUrl.'/',
        'name' => $siteName,
        'description' => config('seo.description'),
        'inLanguage' => 'en-US',
        'publisher' => ['@id' => $siteUrl.'/#organization'],
    ];
    $organization = [
        '@type' => 'Organization',
        '@id' => $siteUrl.'/#organization',
        'name' => $siteName,
        'url' => $siteUrl.'/',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => \App\Support\BrandAssets::appIconUrl(),
        ],
        'sameAs' => config('seo.same_as', []),
    ];
@endphp

<title>{{ $pageTitle }}</title>
<meta name="description" content="{{ $pageDescription }}">
<meta name="keywords" content="{{ $keywords }}">
<meta name="author" content="{{ config('seo.author') }}">
<meta name="application-name" content="{{ $siteName }}">
<meta name="robots" content="{{ $robots }}">
<meta name="theme-color" content="{{ config('seo.theme_color') }}">
<meta name="color-scheme" content="light dark">
<link rel="canonical" href="{{ $pageCanonical }}">
<link rel="alternate" type="text/plain" href="{{ $siteUrl }}/llms.txt" title="LLM site index">
@if ($markdownTwin)
<link rel="alternate" type="text/markdown" href="{{ $markdownTwin }}" title="This page as markdown">
@endif

<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="en_US">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ $pageDescription }}">
<meta property="og:url" content="{{ $pageOgUrl }}">
<meta property="og:image" content="{{ $pageOgImage }}">
<meta property="og:image:alt" content="{{ $pageOgImageAlt }}">
<meta property="og:image:width" content="{{ config('seo.og_image_width', 1200) }}">
<meta property="og:image:height" content="{{ config('seo.og_image_height', 630) }}">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:site" content="{{ config('seo.twitter') }}">
<meta name="twitter:creator" content="{{ config('seo.twitter') }}">
<meta name="twitter:title" content="{{ $pageTitle }}">
<meta name="twitter:description" content="{{ $pageDescription }}">
<meta name="twitter:image" content="{{ $pageOgImage }}">
<meta name="twitter:image:alt" content="{{ $pageOgImageAlt }}">
@foreach (array_filter((array) $labels) as $label => $data)
<meta name="twitter:label{{ $loop->iteration }}" content="{{ $label }}">
<meta name="twitter:data{{ $loop->iteration }}" content="{{ $data }}">
@endforeach

<meta name="apple-mobile-web-app-title" content="{{ $siteName }}">
<meta name="mobile-web-app-capable" content="yes">

@if ($schema === 'home')
    @php
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $website,
                $organization,
                [
                    '@type' => 'SoftwareApplication',
                    '@id' => $siteUrl.'/#software',
                    'name' => $siteName,
                    'url' => $siteUrl.'/',
                    'description' => config('seo.description'),
                    'applicationCategory' => config('seo.application_category'),
                    'operatingSystem' => 'Web',
                    'image' => $pageOgImage,
                    'featureList' => [
                        ...config('seo.features', []),
                        'MCP tools: '.implode(', ', \App\Support\McpCatalog::toolNames()),
                    ],
                    'license' => 'https://osaasy.dev/',
                    'offers' => config('billing.pricing_enabled')
                        ? [
                            ['@type' => 'Offer', 'name' => 'Try', 'price' => '0', 'priceCurrency' => 'USD'],
                            [
                                '@type' => 'Offer',
                                'name' => 'Plus',
                                'price' => (string) (int) config('billing.plans.pro.price_usd', 10),
                                'priceCurrency' => 'USD',
                                'priceSpecification' => [
                                    '@type' => 'UnitPriceSpecification',
                                    'price' => (string) (int) config('billing.plans.pro.price_usd', 10),
                                    'priceCurrency' => 'USD',
                                    'billingDuration' => 'P1M',
                                ],
                                'url' => $siteUrl.'/upgrade',
                            ],
                            ...collect(config('billing.packs', []))->map(fn (array $pack) => [
                                '@type' => 'Offer',
                                'name' => $pack['name'],
                                'price' => (string) (int) $pack['price_usd'],
                                'priceCurrency' => 'USD',
                                'url' => $siteUrl.'/upgrade',
                            ])->values()->all(),
                        ]
                        : [
                            '@type' => 'Offer',
                            'price' => '0',
                            'priceCurrency' => 'USD',
                        ],
                    'author' => [
                        '@type' => 'Person',
                        'name' => config('seo.author'),
                    ],
                    'isAccessibleForFree' => true,
                    'softwareVersion' => config('revisemy.version'),
                    'downloadUrl' => config('seo.github'),
                    'installUrl' => $siteUrl.'/#setup',
                    'releaseNotes' => config('seo.github').'/releases',
                    'potentialAction' => [
                        '@type' => 'UseAction',
                        'target' => $siteUrl.'/#setup',
                        'name' => 'Get a try token and connect your agent',
                    ],
                ],
                [
                    '@type' => 'WebAPI',
                    '@id' => $siteUrl.'/#mcp',
                    'name' => $siteName.' MCP Server',
                    'description' => 'Laravel MCP endpoint for agents to create design reviews, fetch work packets, and continue human-in-the-loop checkups.',
                    'url' => $mcpUrl,
                    'documentation' => $siteUrl.'/llms-full.txt',
                    'termsOfService' => $siteUrl.'/terms',
                ],
                [
                    '@type' => 'WebPage',
                    '@id' => $pageOgUrl.'#webpage',
                    'url' => $pageOgUrl,
                    'name' => $pageTitle,
                    'description' => $pageDescription,
                    'isPartOf' => ['@id' => $siteUrl.'/#website'],
                    'about' => ['@id' => $siteUrl.'/#software'],
                    'inLanguage' => 'en-US',
                ],
                ...array_filter([$faqNode]),
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@elseif ($schema === 'page')
    @php
        $crumbs = \App\Support\PageSchema::breadcrumbs($path);
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                $website,
                $organization,
                [
                    '@type' => 'WebPage',
                    '@id' => $pageOgUrl.'#webpage',
                    'url' => $pageOgUrl,
                    'name' => $pageTitle,
                    'description' => $pageDescription,
                    'isPartOf' => ['@id' => $siteUrl.'/#website'],
                    'about' => ['@id' => $siteUrl.'/#software'],
                    'publisher' => ['@id' => $siteUrl.'/#organization'],
                    'inLanguage' => 'en-US',
                    ...($crumbs === [] ? [] : ['breadcrumb' => ['@id' => $pageOgUrl.'#breadcrumb']]),
                ],
                $crumbs === [] ? null : [
                    '@type' => 'BreadcrumbList',
                    '@id' => $pageOgUrl.'#breadcrumb',
                    'itemListElement' => array_map(fn (array $crumb, int $i) => [
                        '@type' => 'ListItem',
                        'position' => $i + 1,
                        'name' => $crumb['name'],
                        'item' => $crumb['url'],
                    ], $crumbs, array_keys($crumbs)),
                ],
                $faqNode,
            ])),
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
