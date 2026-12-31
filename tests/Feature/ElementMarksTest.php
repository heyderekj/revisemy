<?php

namespace Tests\Feature;

use App\Mcp\Resources\ElementCollector;
use App\Mcp\Servers\ReviseMyServer;
use App\Mcp\Tools\AddMarkTool;
use App\Mcp\Tools\AddScreenshotTool;
use App\Mcp\Tools\GetShotElementsTool;
use App\Mcp\Tools\LookAtMarksTool;
use App\Models\Annotation;
use App\Models\Finding;
use App\Models\Review;
use App\Models\Screenshot;
use App\Models\User;
use App\Services\Capture\CaptureSettleScript;
use App\Services\MarkCrop;
use App\Services\TryTokenService;
use App\Support\MarkBrief;
use App\Support\MarkSizes;
use App\Support\PageProblems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Marks know the element they're on: picked with a click, matched from a
 * drawn box, kept as a snapshot, and handed to the agent with each pin.
 */
class ElementMarksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The fixture the browser specs use: a 1200×800 shot at 1×, a hero box
     * holding a heading and a #buy button.
     *
     * @return array<string, mixed>
     */
    protected function elements(): array
    {
        return [
            'version' => 2,
            'docWidth' => 1200,
            'docHeight' => 800,
            'viewport' => ['width' => 1200, 'height' => 800],
            'elements' => [
                ['selector' => '#hero', 'tag' => 'section', 'kind' => 'Box', 'text' => 'Plans for every team Buy now', 'box' => ['x' => 60, 'y' => 60, 'w' => 600, 'h' => 300], 'parent' => null, 'styles' => ['bg' => '#eef2ff', 'r' => 16]],
                ['selector' => '#hero > h1', 'tag' => 'h1', 'kind' => 'Heading', 'text' => 'Plans for every team', 'box' => ['x' => 100, 'y' => 100, 'w' => 400, 'h' => 48], 'parent' => 0, 'styles' => ['fs' => 40, 'fw' => 700]],
                ['selector' => '#buy', 'tag' => 'a', 'kind' => 'Button', 'text' => 'Buy now', 'role' => 'link', 'box' => ['x' => 100, 'y' => 200, 'w' => 200, 'h' => 60], 'parent' => 0, 'styles' => ['fs' => 18, 'c' => '#ffffff', 'bg' => '#2563eb', 'p' => [18, 32, 18, 32], 'r' => 10]],
            ],
            'lines' => [
                [1, 100, 24, [100, 90, 200, 50], 'Plans for'],
                [1, 124, 24, [100, 90, 200, 90], 'every team'],
                [2, 218, 24, [130, 40, 175, 35], 'Buy now'],
            ],
        ];
    }

    protected function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /**
     * @return array{0: User, 1: Review, 2: string}
     */
    protected function setUpReview(bool $withElements = true): array
    {
        Storage::fake('public');
        Queue::fake();
        config(['filesystems.revisemy_disk' => 'public', 'revisemy.second_opinion_enabled' => false]);

        $try = app(TryTokenService::class)->create();
        $response = $this->withToken($try['token'])->postJson('/api/reviews', [
            'title' => 'Pricing',
            'images' => [$this->png(1200, 800)],
        ] + ($withElements ? ['image_details' => [['dpr' => 1, 'elements' => $this->elements()]]] : []))->assertCreated();

        return [$try['user'], Review::query()->where('public_id', $response->json('id'))->firstOrFail(), $try['token']];
    }

    public function test_an_uploaded_map_is_kept_and_its_list_is_served_like_the_shot(): void
    {
        [, $review] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();

        $this->assertSame(3, $shot->meta['element_count']);
        $this->assertSame('upload', $shot->meta['elements_source']);
        $this->assertSame(1.0, (float) $shot->meta['dpr']);

        $list = $this->get('/r/'.$review->share_token.'/shots/'.$shot->id.'/elements')->assertOk()->json();
        $this->assertSame([2, 100, 200, 200, 60, 0, 'Buy now', 0], $list['e'][2]);
        $this->assertSame(['Box', 'Heading', 'Button'], $list['kinds']);

        $this->get($shot->elementsUrl())->assertOk();
        $this->get('/r/not-the-token/shots/'.$shot->id.'/elements')->assertNotFound();
        $this->get('/shots/'.$shot->id.'/elements')->assertForbidden();
    }

    public function test_a_shot_without_a_map_has_no_element_list(): void
    {
        [, $review] = $this->setUpReview(withElements: false);
        $shot = $review->screenshots()->firstOrFail();

        $this->assertNull($shot->elementsUrl());
        $this->get('/r/'.$review->share_token.'/shots/'.$shot->id.'/elements')->assertNotFound();
    }

    public function test_a_map_that_does_not_fit_the_image_is_left_out_and_the_review_still_opens(): void
    {
        Storage::fake('public');
        Queue::fake();
        $token = app(TryTokenService::class)->create()['token'];

        $response = $this->withToken($token)->postJson('/api/reviews', [
            'title' => 'Mismatch',
            'images' => [$this->png(1200, 800)],
            'image_details' => [['dpr' => 2, 'elements' => $this->elements()]],
        ])->assertCreated();

        $meta = $response->json('screenshots.0.meta');
        $this->assertArrayNotHasKey('element_count', $meta);
        $this->assertStringContainsString("doesn't match", $meta['elements_skipped']);
    }

    public function test_without_a_dpr_the_map_works_it_out(): void
    {
        Storage::fake('public');
        Queue::fake();
        $token = app(TryTokenService::class)->create()['token'];

        $map = $this->elements();
        $map['docWidth'] = 600;

        $response = $this->withToken($token)->postJson('/api/reviews', [
            'title' => 'Retina',
            'images' => [$this->png(1200, 800)],
            'image_details' => [['elements' => json_encode($map)]],
        ])->assertCreated();

        $this->assertSame(2, $response->json('screenshots.0.meta.dpr'));
    }

    public function test_a_click_picks_the_element_and_the_mark_takes_its_box(): void
    {
        [, $review] = $this->setUpReview();

        $page = Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
            ->assertSet('pendingTarget.selector', '#buy')
            ->assertSet('pendingTarget.via', 'picked')
            ->assertSet('pendingParent', 0)
            ->assertSee('Leave a note')
            ->assertSee('Use area');

        // Wider: the hero around it.
        $page->call('widenPendingElement')
            ->assertSet('pendingTarget.selector', '#hero')
            ->set('draftBody', 'More air around the hero.')
            ->call('savePin');

        $mark = Annotation::query()->firstOrFail();
        $this->assertSame('#hero', $mark->target['selector']);
        $this->assertEqualsWithDelta(0.05, $mark->region()['x'], 0.0001);
        $this->assertEqualsWithDelta(0.375, $mark->region()['h'], 0.0001);
    }

    public function test_just_the_area_drops_the_element(): void
    {
        [, $review] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
            ->call('dropPendingElement')
            ->set('draftBody', 'Just here.')
            ->call('savePin');

        $this->assertNull(Annotation::query()->firstOrFail()->target);
    }

    public function test_a_drawn_box_is_matched_and_a_spot_stays_a_spot(): void
    {
        [, $review] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 96 / 1200, 196 / 800, 208 / 1200, 68 / 800)
            ->assertSet('pendingTarget.via', 'matched')
            ->set('draftBody', 'Drawn.')
            ->call('savePin')
            ->call('startPin', 300 / 1200, 124 / 800)
            ->assertSet('pendingTarget', null)
            ->set('draftBody', 'Spot.')
            ->call('savePin')
            // Snap off: a drawn box stays free.
            ->call('startPin', 96 / 1200, 196 / 800, 208 / 1200, 68 / 800, null, false)
            ->assertSet('pendingTarget', null);

        $drawn = Annotation::query()->where('body', 'Drawn.')->firstOrFail();
        $this->assertSame('#buy', $drawn->target['selector']);
        // The box stays as drawn.
        $this->assertEqualsWithDelta(96 / 1200, $drawn->region()['x'], 0.0001);
        $this->assertNull(Annotation::query()->where('body', 'Spot.')->firstOrFail()->target);
    }

    public function test_a_small_box_on_a_long_page_is_still_a_box(): void
    {
        [, $review] = $this->setUpReview();

        // 0.5% tall: under the old 1% floor, which turned it into a point.
        Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 0.1, 0.1, 0.2, 0.005)
            ->set('draftBody', 'Thin.')
            ->call('savePin');

        $this->assertEqualsWithDelta(0.005, Annotation::query()->firstOrFail()->region()['h'], 0.0001);
    }

    public function test_a_guest_pick_carries_over_when_the_owner_accepts_it(): void
    {
        [, $review] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->share_token])
            ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
            ->set('guestName', 'Sam')
            ->set('draftBody', 'Bigger button.')
            ->call('savePin');

        $finding = Finding::query()->firstOrFail();
        $this->assertSame('#buy', $finding->target['selector']);

        Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', $finding->id);

        $this->assertSame('picked', Annotation::query()->firstOrFail()->target['via']);
    }

    public function test_an_ask_needs_no_words_and_the_agent_gets_it_exactly(): void
    {
        [, $review] = $this->setUpReview();
        $buy = [100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2];

        $page = Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', ...$buy)
            ->set('draftAsk', 'remove')
            ->call('savePin')
            ->assertHasNoErrors()
            ->assertSet('draftAsk', null)
            // Moving it: next to another part, never next to itself.
            ->call('startPin', ...$buy)
            ->call('placePendingMove', 2, 'above')
            ->assertSet('draftAsk', null)
            ->call('placePendingMove', 1, 'above')
            ->assertSee('Move it above Heading “Plans for every team”')
            ->set('draftBody', 'People should see it first.')
            ->call('savePin')
            ->assertHasNoErrors();

        // A part can't move next to something inside it.
        $page->call('startPin', 60 / 1200, 60 / 800, 600 / 1200, 300 / 800, 0)
            ->call('placePendingMove', 1, 'below')
            ->assertSet('pendingMove', null);

        [$remove, $move] = Annotation::query()->orderBy('number')->get()->all();
        $this->assertSame('Remove this.', $remove->body);
        $this->assertSame('Move this above Heading “Plans for every team”. People should see it first.', $move->body);

        // The picture the agent looks at shows where it goes: key yellow above the heading.
        $crop = app(MarkCrop::class)->for($move);
        $colour = imagecolorsforindex($image = imagecreatefromstring($crop['jpeg']), imagecolorat($image, (int) (0.25 * $crop['width']), (int) (100 / 1200 * $crop['width'])));
        $this->assertGreaterThan(200, $colour['red']);
        $this->assertLessThan(120, $colour['blue']);

        $payload = $review->fresh()->toAgentPayload();
        [$first, $second] = $payload['work_packets']['pins'];
        $this->assertSame(['do' => 'remove'], $first['ask']);
        $this->assertSame(['move', 'above', '#hero > h1'], [$second['ask']['do'], $second['ask']['place'], $second['ask']['to']['selector']]);
        $this->assertEqualsWithDelta(100 / 800, $second['ask']['line']['y'], 0.0001);
        $this->assertStringContainsString('- Move it above: Heading “Plans for every team” · `#hero > h1`', $page->instance()->markBrief());
    }

    public function test_a_part_goes_inside_another_but_never_the_one_that_holds_it(): void
    {
        [, $review] = $this->setUpReview();
        $shot = $review->screenshots()->first();
        $elements = [...$this->elements()['elements'], ['selector' => '#foot', 'tag' => 'section', 'kind' => 'Section', 'text' => 'Talk to us', 'box' => ['x' => 0, 'y' => 700, 'w' => 1200, 'h' => 100], 'parent' => null]];
        Storage::disk($shot->disk)->put($shot->meta['elements_path'], json_encode(['elements' => $elements] + $this->elements()));

        $page = Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
            ->call('placePendingMove', 0, 'inside')
            ->assertSet('draftAsk', null)
            ->call('placePendingMove', 3, 'inside')
            ->call('savePin')
            ->assertHasNoErrors();

        $pin = $review->fresh()->toAgentPayload()['work_packets']['pins'][0];
        $this->assertSame('Move this inside Section “Talk to us”.', $pin['body']);
        $this->assertArrayNotHasKey('line', $pin['ask']);
        $this->assertEqualsWithDelta(700 / 800, $pin['ask']['landing']['y'], 0.0001);
        $this->assertStringContainsString('- Move it inside: Section “Talk to us”', $page->instance()->markBrief());
    }

    public function test_one_mark_covers_several_parts_and_a_drawing_keeps_its_lines(): void
    {
        [, $review] = $this->setUpReview();

        $page = Livewire::test('review-page', ['token' => $review->share_token])
            ->set('guestName', 'Sam')
            ->call('startParts', [2, 1, 99, 'x'])
            ->assertSee('2 parts')
            // Asks for one part don't fit a mark on two.
            ->set('draftAsk', 'roomier')
            ->call('savePin')
            ->assertHasErrors('draftBody')
            ->set('draftAsk', 'order')
            ->call('savePin')
            ->assertHasNoErrors()
            // Not a line: nothing opens.
            ->call('startDrawing', [[[0.1, 0.1]], 'x', [['a', 'b'], [0.2]]])
            ->assertSet('pendingX', null)
            ->call('startDrawing', [[[0.15, 0.28], [0.3, 0.4], [0.25, 0.15]]])
            ->assertSee('over Button, Heading')
            ->set('draftBody', 'Closer together.')
            ->call('savePin')
            ->assertHasNoErrors();

        // A guest's parts and lines carry over when the owner accepts them.
        $owner = Livewire::test('review-page', ['token' => $review->token]);
        Finding::query()->orderBy('id')->get()->each(fn (Finding $finding) => $owner->call('acceptFinding', $finding->id));

        [$several, $drawn] = Annotation::query()->orderBy('number')->get()->all();
        $this->assertSame('Put these in this order: 1. Button “Buy now”, 2. Heading “Plans for every team”.', $several->body);

        $payload = $review->fresh()->toAgentPayload();
        $pins = $payload['screenshots'][0]['pins'];
        $this->assertSame(['#buy', '#hero > h1'], array_column($pins[0]['parts'], 'selector'));
        $this->assertTrue($pins[1]['drawn']);
        $this->assertCount(3, $pins[1]['strokes'][0]);
        $this->assertArrayNotHasKey('strokes', $payload['work_packets']['must_fix'][1]);

        $brief = $owner->instance()->markBrief();
        $this->assertStringContainsString('- Part 2: Heading “Plans for every team”', $brief);
        $this->assertStringContainsString('The person drew this on the page by hand', $brief);

        // The picture the agent looks at has the ink on it.
        $crop = app(MarkCrop::class)->for($drawn);
        $image = imagecreatefromstring($crop['jpeg']);
        $dark = imagecolorsforindex($image, imagecolorat($image, (int) (0.3 * $crop['width']), (int) (0.4 * 800 / 1200 * $crop['width'])));
        $this->assertLessThan(90, $dark['red']);
    }

    public function test_words_in_a_part_can_be_pointed_at(): void
    {
        [, $review] = $this->setUpReview();

        $page = Livewire::test('review-page', ['token' => $review->share_token])
            ->set('guestName', 'Sam')
            // Two different texts, words that aren't there, and backwards: nothing opens.
            ->call('startWords', [0, 0, 2, 0])
            ->call('startWords', [0, 0, 1, 7])
            ->call('startWords', [1, 0, 0, 0])
            ->assertSet('pendingX', null)
            ->call('startWords', [0, 1, 1, 0])
            ->assertSee('for every')
            ->set('draftBody', 'Say who it is for.')
            ->call('savePin')
            ->assertHasNoErrors();

        $owner = Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', Finding::query()->sole()->id);
        $pin = $review->fresh()->toAgentPayload()['screenshots'][0]['pins'][0];

        $this->assertSame('for every', $pin['words']['quote']);
        $this->assertCount(2, $pin['words']['rects']);
        $this->assertEqualsWithDelta(200 / 1200, $pin['words']['rects'][0]['x'], 0.001);
        $this->assertSame('#hero > h1', $pin['element']['selector']);
        $this->assertSame('words', $pin['element']['via']);
        // The mark is the words, not the whole heading.
        $this->assertEqualsWithDelta(150 / 1200, $pin['area']['w'], 0.001);
        $this->assertStringContainsString('- About these words: "for every"', $owner->instance()->markBrief());
        $this->assertNotNull(app(MarkCrop::class)->for(Annotation::query()->sole()));
    }

    public function test_a_note_on_the_whole_page_has_no_place(): void
    {
        [, $review, $token] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->share_token])
            ->set('guestName', 'Sam')
            ->call('startWholePage')
            ->set('draftBody', 'Feels crowded.')
            ->call('savePin')
            ->assertHasNoErrors();

        $finding = Finding::query()->sole();
        $this->assertNull($finding->x);
        $owner = Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', $finding->id)->assertSee('Whole page');

        $pin = $review->fresh()->toAgentPayload()['screenshots'][0]['pins'][0];
        $this->assertTrue($pin['whole_page']);
        $this->assertNull($pin['area']);
        $this->assertNull($pin['element']);
        $this->assertStringContainsString('- Where: the whole page', $owner->instance()->markBrief());
    }

    public function test_add_mark_takes_words_and_the_whole_page(): void
    {
        [$user, $review] = $this->setUpReview();
        $mark = ['review_id' => $review->public_id, 'screenshot_id' => $review->screenshots()->value('id'), 'severity' => 'must-fix', 'x' => 0.5, 'y' => 0];

        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, $mark + ['body' => 'Shorter.', 'words' => [0, 0, 0, 1]])->assertHasNoErrors();
        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, $mark + ['body' => 'Calmer.', 'whole_page' => true])->assertHasNoErrors();

        [$words, $whole] = Annotation::query()->orderBy('number')->get()->all();
        $this->assertSame('Plans for', $words->pointing['words']['quote']);
        $this->assertSame('#hero > h1', $words->target['selector']);
        $this->assertSame(['whole' => true], $whole->pointing);
        $this->assertNull($whole->target);
    }

    public function test_a_note_can_come_with_an_example(): void
    {
        [$user, $review] = $this->setUpReview();

        $guest = Livewire::test('review-page', ['token' => $review->share_token])
            ->set('guestName', 'Sam')
            ->call('startPin', 0.2, 0.2)
            ->set('draftBody', 'Like this.')
            ->call('savePin', 'data:image/png;base64,'.base64_encode('not a picture, whatever it says it is'))
            ->assertHasErrors('draftBody')
            // An address is never fetched.
            ->call('savePin', 'https://example.com/picture.png')
            ->assertHasNoErrors()
            ->call('startPin', 0.2, 0.2)
            ->set('draftBody', 'Like this.')
            ->call('savePin', $this->png(60, 40))
            ->assertHasNoErrors();

        [$plain, $shown] = Finding::query()->orderBy('id')->get()->all();
        $this->assertNull($plain->example_screenshot_id);
        $guest->assertSeeHtml('The example added to this suggestion');
        Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', $shown->id);

        // It goes with the mark, and never counts as one of the review's screenshots.
        $this->assertSame(1, $review->screenshots()->count());
        $pin = $review->fresh()->toAgentPayload()['screenshots'][0]['pins'][0];
        $this->get($pin['example_url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        ReviseMyServer::actingAs($user)->tool(LookAtMarksTool::class, ['id' => $review->public_id])->assertSee('The example the person added to M1');
    }

    public function test_a_size_that_was_pulled_only_goes_with_the_ask_it_fits(): void
    {
        [, $review] = $this->setUpReview();

        foreach ([['bigger', 150], ['smaller', 150], ['smaller', 5]] as [$ask, $scale]) {
            Livewire::test('review-page', ['token' => $review->token])
                ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
                ->set('draftAsk', $ask)
                ->set('draftScale', $scale)
                ->call('savePin')
                ->assertHasNoErrors();
        }

        $this->assertSame(
            ['Make this bigger, about 150% of the size it is now.', 'Make this smaller.', 'Make this smaller.'],
            Annotation::query()->orderBy('number')->pluck('body')->all(),
        );
    }

    public function test_keep_this_and_an_ask_do_not_go_together(): void
    {
        [, $review] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->token])
            ->call('startPin', 0.1, 0.1, 0.2, 0.2)
            ->set('draftAsk', 'bigger')
            ->set('draftSeverity', Annotation::SEVERITY_KEEP)
            ->call('savePin')
            ->assertHasErrors('draftBody');
    }

    public function test_a_mark_needs_no_note(): void
    {
        [$user, $review] = $this->setUpReview();

        foreach (array_keys(Annotation::severityLabels()) as $severity) {
            Livewire::test('review-page', ['token' => $review->token])
                ->call('startPin', 0.1, 0.1, 0.2, 0.2)
                ->set('draftSeverity', $severity)
                ->call('savePin')
                ->assertHasNoErrors();
        }

        Livewire::test('review-page', ['token' => $review->share_token])
            ->set('guestName', 'Sam')
            ->call('startPin', 0.5, 0.5)
            ->call('savePin')
            ->assertHasNoErrors();

        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, [
            'review_id' => $review->public_id,
            'screenshot_id' => $review->screenshots()->value('id'),
            'x' => 0.5, 'y' => 0.5, 'severity' => Annotation::SEVERITY_QUESTION,
        ])->assertOk();

        $this->assertSame(
            ['This needs work.', 'This could be better.', 'I have a question about this.', 'Keep this as it is.', 'I have a question about this.'],
            Annotation::query()->orderBy('number')->pluck('body')->all(),
        );
        $this->assertSame('This needs work.', Finding::query()->sole()->body);
    }

    public function test_a_guest_can_ask_and_say_what_kind_and_both_carry_over(): void
    {
        [, $review] = $this->setUpReview();

        Livewire::test('review-page', ['token' => $review->share_token])
            ->call('startPin', 100 / 1200, 200 / 800, 200 / 1200, 60 / 800, 2)
            ->call('placePendingMove', 1, 'below')
            ->set('draftSeverity', Annotation::SEVERITY_NIT)
            ->set('guestName', 'Sam')
            ->call('savePin')
            ->assertHasNoErrors();

        Livewire::test('review-page', ['token' => $review->token])->call('acceptFinding', Finding::query()->sole()->id);

        $mark = Annotation::query()->sole();
        $this->assertSame(Annotation::SEVERITY_NIT, $mark->severity);
        $this->assertSame('Move this below Heading “Plans for every team”.', $mark->body);
        $this->assertSame('#hero > h1', $mark->ask['to']['selector']);
    }

    public function test_add_mark_takes_an_ask_instead_of_words(): void
    {
        [$user, $review] = $this->setUpReview();
        $spot = ['review_id' => $review->public_id, 'screenshot_id' => $review->screenshots()->first()->id, 'x' => 0.2, 'y' => 0.3, 'element' => 2, 'severity' => 'must-fix'];

        // Pointing at itself is no ask, and there's no note to fall back on.
        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, $spot + ['ask' => 'move', 'move_to' => 2, 'move_place' => 'above'])->assertHasErrors();
        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, $spot + ['ask' => 'move', 'move_to' => 1, 'move_place' => 'above'])->assertHasNoErrors();

        $this->assertSame('Move this above Heading “Plans for every team”.', Annotation::query()->sole()->body);
    }

    public function test_the_agent_gets_the_element_with_each_pin_and_slimmer_copies_in_the_buckets(): void
    {
        [$user, $review, $token] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();

        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, [
            'review_id' => $review->public_id,
            'screenshot_id' => $shot->id,
            'x' => 0.15,
            'y' => 0.29,
            'area' => ['x' => 100 / 1200, 'y' => 200 / 800, 'w' => 200 / 1200, 'h' => 60 / 800],
            'element' => 2,
            'severity' => 'must-fix',
            'body' => 'Say what you get.',
        ])->assertHasNoErrors();

        $payload = $this->withToken($token)->getJson('/api/reviews/'.$review->public_id)->json();
        $pin = $payload['work_packets']['pins'][0];

        $this->assertSame('Button “Buy now”', $pin['element']['summary']);
        $this->assertSame('#buy', $pin['element']['selector']);
        $this->assertSame('#2563eb', $pin['element']['styles']['background']);
        $this->assertSame(['x' => 100, 'y' => 200, 'w' => 200, 'h' => 60], $pin['element']['box']);
        $this->assertSame('picked', $pin['element']['via']);

        $bucketed = $payload['work_packets']['must_fix'][0]['element'];
        $this->assertArrayNotHasKey('styles', $bucketed);
        $this->assertArrayNotHasKey('box', $bucketed);
        $this->assertStringContainsString('element.text is the page', $payload['work_packets']['guidance'] ?? $payload['guidance'] ?? json_encode($payload));

        ReviseMyServer::actingAs($user)->tool(LookAtMarksTool::class, ['id' => $review->public_id])
            ->assertSee('On: Button “Buy now” · `#buy`');
    }

    public function test_add_mark_can_stay_free_of_elements(): void
    {
        [$user, $review] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();

        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, [
            'review_id' => $review->public_id,
            'screenshot_id' => $shot->id,
            'x' => 0.2,
            'y' => 0.3,
            'area' => ['x' => 96 / 1200, 'y' => 196 / 800, 'w' => 208 / 1200, 'h' => 68 / 800],
            'snap' => false,
            'severity' => 'nit',
            'body' => 'Free.',
        ])->assertHasNoErrors();

        $this->assertNull(Annotation::query()->firstOrFail()->target);
    }

    public function test_the_inline_review_gets_the_list_and_one_element_through_an_app_only_tool(): void
    {
        [$user, $review] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();

        $meta = app(GetShotElementsTool::class)->toArray()['_meta'] ?? [];
        $this->assertSame(['app'], $meta['ui']['visibility'] ?? null);

        ReviseMyServer::actingAs($user)->tool(GetShotElementsTool::class, ['review_id' => $review->public_id, 'screenshot_id' => $shot->id])
            ->assertStructuredContent(fn ($json) => $json->where('screenshot_id', $shot->id)->where('elements.kinds', ['Box', 'Heading', 'Button'])->etc());

        ReviseMyServer::actingAs($user)->tool(GetShotElementsTool::class, ['review_id' => $review->public_id, 'screenshot_id' => $shot->id, 'element' => 2])
            ->assertStructuredContent(fn ($json) => $json
                ->where('target.kind', 'Button')
                ->where('target.parent', 0)
                ->where('target.rows.0', ['label' => 'Size', 'value' => '200 × 60 px'])
                ->etc());

        ReviseMyServer::actingAs($user)->tool(GetShotElementsTool::class, ['review_id' => $review->public_id, 'screenshot_id' => $shot->id, 'area' => ['x' => 96 / 1200, 'y' => 196 / 800, 'w' => 208 / 1200, 'h' => 68 / 800]])
            ->assertStructuredContent(fn ($json) => $json->where('target.kind', 'Button')->etc());

        // Another workspace sees nothing.
        $other = app(TryTokenService::class)->create()['user'];
        ReviseMyServer::actingAs($other)->tool(GetShotElementsTool::class, ['review_id' => $review->public_id, 'screenshot_id' => $shot->id])
            ->assertHasErrors();
    }

    public function test_add_screenshot_takes_a_dpr_and_a_map(): void
    {
        [$user, $review] = $this->setUpReview(withElements: false);

        ReviseMyServer::actingAs($user)->tool(AddScreenshotTool::class, [
            'id' => $review->public_id,
            'image' => $this->png(1200, 800),
            'dpr' => 1,
            'elements' => $this->elements(),
        ])->assertHasNoErrors()->assertSee('Screenshot added');

        $added = $review->screenshots()->where('sort_order', 1)->firstOrFail();
        $this->assertSame(3, $added->meta['element_count']);
    }

    public function test_the_collector_is_one_source_for_captures_agents_and_the_web(): void
    {
        $collector = CaptureSettleScript::collector();

        $this->assertStringContainsString(CaptureSettleScript::collectorSource(), $collector);
        $this->assertStringContainsString(CaptureSettleScript::collectorSource(), CaptureSettleScript::functionBody(collectElements: true));
        $this->get('/capture/elements.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8')->assertContent($collector);
        ReviseMyServer::resource(ElementCollector::class)->assertSee('version: 2');
    }

    public function test_what_the_capture_found_reaches_the_agent_and_becomes_a_mark_once(): void
    {
        [$user, $review] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();
        $problems = PageProblems::sanitize([
            ['kind' => 'contrast', 'element' => 1, 'detail' => 'Plans for every team', 'ratio' => 2.13, 'need' => 3, 'count' => 4],
            ['kind' => 'script', 'element' => null, 'detail' => 'cart is not defined (shop.js, line 12)'],
            ['kind' => 'names', 'element' => 2, 'names' => ['Add to bag', 'Add to cart']],
            // Not enough to say anything, or not something we know.
            ['kind' => 'names', 'names' => ['Add to bag']],
            ['kind' => 'sideways'],
            ['kind' => 'rude', 'detail' => 'x'],
            'junk',
        ], [0 => 0, 1 => 1, 2 => 2]);
        $this->assertSame(['contrast', 'script', 'names'], array_column($problems, 'kind'));
        $shot->update(['meta' => ['problems' => $problems] + $shot->meta]);

        Livewire::test('review-page', ['token' => $review->token])
            ->assertSee('Found on this page')
            ->assertSee('has 2.1:1 contrast. Aim for 3:1. 4 parts use these colors.')
            ->call('markProblem', $problems[0]['key'])
            ->call('markProblem', $problems[0]['key'])
            ->assertSee('Marked M1')
            ->call('markProblem', null);

        $marks = Annotation::query()->orderBy('number')->get();
        $this->assertSame(['#hero > h1', null, '#buy'], $marks->map(fn (Annotation $mark) => $mark->target['selector'] ?? null)->all());
        $this->assertSame(['must-fix', 'must-fix', 'nit'], $marks->pluck('severity')->all());
        $this->assertTrue($marks[1]->pointing['whole']);

        $payload = $review->fresh()->toAgentPayload()['screenshots'][0];
        $this->assertSame([1, 2, 3], array_column($payload['problems'], 'mark'));
        $this->assertArrayNotHasKey('problems', $payload['meta']);

        ReviseMyServer::actingAs($user)->tool(AddMarkTool::class, [
            'review_id' => $review->public_id, 'screenshot_id' => $shot->id, 'x' => 0.5, 'y' => 0, 'severity' => 'must-fix', 'found' => $problems[0]['key'],
        ])->assertHasErrors();
    }

    public function test_a_guest_does_not_see_what_the_capture_found(): void
    {
        [, $review] = $this->setUpReview();
        $shot = $review->screenshots()->firstOrFail();
        $problems = PageProblems::sanitize([['kind' => 'sideways', 'by' => 40]], []);
        $shot->update(['meta' => ['problems' => $problems] + $shot->meta]);

        Livewire::test('review-page', ['token' => $review->share_token])
            ->assertDontSee('Found on this page')
            ->call('markProblem', $problems[0]['key']);

        $this->assertSame(0, Annotation::query()->count());
    }

    public function test_a_mark_covers_its_part_at_the_sizes_it_is_on(): void
    {
        Storage::fake('public');
        Queue::fake();
        config(['filesystems.revisemy_disk' => 'public', 'revisemy.second_opinion_enabled' => false]);
        $phone = [
            'docWidth' => 400, 'docHeight' => 267, 'viewport' => ['width' => 400, 'height' => 800],
            'elements' => [
                ['selector' => '#hero', 'tag' => 'section', 'kind' => 'Box', 'box' => ['x' => 0, 'y' => 0, 'w' => 400, 'h' => 200], 'parent' => null, 'styles' => []],
                // Somewhere else in the phone's page, saying the same thing.
                ['selector' => '#bar > a', 'tag' => 'a', 'kind' => 'Button', 'text' => 'Buy now', 'box' => ['x' => 20, 'y' => 220, 'w' => 360, 'h' => 40], 'parent' => null, 'styles' => []],
            ],
        ] + $this->elements();
        $try = app(TryTokenService::class)->create();
        $response = $this->withToken($try['token'])->postJson('/api/reviews', [
            'title' => 'Sizes',
            'images' => array_fill(0, 3, $this->png(1200, 800)),
            'image_details' => [
                ['dpr' => 3, 'state' => 'Plans', 'elements' => $phone],
                ['dpr' => 1, 'state' => 'Plans', 'elements' => $this->elements()],
                ['dpr' => 1, 'state' => 'Checkout', 'elements' => $this->elements()],
            ],
        ])->assertCreated();
        [$small, $wide, $other] = $response->json('screenshots');
        $this->assertSame(['1200px', '400px'], $small['sizes']);
        $this->assertArrayNotHasKey('sizes', $other);

        $mark = fn (array $shot, float $x, float $y, array $more) => ReviseMyServer::actingAs($try['user'])->tool(AddMarkTool::class, [
            'review_id' => $response->json('id'), 'screenshot_id' => $shot['id'], 'x' => $x, 'y' => $y, 'severity' => 'must-fix', 'body' => 'Bolder.',
        ] + $more)->assertHasNoErrors();
        $mark($wide, 0.1, 0.3, ['element' => 2]);
        $mark($wide, 0.1, 0.3, ['element' => 2, 'all_sizes' => false]);
        $mark($wide, 0.1, 0.15, ['element' => 1]); // The heading isn't on the phone.
        $mark($small, 0.5, 0.9, ['element' => 1]);
        $mark($small, 0.5, 0.9, ['element' => 1, 'all_sizes' => true]);
        $mark($other, 0.1, 0.3, ['element' => 2]);

        $pins = collect(Review::query()->firstOrFail()->toAgentPayload()['work_packets']['pins'])->sortBy('id')->values();
        $this->assertSame([['1200px', '400px'], ['1200px'], null, ['400px'], ['1200px', '400px'], null], $pins->map(fn (array $pin) => $pin['sizes'] ?? null)->all());
        $this->assertSame($small['id'], $pins[0]['also_at'][0]['screenshot_id']);
        $this->assertEqualsWithDelta(0.05, $pins[0]['also_at'][0]['area']['x'], 0.001);
        $this->assertArrayNotHasKey('also_at', $pins[1]);
        $this->assertStringContainsString('Screen sizes: only 400px', MarkBrief::for(Review::query()->firstOrFail()));
    }

    public function test_a_size_is_called_what_the_picker_calls_it(): void
    {
        $this->assertSame('Desktop', MarkSizes::label(new Screenshot(['meta' => ['viewport' => 'desktop-1280', 'css_width' => 1280]])));
        $this->assertSame('400px', MarkSizes::label(new Screenshot(['meta' => ['css_width' => 400]])));
    }
}
