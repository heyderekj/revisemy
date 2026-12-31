<?php

namespace Tests\Feature;

use App\Mcp\Servers\ReviseMyServer;
use App\Mcp\Tools\CreateReviewTool;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\AccessToken;
use Tests\TestCase;

/**
 * What the Claude and ChatGPT app directories check before they list a
 * server: every tool annotated, descriptions that say what a tool does
 * rather than telling the model how to behave, and, for ChatGPT, no plans,
 * credits or checkout anywhere in the app.
 */
class DirectoryReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function tinyPngDataUrl(): string
    {
        return 'data:image/png;base64,'.base64_encode(hex2bin(
            '89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082'
        ));
    }

    /** A try workspace's user, signed in through the OAuth app at $callback. */
    protected function connectedFrom(string $callback): User
    {
        $user = app(TryTokenService::class)->create()['user'];
        $client = OAuthClient::query()->forceCreate([
            'id' => (string) Str::uuid(), 'name' => 'Connector', 'redirect_uris' => [$callback],
            'grant_types' => ['authorization_code'], 'revoked' => false,
        ]);

        auth()->forgetGuards();
        $this->actingAs($user, 'api');
        $user->withAccessToken(new AccessToken(['oauth_client_id' => $client->id]));

        return $user;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function tools(): Collection
    {
        return collect($this->postJson('/mcp/revisemy', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list',
        ])->assertOk()->json('result.tools'));
    }

    protected function instructions(): string
    {
        return (string) $this->postJson('/mcp/revisemy', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']],
        ])->assertOk()->json('result.instructions');
    }

    public function test_every_tool_has_a_title_and_all_three_hints(): void
    {
        config(['billing.pricing_enabled' => true]);
        $this->connectedFrom('https://claude.ai/api/mcp/auth_callback');

        $tools = $this->tools();

        $this->assertNotEmpty($tools);

        foreach ($tools as $tool) {
            $this->assertNotEmpty($tool['title'] ?? null, $tool['name'].' has no title');
            $this->assertLessThanOrEqual(64, strlen($tool['name']));

            foreach (['readOnlyHint', 'destructiveHint', 'openWorldHint'] as $hint) {
                $this->assertIsBool($tool['annotations'][$hint] ?? null, $tool['name'].' leaves '.$hint.' unset');
            }

            if ($tool['annotations']['readOnlyHint']) {
                $this->assertFalse($tool['annotations']['destructiveHint'], $tool['name'].' reads but says it destroys');
            }
        }
    }

    public function test_tool_descriptions_describe_rather_than_command(): void
    {
        config(['billing.pricing_enabled' => true]);
        $this->connectedFrom('https://claude.ai/api/mcp/auth_callback');

        foreach ($this->tools() as $tool) {
            $text = json_encode([$tool['description'], $tool['inputSchema']], JSON_UNESCAPED_UNICODE);

            foreach (['HUMAN-IN-THE-LOOP', 'must never', 'never call', 'immediately paste', 'Immediately paste', 'REVISEMY_CAPTURE_DRIVER'] as $phrase) {
                $this->assertStringNotContainsString($phrase, $text, $tool['name'].' says "'.$phrase.'"');
            }
        }
    }

    public function test_chatgpt_gets_the_loop_without_billing(): void
    {
        config(['billing.pricing_enabled' => true]);
        $this->connectedFrom('https://chatgpt.com/connector_platform_oauth_redirect');

        $tools = $this->tools();
        $names = $tools->pluck('name');

        $this->assertContains('create_review', $names);
        $this->assertContains('get_review', $names);

        foreach (['get_billing', 'create_checkout', 'create_portal', 'cancel_subscription'] as $billing) {
            $this->assertNotContains($billing, $names);
        }

        $createReview = json_encode($tools->firstWhere('name', 'create_review'));
        $this->assertStringNotContainsString('credit', strtolower($createReview));

        $instructions = $this->instructions();
        $this->assertStringNotContainsString('get_billing', $instructions);
        $this->assertStringNotContainsString('create_checkout', $instructions);
        $this->assertStringNotContainsString('Plus', $instructions);
        $this->assertStringContainsString('when reviews refill', $instructions);
    }

    public function test_other_assistants_keep_billing(): void
    {
        config(['billing.pricing_enabled' => true]);
        $this->connectedFrom('https://claude.ai/api/mcp/auth_callback');

        $tools = $this->tools();

        $this->assertContains('get_billing', $tools->pluck('name'));
        $this->assertStringContainsString('Costs 5 credits.', json_encode($tools->firstWhere('name', 'create_review'), JSON_UNESCAPED_UNICODE));
        $instructions = $this->instructions();
        $this->assertStringContainsString('create_checkout', $instructions);
        $this->assertStringContainsString('only after the person asks', $instructions);
        $this->assertStringNotContainsString('offer Plus', $instructions);
        $this->assertStringNotContainsString('immediately paste', $instructions);
    }

    public function test_no_tool_relays_instructions_from_other_sources(): void
    {
        $this->connectedFrom('https://claude.ai/api/mcp/auth_callback');

        $this->assertStringNotContainsString('upstream', json_encode($this->tools()));
        $this->assertStringNotContainsString('upstream', $this->instructions());
    }

    public function test_chatgpt_hears_only_when_reviews_refill_when_out_of_credits(): void
    {
        config(['billing.pricing_enabled' => true]);
        Storage::fake('public');
        config(['filesystems.revisemy_disk' => 'public']);
        Queue::fake();

        $user = $this->connectedFrom('https://chatgpt.com/connector_platform_oauth_redirect');
        $user->workspace->forceFill(['credits_balance' => 0, 'purchased_credits' => 0])->save();

        $response = ReviseMyServer::actingAs($user)->tool(CreateReviewTool::class, [
            'title' => 'Out of credits',
            'images' => [$this->tinyPngDataUrl()],
        ]);

        $response->assertHasErrors(['They refill']);
        $response->assertDontSee('create_checkout');
        $response->assertDontSee('Plus');
    }
}
