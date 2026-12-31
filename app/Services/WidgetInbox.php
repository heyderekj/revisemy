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
 * the Like pen is "Keep this", the Don't like pen is "Must fix". Someone who
 * used both leaves one of each under the same words, so the owner can keep
 * them apart. Nobody here is signed in, so nothing counts as a mark or a
 * decision until the owner keeps it.
 *
 * Notes gather in one review until it has five pictures or is decided, then
 * the next one starts another. A review costs what one made from screenshots
 * does, however many notes go in it.
 */
class WidgetInbox
{
    public const MAX_SHOTS = 5;

    public function __construct(protected ReviewService $reviews) {}

    /**
     * `strokes` are the lines each pen drew, as JSON: {"like": [...], "dislike": [...]}.
     *
     * @param  array{feeling?: ?string, note?: ?string, name?: ?string, page: string, dpr?: mixed, elements?: mixed, strokes?: mixed}  $data
     * @return list<Finding>
     */
    public function receive(Widget $widget, UploadedFile $picture, array $data): array
    {
        // Two people sending at once would each start a review.
        return Cache::lock('widget-inbox:'.$widget->id, 60)->block(20, function () use ($widget, $picture, $data): array {
            $widget->refresh();
            $shot = $this->store($widget, $picture, $data);

            $raw = json_decode((string) ($data['strokes'] ?? ''), true);
            $drawn = array_filter([
                Annotation::PEN_LIKE => MarkPointing::strokes($raw[Annotation::PEN_LIKE] ?? null),
                Annotation::PEN_DISLIKE => MarkPointing::strokes($raw[Annotation::PEN_DISLIKE] ?? null),
            ]) ?: [($data['feeling'] ?? '') => []];

            $findings = [];

            foreach ($drawn as $pen => $strokes) {
                $findings[] = $shot->findings()->create([
                    'source' => Finding::SOURCE_GUEST,
                    'author' => ($data['name'] ?? '') ?: null,
                    'severity' => match ($pen) {
                        Annotation::PEN_LIKE => Annotation::SEVERITY_KEEP,
                        Annotation::PEN_DISLIKE => Annotation::SEVERITY_MUST_FIX,
                        default => Finding::SEVERITY_SUGGESTION,
                    },
                    'body' => ($data['note'] ?? '') ?: ($pen === Annotation::PEN_LIKE ? 'I like this.' : 'I don’t like this.'),
                    'status' => Finding::STATUS_OPEN,
                    ...$this->pointing($shot, $strokes, $pen),
                ]);
            }

            $widget->update(['review_id' => $shot->review_id, 'last_used_at' => now()]);

            return $findings;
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
     * @param  list<list<array{0: float, 1: float}>>  $strokes
     * @return array<string, mixed>
     */
    protected function pointing(Screenshot $shot, array $strokes, string $pen): array
    {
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
            'pointing' => array_filter(['strokes' => $strokes, 'pen' => $pen, 'parts' => MarkPointing::under($shot, $strokes)]),
        ];
    }
}
