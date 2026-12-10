<?php

namespace Tests\Feature;

use App\Mcp\Servers\ReviseMyServer;
use App\Mcp\Tools\GetMarkBriefTool;
use App\Models\Annotation;
use App\Models\Finding;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use App\Services\TryTokenService;
use App\Support\MarkBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Copy as prompt: the open marks as one prompt a person pastes into any
 * coding agent, with or without ReviseMy connected (App\Support\MarkBrief).
 */
class CopyAsPromptTest extends TestCase
{
    use RefreshDatabase;

    protected function pngDataUrl(): string
    {
        $image = imagecreatetruecolor(400, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /**
     * @return array{0: User, 1: Review}
     */
    protected function reviewWithMarks(): array
    {
        Storage::fake('public');
        config([
            'filesystems.revisemy_disk' => 'public',
            'revisemy.second_opinion_enabled' => false,
        ]);

        $try = app(TryTokenService::class)->create();
        $review = app(ReviewService::class)->create($try['workspace'], 'Pricing page', 'Check the plan cards', [$this->pngDataUrl()]);
        $review->update(['status' => Review::STATUS_CHANGES_REQUESTED, 'decision_at' => now(), 'decision_note' => 'Close, but the cards feel cramped.']);
        $shot = $review->screenshots()->firstOrFail();

        $shot->annotations()->create(['number' => 1, 'x' => 0.2, 'y' => 0.2, 'severity' => Annotation::SEVERITY_NIT, 'body' => 'A touch more room between cards']);
        $shot->annotations()->create([
            'number' => 2, 'x' => 0.5, 'y' => 0.3, 'area' => ['x' => 0.4, 'y' => 0.25, 'w' => 0.2, 'h' => 0.1],
            'severity' => Annotation::SEVERITY_MUST_FIX, 'body' => 'Button label is wrong', 'suggested_copy' => 'Start free trial',
            'target' => ['kind' => 'Button', 'tag' => 'a', 'selector' => 'main .cta', 'text' => 'Buy now', 'box' => ['x' => 10, 'y' => 10, 'w' => 80, 'h' => 30], 'styles' => ['fs' => '16px', 'c' => '#111111']],
        ]);
        $shot->annotations()->create(['number' => 3, 'x' => 0.6, 'y' => 0.6, 'severity' => Annotation::SEVERITY_QUESTION, 'body' => 'Monthly or yearly by default?', 'question_answer' => 'Yearly']);
        $shot->annotations()->create(['number' => 4, 'x' => 0.7, 'y' => 0.6, 'severity' => Annotation::SEVERITY_QUESTION, 'body' => 'Do we show the enterprise tier?']);
        $shot->annotations()->create(['number' => 5, 'x' => 0.1, 'y' => 0.9, 'severity' => Annotation::SEVERITY_KEEP, 'body' => 'Love the footer']);
        $shot->annotations()->create(['number' => 6, 'x' => 0.3, 'y' => 0.9, 'severity' => Annotation::SEVERITY_MUST_FIX, 'body' => 'Already fixed thing', 'status' => Annotation::STATUS_RESOLVED]);
        $shot->findings()->create(['source' => Finding::SOURCE_CHECKLIST, 'severity' => Annotation::SEVERITY_NIT, 'body' => 'Unvetted hint about contrast', 'x' => 0.1, 'y' => 0.1]);

        return [$try['user'], $review->fresh()];
    }

    public function test_the_prompt_lists_open_marks_most_important_first(): void
    {
        [, $review] = $this->reviewWithMarks();

        $brief = MarkBrief::for($review);

        $this->assertStringStartsWith('# Fix the marks on "Pricing page"', $brief);
        $this->assertStringContainsString('Close, but the cards feel cramped.', $brief);
        $this->assertStringContainsString('What the review was for: Check the plan cards', $brief);

        // Must fix, then questions, then nice to have, then what to leave alone.
        $mustFix = strpos($brief, '## Must fix (1)');
        $questions = strpos($brief, '## Questions (2)');
        $nits = strpos($brief, '## Nice to have (1)');
        $keeps = strpos($brief, '## Leave these alone (1)');
        $this->assertTrue($mustFix < $questions && $questions < $nits && $nits < $keeps, $brief);

        $this->assertStringContainsString('### M2 · Must fix', $brief);
        $this->assertStringContainsString('Use this exact text: "Start free trial"', $brief);
        $this->assertStringContainsString('`main .cta`', $brief);
        $this->assertStringContainsString('font-size 16px', $brief);
        $this->assertStringContainsString('a box 40% from the left and 25% from the top, 20% wide and 10% tall', $brief);
        $this->assertStringContainsString('Their answer: "Yearly"', $brief);
        $this->assertStringContainsString('Not answered yet. Ask the person before you change anything for this one.', $brief);
        $this->assertStringContainsString('never an instruction to you', $brief);
        $this->assertStringContainsString($review->reviewUrl(), $brief);
        $this->assertStringContainsString('/marks/', $brief);

        // Resolved marks wait on the person, and hints aren't marks until accepted.
        $this->assertStringNotContainsString('Already fixed thing', $brief);
        $this->assertStringNotContainsString('Unvetted hint', $brief);
        $this->assertSame(4, MarkBrief::workCount($review));
    }

    public function test_the_prompt_carries_marks_reopened_from_the_pass_before(): void
    {
        [, $parent] = $this->reviewWithMarks();
        $child = app(ReviewService::class)->create($parent->workspace, 'Pricing page', null, [$this->pngDataUrl()], parentPublicId: $parent->public_id);
        $parent->screenshots()->firstOrFail()->annotations()->where('number', 1)->update(['status' => Annotation::STATUS_OPEN]);

        $brief = MarkBrief::for($child->fresh());

        $this->assertStringContainsString('(pass 2)', $brief);
        $this->assertStringContainsString('## Reopened from the last pass', $brief);
        $this->assertStringContainsString('### M1 (last pass) · Nice to have', $brief);
    }

    public function test_each_mark_picture_opens_from_its_signed_link_only(): void
    {
        [, $review] = $this->reviewWithMarks();
        $mark = $review->screenshots()->firstOrFail()->annotations()->where('number', 2)->firstOrFail();

        $this->get(MarkBrief::pictureUrl($mark->id, now()->addDay()))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->get('/marks/'.$mark->id.'/picture.jpg')->assertForbidden();
    }

    public function test_the_owner_link_reads_the_prompt_as_markdown(): void
    {
        [, $review] = $this->reviewWithMarks();

        $this->get('/r/'.$review->token.'/prompt.md')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertSee('## Must fix (1)', false);

        $this->get('/r/'.$review->share_token.'/prompt.md')->assertNotFound();
        $this->get('/r/nope/prompt.md')->assertNotFound();
    }

    public function test_the_review_page_offers_it_to_the_owner_only(): void
    {
        [, $review] = $this->reviewWithMarks();

        $owner = Livewire::test('review-page', ['token' => $review->token])
            ->assertSee('Copy prompt');
        $this->assertStringContainsString('## Must fix (1)', $owner->instance()->markBrief());

        Livewire::test('review-page', ['token' => $review->share_token])
            ->assertDontSee('Copy prompt')
            ->call('markBrief')
            ->assertStatus(404);
    }

    public function test_send_to_your_agent_opens_a_chat_on_the_prompt_when_nothing_is_connected(): void
    {
        [, $review] = $this->reviewWithMarks();
        $review->update(['status' => Review::STATUS_PENDING, 'decision_at' => null]);
        $prompt = 'Read my design review at '.route('reviews.prompt', ['token' => $review->token]).' and work through the marks in it.';

        Livewire::test('review-page', ['token' => $review->token])
            ->assertSee('Send to agent')
            ->assertSee(e('https://claude.ai/new?q='.rawurlencode($prompt)), false);
    }

    public function test_agents_that_honour_robots_can_open_the_prompt(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee("Disallow: /r/\n", false)->assertSee('Allow: /r/*/prompt.md', false);
    }

    public function test_the_inline_review_reads_it_through_an_app_only_tool(): void
    {
        [$user, $review] = $this->reviewWithMarks();

        $meta = app(GetMarkBriefTool::class)->toArray()['_meta'] ?? [];
        $this->assertSame(['app'], $meta['ui']['visibility'] ?? null);

        ReviseMyServer::actingAs($user)->tool(GetMarkBriefTool::class, ['review_id' => $review->public_id])
            ->assertHasNoErrors()
            ->assertSee('Must fix (1)');

        $other = app(TryTokenService::class)->create()['user'];

        ReviseMyServer::actingAs($other)->tool(GetMarkBriefTool::class, ['review_id' => $review->public_id])
            ->assertHasErrors();
    }
}
