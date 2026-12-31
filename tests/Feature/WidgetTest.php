<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\Finding;
use App\Models\Review;
use App\Models\User;
use App\Models\Widget;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The feedback widget: getting one for a site, what it may send, and how
 * that lands in the owner's reviews.
 */
class WidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['filesystems.revisemy_disk' => 'public']);
    }

    protected function widget(): Widget
    {
        return app(TryTokenService::class)->createWorkspaceUser()->workspace->widgets()->create(['hosts' => ['example.com', 'shop-*.vercel.app']]);
    }

    /** @param array<string, mixed> $with */
    protected function send(Widget $widget, array $with = [], ?string $origin = 'https://example.com'): TestResponse
    {
        return $this->withHeaders($origin === null ? [] : ['Origin' => $origin])->post('/api/widget/'.$widget->key, [
            'feeling' => 'dislike',
            'page' => 'https://example.com/pricing?token=secret#top',
            'picture' => UploadedFile::fake()->image('page.jpg', 1200, 800),
            'dpr' => '1',
            ...$with,
        ], ['Accept' => 'application/json']);
    }

    public function test_a_drawing_lands_as_a_guests_suggestion_on_the_part_it_goes_round(): void
    {
        $widget = $this->widget();

        $this->send($widget, [
            'note' => 'Hard to read.',
            'name' => 'Alex',
            'strokes' => json_encode(['dislike' => [[[0.08, 0.24], [0.26, 0.24], [0.26, 0.34], [0.08, 0.34], [0.08, 0.245]]]]),
            'elements' => json_encode([
                'version' => 2, 'docWidth' => 1200, 'docHeight' => 800, 'viewport' => ['width' => 1200, 'height' => 800],
                'elements' => [['selector' => '#buy', 'tag' => 'a', 'kind' => 'Button', 'text' => 'Buy now', 'box' => ['x' => 100, 'y' => 200, 'w' => 200, 'h' => 60], 'parent' => null]],
            ]),
        ])->assertCreated();

        $review = Review::query()->sole();
        $this->assertSame('Feedback on example.com', $review->title);
        $this->assertSame(Review::ORIGIN_WIDGET, $review->origin);
        $this->assertSame('https://example.com/pricing', $review->page_url, 'the query can hold secrets');
        $this->assertSame('example.com', $review->project->name);
        $this->assertSame('/pricing · Desktop', $review->screenshots->first()->railLabel(0));

        $finding = Finding::query()->sole();
        $this->assertSame([Finding::SOURCE_GUEST, 'Alex', Annotation::SEVERITY_MUST_FIX, 'Hard to read.'], [$finding->source, $finding->author, $finding->severity, $finding->body]);
        $this->assertCount(1, $finding->pointing['strokes']);
        $this->assertSame('#buy', $finding->target['selector']);
        $this->assertSame(0, $review->annotations()->count(), 'a visitor never makes a mark');
        $this->assertSame($review->id, $widget->fresh()->review_id);
    }

    public function test_a_like_with_nothing_else_is_about_the_page_and_is_a_decision_only_once_kept(): void
    {
        $this->send($this->widget(), ['feeling' => 'like'])->assertCreated();

        $review = Review::query()->sole();
        $finding = Finding::query()->sole();
        $this->assertSame([Annotation::SEVERITY_KEEP, 'I like this.', ['whole' => true]], [$finding->severity, $finding->body, $finding->pointing]);
        $this->assertSame(0, $review->project->decisions()->count());

        Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', $finding->id)->assertHasNoErrors();

        $this->assertSame(Annotation::SEVERITY_KEEP, $review->annotations()->sole()->severity);
        $this->assertSame(1, $review->project->decisions()->count());
    }

    public function test_both_pens_leave_one_suggestion_each_and_their_colour_stays_with_the_mark(): void
    {
        $line = fn (float $y) => [[[0.1, $y], [0.4, $y], [0.4, $y + 0.1]]];
        $this->send($this->widget(), ['note' => 'Love the header, not the button.', 'strokes' => json_encode(['like' => $line(0.1), 'dislike' => $line(0.5)])])->assertCreated();

        $review = Review::query()->sole();
        $this->assertSame([['keep', 'like'], ['must-fix', 'dislike']], Finding::query()->orderBy('id')->get()->map(fn (Finding $finding) => [$finding->severity, $finding->pointing['pen']])->all());
        $this->assertSame(1, $review->screenshots()->count());

        Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', Finding::query()->latest('id')->value('id'))->assertHasNoErrors();
        $this->assertSame('dislike', $review->annotations()->sole()->drawing()['pen']);
    }

    public function test_words_with_no_pen_are_enough_and_nothing_at_all_is_not(): void
    {
        $this->send($widget = $this->widget(), ['feeling' => null])->assertJsonValidationErrors('feeling');
        $this->send($widget, ['feeling' => null, 'note' => 'Where are the prices?'])->assertCreated();

        $this->assertSame(['suggestion', ['whole' => true]], [Finding::query()->sole()->severity, Finding::query()->sole()->pointing]);
    }

    public function test_notes_share_a_review_until_it_is_full_or_decided(): void
    {
        $widget = $this->widget();
        $credits = $widget->workspace->totalCredits();

        foreach (range(1, 6) as $ignored) {
            $this->send($widget)->assertCreated();
        }

        $this->assertSame([5, 1], Review::query()->orderBy('id')->get()->map(fn (Review $review) => $review->screenshots()->count())->all());
        $this->assertSame($credits - 2, $widget->workspace->fresh()->totalCredits());

        Review::query()->latest('id')->first()->update(['status' => Review::STATUS_CHANGES_REQUESTED]);
        $this->travel(2)->minutes();
        $this->send($widget)->assertCreated();
        $this->assertSame(3, Review::query()->count());
    }

    /** @return array<string, array{0: ?string, 1: int}> */
    public static function origins(): array
    {
        return [
            'the site' => ['https://example.com', 201],
            'under it' => ['https://www.example.com', 201],
            'a preview' => ['https://shop-git-new-nav.vercel.app', 201],
            'someone’s machine' => ['http://localhost:3000', 201],
            'another preview' => ['https://other.vercel.app', 403],
            'a lookalike' => ['https://notexample.com', 403],
            'a file' => ['null', 403],
            'no origin' => [null, 403],
        ];
    }

    #[DataProvider('origins')]
    public function test_it_only_takes_feedback_from_its_own_site(?string $origin, int $status): void
    {
        $this->send($this->widget(), origin: $origin)->assertStatus($status);
    }

    public function test_what_it_turns_away(): void
    {
        $widget = $this->widget();

        $this->send($widget, ['feeling' => 'love'])->assertJsonValidationErrors('feeling');
        $this->send($widget, ['picture' => UploadedFile::fake()->create('page.svg', 1, 'image/svg+xml')])->assertJsonValidationErrors('picture');
        $this->send($widget, ['page' => 'javascript:alert(1)'])->assertJsonValidationErrors('page');

        $widget->workspace->update(['credits_balance' => 0, 'purchased_credits' => 0, 'credits_period_start' => now()]);
        $this->send($widget)->assertStatus(503)->assertJson(['message' => 'This site can’t take feedback right now.']);

        $this->travel(2)->minutes();
        $widget->workspace->update(['credits_balance' => 10]);
        config(['revisemy.widget_per_day' => 1]);
        $this->send($widget)->assertStatus(429);

        $widget->delete();
        $this->send($widget)->assertNotFound();
        $this->assertSame(0, Review::query()->count());
    }

    public function test_getting_and_removing_a_widget(): void
    {
        $this->get('/widget')->assertOk()->assertSee('data-key="demo"', false);

        $this->post('/widget', ['hosts' => 'not an address'])->assertSessionHasErrors('hosts');
        $this->assertGuest('web');

        $this->post('/widget', ['hosts' => 'https://www.Example.com/about, my-site-*.vercel.app'])->assertRedirect('/widget#yours');
        $widget = Widget::query()->sole();
        $this->assertSame(['example.com', 'my-site-*.vercel.app'], $widget->hosts);

        $this->post('/widget', ['hosts' => 'example.com my-site-*.vercel.app']);
        $this->assertSame(1, Widget::query()->count());
        $this->get('/widget')->assertSee($widget->key);

        $this->actingAs(app(TryTokenService::class)->createWorkspaceUser())->delete('/widget/'.$widget->id)->assertNotFound();
        $this->actingAs(User::query()->where('workspace_id', $widget->workspace_id)->first())->delete('/widget/'.$widget->id)->assertRedirect('/widget');
        $this->assertSame(0, Widget::query()->count());
    }

    public function test_the_page_can_be_found(): void
    {
        $this->get('/widget')->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertDontSee('noindex', false);
        $this->get('/sitemap.xml')->assertSee('/widget</loc>', false);
        $this->get('/widget.md')->assertOk()->assertSee('Only with a link');
        $this->get('/docs')->assertSee('href="/widget"', false);
        $this->get('/')->assertSee('href="/widget"', false);
        $this->get('/privacy')->assertSee('Feedback widget');
    }

    public function test_a_site_may_use_the_widgets_font(): void
    {
        $this->get('/widget/figtree-600.woff2')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertHeader('Content-Type', 'font/woff2');
        $this->get('/widget/figtree-123.woff2')->assertNotFound();
    }

    public function test_the_scripts_are_for_any_page_and_keep_their_names_to_themselves(): void
    {
        foreach (['/widget.js', '/widget/picture.js'] as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertCookieMissing(config('session.cookie'));
            $this->assertStringStartsWith('(()=>{', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('/(^|[;}\n])\s*(import|export)[ {]/', $response->getContent());
        }
    }
}
