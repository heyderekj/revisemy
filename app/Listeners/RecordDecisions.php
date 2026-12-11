<?php

namespace App\Listeners;

use App\Events\MarkUpdated;
use App\Events\ReviewDecided;
use App\Services\DecisionRecorder;

/**
 * Keeps the project's decision record in step with the review: marks kept,
 * questions answered and passes approved become decisions, and undoing one
 * retires it.
 */
class RecordDecisions
{
    public function __construct(protected DecisionRecorder $recorder) {}

    public function handle(MarkUpdated $event): void
    {
        rescue(fn () => $this->recorder->recordMark($event->annotation), report: true);
    }

    public function handleReviewDecided(ReviewDecided $event): void
    {
        rescue(fn () => $this->recorder->recordReview($event->review), report: true);
    }
}
