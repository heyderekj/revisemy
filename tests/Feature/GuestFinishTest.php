<?php

namespace Tests\Feature;

use App\Models\Finding;
use App\Models\Review;
use App\Services\ReviewService;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A guest says they've looked it over, and the owner sees who finished and
 * how many suggestions they left.
 */
class GuestFinishTest extends TestCase
{
    use RefreshDatabase;

    protected function review(): Review
    {
        Storage::fake('public');
        config([
            'filesystems.revisemy_disk' => 'public',
            'revisemy.second_opinion_enabled' => false,
        ]);

        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagepng($image);
        $png = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());

        $try = app(TryTokenService::class)->create();

        return app(ReviewService::class)->create($try['workspace'], 'Pricing page', null, [$png]);
    }

    public function test_a_guest_finishes_and_the_owner_sees_it(): void
    {
        $review = $this->review();
        $review->screenshots()->firstOrFail()->findings()->create([
            'source' => Finding::SOURCE_GUEST, 'author' => 'Alex', 'severity' => 'must-fix', 'body' => 'Use a shorter label.', 'x' => 0.5, 'y' => 0.5,
        ]);

        Livewire::test('review-page', ['token' => $review->share_token])
            ->assertSee('You’re invited to give feedback.')
            ->set('guestName', 'Alex')
            ->call('finishGuestPass')
            ->assertHasNoErrors()
            ->assertSet('guestFinished', true)
            ->assertSee('Thanks, Alex');

        $finishes = $review->fresh()->guest_finishes;
        $this->assertCount(1, $finishes);
        $this->assertSame('Alex', $finishes[0]['name']);
        $this->assertSame(1, $finishes[0]['suggestions']);

        Livewire::test('review-page', ['token' => $review->token])
            ->assertSee('is done')
            ->assertSee('1 suggestion');
    }

    public function test_finishing_needs_a_name_and_a_second_finish_replaces_the_first(): void
    {
        $review = $this->review();

        Livewire::test('review-page', ['token' => $review->share_token])
            ->call('finishGuestPass')
            ->assertHasErrors('guestName');

        $guest = Livewire::test('review-page', ['token' => $review->share_token])->set('guestName', 'Alex');
        $guest->call('finishGuestPass');
        $guest->call('finishGuestPass');

        $this->assertCount(1, $review->fresh()->guest_finishes);
    }

    public function test_the_owner_cannot_finish_as_a_guest(): void
    {
        $review = $this->review();

        Livewire::test('review-page', ['token' => $review->token])
            ->set('guestName', 'Alex')
            ->call('finishGuestPass')
            ->assertStatus(404);
    }
}
