<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Two generations of assistant call the same address. Ones that `initialize`
 * first keep the answers they always had. Ones on MCP 2026-07-28, which carry
 * the version in every call, get that version's answers.
 */
class McpHandshakeTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/mcp/revisemy';

    private const GROK = '/mcp/revisemy-grok';

    private ?string $token = null;

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     */
    private function rpc(string $method, array $params = [], array $headers = [], string $path = self::PATH): TestResponse
    {
        $this->token ??= $this->postJson('/api/try-token')->json('token');

        return $this->withToken($this->token)->postJson($path, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
        ], ['Accept' => 'application/json, text/event-stream', ...$headers]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     */
    private function newRpc(string $method, array $params = [], array $headers = []): TestResponse
    {
        return $this->rpc($method, [...$params, '_meta' => [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => ['roots' => ['listChanged' => false]],
        ]], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method, ...$headers]);
    }

    public function test_any_origin_may_call_because_only_the_token_is_trusted(): void
    {
        foreach (['https://claude.ai', 'https://chatgpt.com', 'http://localhost:6274', 'vscode-file://vscode-app', 'null'] as $origin) {
            $this->rpc('tools/list', headers: ['Origin' => $origin])->assertOk()
                ->assertJsonPath('result.tools.0.name', 'create_review');
        }
    }

    public function test_a_foreign_origin_with_no_token_is_still_told_where_to_sign_in(): void
    {
        $response = $this->postJson(self::PATH, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'], ['Origin' => 'https://claude.ai'])
            ->assertUnauthorized();

        $this->assertStringContainsString('resource_metadata=', (string) $response->headers->get('WWW-Authenticate'));
    }

    public function test_an_older_host_reads_its_errors_in_a_200(): void
    {
        $this->rpc('logging/setLevel', ['level' => 'info'])->assertOk()->assertJsonPath('error.code', -32601);
        $this->rpc('tools/call', ['name' => 'no_such_tool'])->assertOk()->assertJsonPath('error.code', -32602);
        $this->rpc('resources/read', ['uri' => 'ui://nope'])->assertOk()->assertJsonPath('error.code', -32602);
    }

    public function test_grok_still_gets_an_error_as_an_event(): void
    {
        $response = $this->rpc('nope', path: self::GROK)->assertOk();

        $this->assertStringStartsWith('text/event-stream', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('"code":-32601', $response->getContent());
    }

    public function test_an_older_host_is_never_refused_over_its_version(): void
    {
        foreach (['2025-11-25', '2025-06-18', '2024-11-05', '2026-07-28'] as $version) {
            $this->rpc('tools/list', headers: ['MCP-Protocol-Version' => $version])->assertOk()
                ->assertJsonPath('result.tools.0.name', 'create_review');
        }

        // Asking for a version we can't initialize gets the newest one we can.
        $this->rpc('initialize', ['protocolVersion' => '2030-01-01'])->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-11-25');
    }

    public function test_the_newest_version_works_without_initialize(): void
    {
        $this->newRpc('server/discover')->assertOk()
            ->assertJsonPath('result.supportedVersions', ['2026-07-28'])
            ->assertJsonStructure(['result' => ['instructions', 'capabilities' => ['extensions' => ['io.modelcontextprotocol/ui']]]]);

        // The tool list depends on who is asking, so nobody may share a cached copy.
        $this->newRpc('tools/list')->assertOk()
            ->assertJsonPath('result.tools.0.name', 'create_review')
            ->assertJsonPath('result.cacheScope', 'private');

        $this->newRpc('tools/call', ['name' => 'list_reviews', 'arguments' => ['status' => 'pending']], ['Mcp-Name' => 'list_reviews'])
            ->assertOk()
            ->assertJsonPath('result.isError', false);
    }

    public function test_the_newest_version_keeps_its_own_error_statuses(): void
    {
        $this->newRpc('nope')->assertNotFound()->assertJsonPath('error.code', -32601);
        $this->newRpc('tools/list', headers: ['Mcp-Method' => 'prompts/list'])->assertBadRequest()->assertJsonPath('error.code', -32020);
    }
}
