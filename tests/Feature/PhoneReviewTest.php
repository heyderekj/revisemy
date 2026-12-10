<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Services\ReviewService;
use App\Services\TryTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A review opened on a phone starts on the phone-sized capture, when the
 * review has one, rather than a desktop page shrunk to fit.
 */
class PhoneReviewTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1';

    protected function pngDataUrl(): string
    {
        $image = imagecreatetruecolor(400, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    protected function capturedReview(): Review
    {
        Storage::fake('public');
        config([
            'filesystems.revisemy_disk' => 'public',
            'revisemy.second_opinion_enabled' => false,
        ]);

        $try = app(TryTokenService::class)->create();
        $review = app(ReviewService::class)->create($try['workspace'], 'Pricing page', null, [$this->pngDataUrl(), $this->pngDataUrl(), $this->pngDataUrl()]);

        foreach ($review->screenshots()->get()->values() as $i => $shot) {
            $shot->update(['meta' => array_merge($shot->meta ?? [], ['viewport' => ['desktop', 'mobile', 'tablet'][$i]])]);
        }

        return $review->fresh();
    }

    public function test_a_phone_opens_on_the_mobile_capture(): void
    {
        $review = $this->capturedReview();

        $this->withHeader('User-Agent', self::IPHONE)
            ->get(route('reviews.show', $review->token))
            ->assertOk()
            ->assertSee('alt="Screenshot 2"', false);
    }

    public function test_a_desktop_browser_opens_on_the_first_capture(): void
    {
        $review = $this->capturedReview();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15')
            ->get(route('reviews.show', $review->token))
            ->assertOk()
            ->assertSee('alt="Screenshot 1"', false);
    }
}
