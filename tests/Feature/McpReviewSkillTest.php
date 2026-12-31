<?php

namespace Tests\Feature;

use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class McpReviewSkillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->withToken(app(TryTokenService::class)->create()['token']);
    }

    public function test_connected_agents_can_discover_the_tool_and_list_the_supported_skills(): void
    {
        $this->postJson('/mcp/revisemy', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()
            ->assertJsonFragment(['name' => 'get_review_skill']);

        $this->getSkill()
            ->assertJsonPath('result.structuredContent.skills.0.id', 'prototype')
            ->assertJsonPath('result.structuredContent.skills.0.author', 'Emil Kowalski')
            ->assertJsonPath('result.structuredContent.skills.0.review_focus', 'variants')
            ->assertJsonCount(4, 'result.structuredContent.skills');

        $this->getSkill(['skill' => 'https://example.com/skill'])->assertJsonPath('result.isError', true);
        $this->getSkill(['skill' => 'better-writing', 'focus' => 'motion'])->assertJsonPath('result.isError', true);
    }

    public function test_it_returns_revisemy_guidance_and_names_the_community_skill_without_loading_it(): void
    {
        foreach ([['focus' => 'copy'], ['skill' => 'Better Writing']] as $arguments) {
            $this->getSkill($arguments)
                ->assertJsonPath('result.structuredContent.id', 'better-writing')
                ->assertJsonPath('result.structuredContent.review_workflow', fn ($workflow) => is_string($workflow) && $workflow !== '')
                ->assertJsonPath('result.structuredContent.community_skill.author', 'Jakub Krehel')
                ->assertJsonPath('result.structuredContent.community_skill.install', 'npx skills add jakubkrehel/skills --skill better-writing')
                ->assertJsonMissingPath('result.structuredContent.upstream_instructions')
                ->assertJsonPath('result.structuredContent.next_steps.0.tool', 'get_review')
                ->assertJsonPath('result.structuredContent.next_steps.1.tool', 'create_review')
                ->assertJsonPath('result.structuredContent.next_steps.2.tool', 'add_findings');
        }

        foreach (['motion' => 'review-animations', 'variants' => 'prototype', 'typography' => 'better-typography'] as $focus => $skill) {
            $this->getSkill(['focus' => $focus])->assertJsonPath('result.structuredContent.id', $skill);
        }

        Http::assertNothingSent();
    }

    private function getSkill(array $arguments = []): TestResponse
    {
        return $this->postJson('/mcp/revisemy', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_review_skill', 'arguments' => $arguments],
        ])->assertOk();
    }
}
