<?php

namespace Tests\Feature;

use App\Models\Annotation;
use App\Models\AnnotationComment;
use App\Models\Review;
use App\Services\MarkLifecycleService;
use App\Support\ReviewFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner and guests see each other's work without a reload, and the marks
 * list reads as a to-do list: what needs you first, settled ones folded.
 */
class ReviewLiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function tinyPngDataUrl(): string
    {
        $png = base64_encode(hex2bin(
            '89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082'
        ));

        return 'data:image/png;base64,'.$png;
    }

    protected function review(int $shots = 1): Review
    {
        Storage::fake('public');
        config([
            'filesystems.revisemy_disk' => 'public',
            'revisemy.second_opinion_enabled' => false,
        ]);

        $token = $this->postJson('/api/try-token')->json('token');
        $id = $this->withToken($token)->postJson('/api/reviews', [
            'title' => 'Live review',
            'images' => array_fill(0, $shots, $this->tinyPngDataUrl()),
        ])->json('id');

        return Review::query()->where('public_id', $id)->firstOrFail();
    }

    protected function mark(Review $review, int $number, string $body, string $status = Annotation::STATUS_OPEN, int $shot = 0): Annotation
    {
        return $review->screenshots()->orderBy('id')->get()[$shot]->annotations()->create([
            'x' => 0.5,
            'y' => 0.5,
            'severity' => 'must-fix',
            'body' => $body,
            'number' => $number,
            'status' => $status,
        ]);
    }

    public function test_a_guest_sees_a_new_owner_mark_on_the_next_poll(): void
    {
        $review = $this->review();
        $guest = Livewire::test('review-page', ['token' => $review->share_token])
            ->assertDontSee('Tighten the hero spacing');

        $this->mark($review, 1, 'Tighten the hero spacing');

        $guest->call('refreshIfChanged')->assertSee('Tighten the hero spacing');
    }

    public function test_the_owner_sees_a_guest_comment_on_the_next_poll(): void
    {
        $review = $this->review();
        $mark = $this->mark($review, 1, 'Fix the CTA');
        $owner = Livewire::test('review-page', ['token' => $review->token])
            ->call('openMark', $mark->id)
            ->assertDontSee('Darker yellow, maybe?');

        app(MarkLifecycleService::class)->addComment($mark, AnnotationComment::AUTHOR_GUEST, 'Darker yellow, maybe?', 'Sam');

        $owner->call('refreshIfChanged')->assertSee('Darker yellow, maybe?');
    }

    public function test_the_board_picks_up_a_new_mark_on_the_next_poll(): void
    {
        $review = $this->review();
        $board = Livewire::test('review-board', ['token' => $review->token])
            ->assertDontSee('Align the footer');

        $this->mark($review, 1, 'Align the footer');

        $board->call('refreshIfChanged')->assertSee('Align the footer');
    }

    public function test_the_fingerprint_holds_still_until_something_changes(): void
    {
        $review = $this->review();
        $mark = $this->mark($review, 1, 'Fix the CTA');
        $before = ReviewFingerprint::for($review);

        $this->assertSame($before, ReviewFingerprint::for($review->fresh()));

        app(MarkLifecycleService::class)->addComment($mark, AnnotationComment::AUTHOR_GUEST, 'Agreed.', 'Sam');
        $afterComment = ReviewFingerprint::for($review);
        $this->assertNotSame($before, $afterComment);

        $mark->delete();
        $this->assertNotSame($afterComment, ReviewFingerprint::for($review));
    }

    public function test_an_unchanged_poll_keeps_the_page_as_it_was(): void
    {
        $review = $this->review();
        $this->mark($review, 1, 'Fix the CTA');
        $page = Livewire::test('review-page', ['token' => $review->share_token]);
        $version = $page->get('liveVersion');

        $page->call('refreshIfChanged')->assertSet('liveVersion', $version);
    }

    public function test_opening_a_mark_opens_its_reply_box_and_it_stays_after_a_reply(): void
    {
        $review = $this->review();
        $mark = $this->mark($review, 1, 'Fix the CTA');

        $page = Livewire::test('review-page', ['token' => $review->share_token])
            ->call('openMark', $mark->id)
            ->assertSet('activeCommentMarkId', $mark->id)
            ->assertSee('data-mark-reply', false)
            ->assertSee('Reply on this mark');

        $page->set('guestName', 'Sam')
            ->set('markCommentBody', 'Agree, make it bolder.')
            ->call('addMarkComment', $mark->id)
            ->assertHasNoErrors()
            ->assertSee('Agree, make it bolder.')
            ->assertSet('activeCommentMarkId', $mark->id)
            ->assertSet('markCommentBody', '');
    }

    public function test_a_mark_link_opens_with_its_reply_box(): void
    {
        $review = $this->review();
        $mark = $this->mark($review, 1, 'Fix the CTA');

        $this->get('/r/'.$review->token.'?mark='.$mark->id)
            ->assertOk()
            ->assertSee('data-mark-reply', false);
    }

    public function test_the_list_puts_fixes_to_check_first_shows_every_shot_and_folds_verified_marks(): void
    {
        $review = $this->review(shots: 2);
        $this->mark($review, 1, 'Open on desktop');
        $this->mark($review, 2, 'Verified already', Annotation::STATUS_VERIFIED);
        $this->mark($review, 3, 'Agent fixed this', Annotation::STATUS_RESOLVED);
        $this->mark($review, 1, 'Open on the second shot', shot: 1);

        $page = Livewire::test('review-page', ['token' => $review->token]);

        // The list covers both shots while the first is showing.
        $page->assertSet('activeScreenshotIndex', 0)
            ->assertSeeInOrder(['Agent fixed this', 'Ready to check', 'Open on desktop', 'Open on the second shot', 'Done', 'Verified already']);
    }
}
