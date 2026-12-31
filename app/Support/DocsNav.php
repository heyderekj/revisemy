<?php

namespace App\Support;

/**
 * The docs sidebar, once: every page someone might look for, grouped by what
 * they came to do rather than by where the page lives. The developer docs
 * (docs/developers/*.md) and the guides (config/guides.php) sit side by side,
 * so a reviewer, an agency and a developer all start from the same list.
 */
final class DocsNav
{
    /**
     * @return array<string, list<array{href: string, label: string}>>
     */
    public static function groups(): array
    {
        $docs = collect(DeveloperDocs::pages())->keyBy('slug');
        $guide = fn (string $slug, ?string $label = null) => [
            'href' => config("guides.pages.{$slug}.path", '/'.$slug),
            'label' => $label ?? config("guides.pages.{$slug}.label", $slug),
        ];
        $doc = fn (string $slug) => ['href' => $docs[$slug]['path'], 'label' => $docs[$slug]['nav']];

        return [
            'Get started' => [
                $doc('index'),
                ['href' => '/new', 'label' => 'Start a review, no agent'],
                ['href' => '/connectors', 'label' => 'Connect your agent'],
            ],
            'Giving feedback' => [
                $guide('precise-marks', 'Marks'),
                $guide('board', 'Passes and the board'),
                $guide('decisions'),
                $guide('second-opinion'),
                $guide('live-page-review'),
                $guide('pdf-markup', 'PDFs'),
                ['href' => '/widget', 'label' => 'Feedback on your site'],
            ],
            'For agencies' => [
                $guide('teams', 'Invite your team'),
                $guide('guest-links', 'Share with a client'),
                ['href' => '/for', 'label' => 'Use cases'],
                ['href' => '/skills', 'label' => 'Skills'],
            ],
            'Agents and developers' => collect(DeveloperDocs::pages())
                ->reject(fn (array $page) => $page['slug'] === 'index')
                ->map(fn (array $page) => ['href' => $page['path'], 'label' => $page['nav']])
                ->values()
                ->all(),
            'Help' => [
                ['href' => '/#pricing', 'label' => config('billing.pricing_enabled') ? 'Pricing and credits' : 'Credits'],
                ['href' => '/changelog', 'label' => 'Changelog'],
                ['href' => '/privacy', 'label' => 'Privacy'],
                ['href' => '/terms', 'label' => 'Terms'],
                ['href' => 'https://github.com/heyderekj/revisemy/issues', 'label' => 'Get support ↗'],
            ],
        ];
    }

    /**
     * Whether a link is the page at this path.
     */
    public static function isCurrent(string $href, string $path): bool
    {
        return str_starts_with($href, '/') && ! str_contains($href, '#')
            && trim($href, '/') === trim($path, '/');
    }
}
