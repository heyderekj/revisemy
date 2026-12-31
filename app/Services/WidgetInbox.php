<?php

namespace App\Services;

use App\Models\Annotation;
use App\Models\Finding;
use App\Models\Review;
use App\Models\Screenshot;
use App\Models\Widget;
use App\Support\ElementTarget;
use App\Support\MarkPointing;
use App\Support\NormalizedArea;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * Where a site's widget sends what people say. Each note arrives with a
 * picture of what they were looking at, and lands as a guest's suggestion:
 * Like is "Keep this", Don't like is "Must fix". Nobody here is signed in, so
 * nothing counts as a mark or a decision until the owner keeps it.
 *
 * Notes gather in one review until it has five pictures or is decided, then
 * the next one starts another. A review costs what one made from screenshots
 * does, however many notes go in it.
 */
class WidgetInbox
{
    public const LIKE = 'like';

    public const DISLIKE = 'dislike';

    public const MAX_SHOTS = 5;

    public function __construct(protected ReviewService $reviews) {}

    /**
     * @param  array{feeling: string, note?: ?string, name?: ?string, page: string, dpr?: mixed, elements?: mixed, strokes?: mixed}  $data
     */
    public function receive(Widget $widget, UploadedFile $picture, array $data): Finding
    {
        // Two people sending at once would each start a review.
        return Cache::lock('widget-inbox:'.$widget->id, 60)->block(20, function () use ($widget, $picture, $data): Finding {
            $widget->refresh();
            $shot = $this->store($widget, $picture, $data);

            $finding = $shot->findings()->create([
                'source' => Finding::SOURCE_GUEST,
                'author' => ($data['name'] ?? '') ?: null,
                'severity' => $data['feeling'] === self::LIKE ? Annotation::SEVERITY_KEEP : Annotation::SEVERITY_MUST_FIX,
                'body' => ($data['note'] ?? '') ?: ($data['feeling'] === self::LIKE ? 'I like this.' : 'I don’t like this.'),
                'status' => Finding::STATUS_OPEN,
                ...$this->pointing($shot, $data['strokes'] ?? null),
            ]);

            $widget->update(['review_id' => $shot->review_id, 'last_used_at' => now()]);

            return $finding;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function store(Widget $widget, UploadedFile $picture, array $data): Screenshot
    {
        $dpr = is_numeric($data['dpr'] ?? null) ? (float) $data['dpr'] : null;
        $elements = ReviewService::elementsFrom($data['elements'] ?? null);
        $review = $widget->review;

        if ($review && $this->takesMore($review)) {
            $shot = $this->reviews->addScreenshot($review, $picture, $dpr, $elements);
        } else {
            $review = $this->reviews->createFromRequest($widget->workspace, [
                'title' => 'Feedback on '.(preg_replace('/^www\./', '', (string) parse_url($data['page'], PHP_URL_HOST)) ?: 'your site'),
                'context' => 'Sent from the feedback widget on the site.',
                'type' => Review::TYPE_WEBSITE,
                'page_url' => $data['page'],
                'images' => [$picture],
                'image_details' => [['dpr' => $dpr, 'elements' => $elements]],
            ], Review::ORIGIN_WIDGET);
            $shot = $review->screenshots->first();
        }

        $width = $shot->cssSize()['w'];
        $shot->update(['meta' => [
            ...($shot->meta ?? []),
            'page_url' => $data['page'],
            'page_label' => Screenshot::pageLabelFor($data['page']),
            'viewport' => ($width < 600 ? 'phone' : ($width < 1000 ? 'tablet' : 'desktop')).'-'.(int) round($width),
        ]]);

        return $shot;
    }

    protected function takesMore(Review $review): bool
    {
        return $review->isOpenForFeedback()
            && $review->archived_at === null
            && $review->screenshots()->count() < self::MAX_SHOTS
            && ! $review->children()->exists();
    }

    /**
     * What the drawing goes round, as a drawing made on the review would be.
     * With none, the note is about the whole picture.
     *
     * @return array<string, mixed>
     */
    protected function pointing(Screenshot $shot, mixed $raw): array
    {
        $strokes = MarkPointing::strokes(is_string($raw) ? json_decode($raw, true) : $raw);

        if ($strokes === []) {
            return ['pointing' => ['whole' => true]];
        }

        $box = MarkPointing::bounds($strokes);
        // A straight line has no height of its own.
        [$w, $h] = [max($box['w'], NormalizedArea::MIN_MARK_SIDE), max($box['h'], NormalizedArea::MIN_MARK_SIDE)];
        [$x, $y] = [min($box['x'], 1 - $w), min($box['y'], 1 - $h)];
        $area = compact('x', 'y', 'w', 'h');

        return [
            'x' => $x + $w / 2,
            'y' => $y + $h / 2,
            'area' => $area,
            'target' => ElementTarget::resolve($shot, $x + $w / 2, $y + $h / 2, $area),
            'pointing' => array_filter(['strokes' => $strokes, 'parts' => MarkPointing::under($shot, $strokes)]),
        ];
    }
}
