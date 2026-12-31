<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPageTest extends TestCase
{
    public function test_privacy_page_covers_what_the_directories_check(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Testament Made, LLC', false)
            ->assertSee('What we keep', false)
            ->assertSee('Who else handles it', false)
            ->assertSee('Polar', false)
            ->assertSee('How long it stays', false)
            ->assertSee('Your choices', false)
            ->assertSee('We don’t read your chat history', false)
            ->assertDontSee('draft', false);
    }

    public function test_terms_page_returns_success(): void
    {
        $this->get('/terms')
            ->assertOk()
            ->assertSee('Testament Made, LLC', false)
            ->assertSee('O’Saasy License', false)
            ->assertSee('as is', false)
            ->assertDontSee('draft', false);
    }

    public function test_legal_pages_give_the_support_address_once_it_is_set(): void
    {
        $this->get('/privacy')->assertSee('github.com/heyderekj/revisemy/issues', false);

        config(['revisemy.directory.support_email' => 'help@revisemy.test']);

        $this->get('/privacy')->assertSee('mailto:help@revisemy.test', false);
        $this->get('/terms')->assertSee('mailto:help@revisemy.test', false);
    }

    public function test_the_openai_domain_challenge_serves_only_the_token(): void
    {
        $this->get('/.well-known/openai-apps-challenge')->assertNotFound();

        config(['revisemy.directory.openai_apps_challenge' => 'abc123token']);

        $response = $this->get('/.well-known/openai-apps-challenge')->assertOk();
        $this->assertSame('abc123token', $response->getContent());
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }
}
