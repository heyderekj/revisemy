<?php

namespace Tests\Feature;

use App\Mcp\Servers\ReviseMyServer;
use App\Mcp\Tools\GetProjectContextTool;
use App\Models\Annotation;
use App\Models\Decision;
use App\Models\Review;
use App\Models\User;
use App\Services\DecisionRecorder;
use App\Services\MarkLifecycleService;
use App\Services\ProjectService;
use App\Services\ReviewService;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DecisionRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_reviews_of_one_site_share_a_project_and_a_next_pass_stays_in_it(): void
    {
        [$user, $first] = $this->review(pageUrl: 'https://www.acme.com/pricing');
        [, $second] = $this->review($user, pageUrl: 'acme.com/');
        [, $other] = $this->review($user, pageUrl: 'https://globex.io/');
        $next = $this->nextPass($first, pageUrl: 'https://staging.example.net/');

        $this->assertNotNull($first->project_id);
        $this->assertSame('acme.com', $first->project->name);
        $this->assertSame($first->project_id, $second->project_id);
        $this->assertNotSame($first->project_id, $other->project_id);
        $this->assertSame($first->project_id, $next->project_id);
    }

    public function test_a_review_without_a_page_joins_the_project_named_after_its_title(): void
    {
        [$user, $first] = $this->review(title: 'Onboarding emails');
        [, $second] = $this->review($user, title: 'Onboarding emails');

        $this->assertSame('Onboarding emails', $first->project->name);
        $this->assertSame($first->project_id, $second->project_id);
    }

    public function test_a_keep_becomes_a_decision_and_reopening_it_retires_it(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/pricing');
        $keep = $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');

        $decision = Decision::query()->where('annotation_id', $keep->id)->firstOrFail();
        $this->assertSame(Decision::KIND_KEEP, $decision->kind);
        $this->assertSame('Keep the yellow hero.', $decision->text);
        $this->assertSame('/pricing', $decision->page);
        $this->assertSame('Owner', $decision->decided_by);
        $this->assertNull($decision->retired_at);

        app(MarkLifecycleService::class)->reopen($keep->fresh());

        $this->assertNotNull($decision->fresh()->retired_at);
    }

    public function test_an_answered_question_becomes_a_decision(): void
    {
        [, $review] = $this->review();
        $question = $this->mark($review, Annotation::SEVERITY_QUESTION, 'Should the trial be 14 days?');

        $this->assertSame(0, Decision::query()->count());

        app(MarkLifecycleService::class)->answerQuestion($question, 'No, 30 days.');

        $decision = Decision::query()->sole();
        $this->assertSame(Decision::KIND_ANSWER, $decision->kind);
        $this->assertSame('No, 30 days.', $decision->text);
        $this->assertSame('Should the trial be 14 days?', $decision->detail);

        app(MarkLifecycleService::class)->answerQuestion($question->fresh(), 'Yes, 14 days.');

        $this->assertSame(1, Decision::query()->count());
        $this->assertSame('Yes, 14 days.', $decision->fresh()->text);
    }

    public function test_marks_from_a_second_opinion_or_an_agent_are_not_decisions(): void
    {
        [, $review] = $this->review();
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Looks fine.', Annotation::SOURCE_VISION);
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Kept.', Annotation::SOURCE_AGENT);

        $this->assertSame(0, Decision::query()->count());
    }

    public function test_approving_records_a_decision_and_reopening_retires_it(): void
    {
        [, $review] = $this->review(title: 'Pricing page');
        $reviews = app(ReviewService::class);

        $reviews->decide($review, Review::STATUS_APPROVED, 'Ship it.');

        $decision = Decision::query()->where('kind', Decision::KIND_APPROVAL)->sole();
        $this->assertSame('Approved Pricing page', $decision->text);
        $this->assertSame('Ship it.', $decision->detail);

        $reviews->setStatus($review->fresh(), Review::STATUS_PENDING);
        $this->assertNotNull($decision->fresh()->retired_at);

        $reviews->setStatus($review->fresh(), Review::STATUS_APPROVED);
        $this->assertSame(1, Decision::query()->count());
        $this->assertNull($decision->fresh()->retired_at);
    }

    public function test_decisions_outlive_the_review_they_came_from(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the logo small.');
        $project = $review->project;

        $review->delete();

        $decision = $project->decisions()->sole();
        $this->assertNull($decision->review_id);
        $this->assertSame('Keep the logo small.', $decision->text);
    }

    public function test_the_review_payload_carries_the_projects_newest_decisions(): void
    {
        [$user, $first] = $this->review(pageUrl: 'https://acme.com/');
        $this->mark($first, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');
        [, $second] = $this->review($user, pageUrl: 'https://acme.com/about');

        $payload = $second->toAgentPayload();

        $this->assertSame('acme.com', $payload['project']['name']);
        $this->assertSame('Keep the yellow hero.', $payload['project']['decisions'][0]['text']);
        $this->assertStringContainsString('project.decisions', $payload['guidance']);
    }

    public function test_the_payload_keeps_only_a_few_decisions_inline(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');

        foreach (range(1, ProjectService::INLINE_DECISIONS + 3) as $n) {
            $this->mark($review, Annotation::SEVERITY_KEEP, "Keep part {$n}. ".str_repeat('x', 400));
        }

        $project = $review->fresh()->toAgentPayload()['project'];

        $this->assertCount(ProjectService::INLINE_DECISIONS, $project['decisions']);
        $this->assertSame(3, $project['more_decisions']);
        $this->assertLessThanOrEqual(160, mb_strlen($project['decisions'][0]['text']));
    }

    public function test_get_project_context_reads_a_project_by_page_review_or_name(): void
    {
        [$user, $review] = $this->review(pageUrl: 'https://acme.com/');
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');

        ReviseMyServer::actingAs($user)->tool(GetProjectContextTool::class, [])
            ->assertSee('acme.com');

        ReviseMyServer::actingAs($user)->tool(GetProjectContextTool::class, ['page_url' => 'https://www.acme.com/team'])
            ->assertSee('Keep the yellow hero.');

        ReviseMyServer::actingAs($user)->tool(GetProjectContextTool::class, ['review_id' => $review->public_id])
            ->assertSee('Keep the yellow hero.');

        ReviseMyServer::actingAs($user)->tool(GetProjectContextTool::class, ['project' => 'acme.com'])
            ->assertSee('Keep the yellow hero.');
    }

    public function test_get_project_context_never_reads_another_workspace(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');
        $stranger = app(TryTokenService::class)->create()['user'];

        ReviseMyServer::actingAs($stranger)->tool(GetProjectContextTool::class, ['review_id' => $review->public_id])
            ->assertDontSee('Keep the yellow hero.');

        ReviseMyServer::actingAs($stranger)->tool(GetProjectContextTool::class, ['page_url' => 'https://acme.com/'])
            ->assertDontSee('Keep the yellow hero.');

        $this->assertSame($review->workspace_id, $review->fresh()->workspace_id);
    }

    public function test_a_named_project_takes_the_whole_chain_and_its_decisions(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');
        $next = $this->nextPass($review);

        $project = app(ProjectService::class)->assignNamed($next, 'Acme relaunch');

        $this->assertSame($project->id, $review->fresh()->project_id);
        $this->assertSame($project->id, $next->fresh()->project_id);
        $this->assertSame('Keep the yellow hero.', $project->decisions()->sole()->text);
    }

    public function test_the_owner_sees_the_projects_decisions_floating_on_the_review_and_a_guest_does_not(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/pricing');
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');

        $this->get('/r/'.$review->token)->assertOk()
            ->assertSee('data-decisions-dock', false)
            ->assertSee('Keep the yellow hero.')
            ->assertSee('1 decision');

        $this->get('/r/'.$review->share_token)->assertOk()
            ->assertDontSee('data-decisions-dock', false);
    }

    public function test_a_verified_fix_becomes_a_decision_so_it_stays_fixed(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $mark = $this->mark($review, Annotation::SEVERITY_MUST_FIX, 'The price wraps on phones.');
        $lifecycle = app(MarkLifecycleService::class);

        $this->assertSame(0, Decision::query()->count());

        $lifecycle->resolveByOwner($mark->fresh(), 'Shortened the label.');
        $this->assertSame(0, Decision::query()->count());

        $lifecycle->verify($mark->fresh());
        $decision = Decision::query()->sole();
        $this->assertSame(Decision::KIND_FIXED, $decision->kind);
        $this->assertSame('The price wraps on phones.', $decision->text);
        $this->assertSame('Shortened the label.', $decision->detail);

        $lifecycle->reopen($mark->fresh());
        $this->assertNotNull($decision->fresh()->retired_at);
    }

    public function test_rules_lead_the_inline_list_ahead_of_fixes(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $lifecycle = app(MarkLifecycleService::class);

        foreach (range(1, ProjectService::INLINE_DECISIONS) as $n) {
            $mark = $this->mark($review, Annotation::SEVERITY_NIT, "Fix {$n}");
            $lifecycle->resolveByOwner($mark->fresh());
            $lifecycle->verify($mark->fresh());
        }

        app(DecisionRecorder::class)->addRule($review->project, 'Buttons use sentence case.');

        $decisions = $review->fresh()->toAgentPayload()['project']['decisions'];

        $this->assertSame(Decision::KIND_RULE, $decisions[0]['kind']);
        $this->assertSame('Buttons use sentence case.', $decisions[0]['text']);
    }

    public function test_the_owner_adds_and_retires_rules_from_the_review(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');

        Livewire::test('review-page', ['token' => $review->token])
            ->set('ruleDraft', 'Buttons use sentence case.')
            ->call('addRule')
            ->assertSet('ruleDraft', '')
            ->assertSee('Buttons use sentence case.');

        $rule = Decision::query()->where('kind', Decision::KIND_RULE)->sole();
        $this->assertSame('Owner', $rule->decided_by);

        Livewire::test('review-page', ['token' => $review->token])
            ->call('retireDecision', $rule->id);
        $this->assertNotNull($rule->fresh()->retired_at);

        Livewire::test('review-page', ['token' => $review->share_token])
            ->set('ruleDraft', 'Guests cannot add rules.')
            ->call('addRule');
        $this->assertSame(1, Decision::query()->count());
    }

    public function test_a_review_an_agent_takes_over_brings_its_decisions_along(): void
    {
        [, $review] = $this->review(pageUrl: 'https://acme.com/');
        $review->update(['origin' => Review::ORIGIN_WEB]);
        $this->mark($review, Annotation::SEVERITY_KEEP, 'Keep the yellow hero.');
        $agent = app(TryTokenService::class)->create()['user'];

        $taken = app(ReviewService::class)->findOrAdopt($agent->workspace, $review->token);

        $this->assertNotNull($taken);
        $this->assertSame($agent->workspace->id, $taken->project->workspace_id);
        $this->assertSame('Keep the yellow hero.', $taken->project->decisions()->sole()->text);
    }

    /**
     * @return array{0: User, 1: Review}
     */
    protected function review(?User $user = null, ?string $pageUrl = null, string $title = 'Hero'): array
    {
        $user ??= app(TryTokenService::class)->create()['user'];

        $review = Review::query()->create([
            'workspace_id' => $user->workspace->id,
            'title' => $title,
            'page_url' => $pageUrl,
            'status' => Review::STATUS_PENDING,
        ]);
        $review->screenshots()->create(['path' => 'reviews/x/1.png', 'disk' => 'public', 'width' => 1, 'height' => 1, 'sort_order' => 0]);

        return [$user, $review->fresh()];
    }

    protected function nextPass(Review $parent, ?string $pageUrl = null): Review
    {
        $child = Review::query()->create([
            'workspace_id' => $parent->workspace_id,
            'parent_id' => $parent->id,
            'pass' => $parent->pass + 1,
            'title' => 'Pass '.($parent->pass + 1),
            'page_url' => $pageUrl ?? $parent->page_url,
        ]);
        $child->screenshots()->create(['path' => 'reviews/y/1.png', 'disk' => 'public', 'width' => 1, 'height' => 1, 'sort_order' => 0]);

        return $child->fresh();
    }

    protected function mark(Review $review, string $severity, string $body, string $source = Annotation::SOURCE_HUMAN): Annotation
    {
        return app(MarkLifecycleService::class)->createMark(
            $review->screenshots()->firstOrFail(),
            0.5,
            0.5,
            null,
            $severity,
            $body,
            ['source' => $source, 'snap' => false],
        );
    }
}
