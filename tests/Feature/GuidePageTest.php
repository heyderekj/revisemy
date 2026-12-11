<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuidePageTest extends TestCase
{
    public function test_connectors_page_returns_success(): void
    {
        $page = config('guides.pages.connectors');

        $this->get('/connectors')
            ->assertOk()
            ->assertSee($page['headline'], false)
            ->assertSee($page['title'], false)
            ->assertSee('What happens next', false)
            ->assertDontSee('The problem', false)
            ->assertSee('Connect ChatGPT', false)
            ->assertSee('Connect Muse', false)
            ->assertSee('Add to Cursor', false)
            ->assertDontSee('Developer → Edit Config', false);
    }

    public function test_second_opinion_page_returns_success(): void
    {
        $page = config('guides.pages.second-opinion');

        $this->get('/second-opinion')
            ->assertOk()
            ->assertSee($page['headline'], false)
            ->assertSee($page['title'], false)
            ->assertSee('The problem', false)
            ->assertSee('How ReviseMy fits', false)
            ->assertSee('create_review', false)
            ->assertSee('How it stays straight', false)
            ->assertSee('Where the craft lenses come from', false)
            ->assertSee('IIDS', false)
            ->assertSee('Laws of UX', false)
            ->assertSee('lawsofux.com', false)
            ->assertSee('A List Apart', false)
            ->assertSee('alistapart.com', false)
            ->assertDontSee('animations.dev', false)
            ->assertDontSee('Design engineering', false)
            ->assertDontSee('Fluid interfaces', false)
            ->assertSee('Good Email Code', false)
            ->assertSee('UI craft', false)
            ->assertSee('Are these designers reviewing my UI?', false);
    }

    public function test_board_page_returns_success(): void
    {
        $page = config('guides.pages.board');

        $this->get('/board')
            ->assertOk()
            ->assertSee($page['headline'], false)
            ->assertSee($page['title'], false)
            ->assertSee('The problem', false)
            ->assertSee('How ReviseMy fits', false)
            ->assertSee('resolve_marks', false)
            ->assertSee('How status stays honest', false)
            ->assertSee('open', false)
            ->assertSee('verified', false)
            ->assertSee($page['faq'][3]['q'], false);
    }

    public function test_guest_links_page_returns_success(): void
    {
        $page = config('guides.pages.guest-links');

        $this->get('/guest-links')
            ->assertOk()
            ->assertSee($page['headline'], false)
            ->assertSee($page['title'], false)
            ->assertSee('guest link', false)
            ->assertSee('G#', false)
            ->assertSee('share_token', false);
    }

    public function test_connectors_covers_webhooks_and_inline_review(): void
    {
        $this->get('/connectors')
            ->assertOk()
            ->assertSee('id="webhooks"', false)
            ->assertSee('review.decided', false)
            ->assertSee('X-ReviseMy-Signature', false)
            ->assertSee('id="mcp-apps"', false)
            ->assertSee('Reviews right in the chat', false)
            ->assertSee('id="decisions"', false)
            ->assertSee('get_project_context', false)
            ->assertDontSee('rm-use-case-footer-cta', false);
    }

    public function test_changelog_page_returns_success(): void
    {
        $page = config('guides.pages.changelog');
        $version = config('revisemy.version');
        $entry = config('changelog.entries.0');

        $this->get('/changelog')
            ->assertOk()
            ->assertSee($page['headline'], false)
            ->assertSee($page['title'], false)
            ->assertSee('v'.$version, false)
            ->assertSee('v'.$entry['version'], false)
            ->assertSee($entry['title'], false)
            ->assertDontSee('The problem', false)
            ->assertDontSee('How ReviseMy fits', false);
    }

    public function test_decisions_and_teams_pages_return_success(): void
    {
        foreach (['decisions', 'teams'] as $slug) {
            $page = config("guides.pages.{$slug}");

            $this->get($page['path'])
                ->assertOk()
                ->assertSee($page['headline'], false);
        }

        $this->get('/decisions')
            ->assertSee('How the record fills', false)
            ->assertSee('get_project_context', false)
            ->assertSee('images/koati-canopy.webp', false)
            ->assertSee('https://gokoati.com', false);
        $this->get('/teams')
            ->assertSee('Set up in a minute', false)
            ->assertSee('Decisions everyone works from', false)
            ->assertSee('No price per person', false);
    }

    public function test_homepage_shows_decisions(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('id="decisions"', false)
            ->assertSee('It remembers what you decided.', false)
            ->assertSee('It keeps what you decided', false)
            ->assertSee('href="/decisions"', false);
    }
}
