<?php

namespace App\Support;

use App\Models\Review;
use Illuminate\Support\Facades\DB;

/**
 * A cheap summary of everything a review page shows that someone else can
 * change: the review itself, its shots, marks, comments and reactions,
 * hints and guest suggestions, and the passes either side of it.
 *
 * The review page and the board poll it every few seconds and only reload
 * when it moves, so an owner's new mark or a guest's comment reaches every
 * open copy within seconds, even where realtime (Reverb) isn't configured,
 * without re-rendering the whole review on every tick.
 */
class ReviewFingerprint
{
    public static function for(Review $review): string
    {
        // This pass, and the one it built on: its marks show on this pass too.
        $reviewIds = array_values(array_filter([$review->id, $review->parent_id]));
        $in = implode(',', array_fill(0, count($reviewIds), '?'));

        $shots = "select id from screenshots where review_id in ({$in})";
        $marks = "select id from annotations where screenshot_id in ({$shots})";

        $row = DB::query()->selectRaw(
            '(select max(updated_at) from reviews where id in ('.$in.') or parent_id = ?) as reviews_at,'
            .' (select count(*) from reviews where parent_id = ?) as children,'
            .' (select count(*) from screenshots where review_id in ('.$in.')) as shots,'
            .' (select max(updated_at) from screenshots where review_id in ('.$in.')) as shots_at,'
            .' (select count(*) from annotations where screenshot_id in ('.$shots.')) as marks,'
            .' (select max(updated_at) from annotations where screenshot_id in ('.$shots.')) as marks_at,'
            .' (select count(*) from annotation_comments where annotation_id in ('.$marks.')) as comments,'
            .' (select max(updated_at) from annotation_comments where annotation_id in ('.$marks.')) as comments_at,'
            .' (select count(*) from findings where screenshot_id in ('.$shots.')) as findings,'
            .' (select max(updated_at) from findings where screenshot_id in ('.$shots.')) as findings_at',
            [
                ...$reviewIds, $review->id,
                $review->id,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
                ...$reviewIds,
            ],
        )->first();

        return md5(json_encode((array) $row));
    }
}
