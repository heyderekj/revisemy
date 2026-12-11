<?php

namespace App\Services;

use App\Models\Annotation;
use App\Models\Decision;
use App\Models\Finding;
use App\Models\Project;
use App\Models\Review;
use Illuminate\Support\Str;

/**
 * Writes a project's decision record from what people do on a review: a mark
 * kept, a question answered, a pass approved. Undoing the act (reopening,
 * clearing an answer, taking back an approval) retires the decision rather
 * than deleting it, so the history stays readable.
 */
class DecisionRecorder
{
    public function recordMark(Annotation $annotation): void
    {
        // Keeps and answers are decisions as they stand; any other mark
        // becomes one once a person verifies its fix.
        $kind = match ($annotation->severity) {
            Annotation::SEVERITY_KEEP => Decision::KIND_KEEP,
            Annotation::SEVERITY_QUESTION => Decision::KIND_ANSWER,
            default => Decision::KIND_FIXED,
        };

        if ($kind === Decision::KIND_FIXED && $annotation->status !== Annotation::STATUS_VERIFIED
            && ! Decision::query()->where('annotation_id', $annotation->id)->where('kind', $kind)->whereNull('retired_at')->exists()) {
            return;
        }

        $annotation->loadMissing('screenshot.review');
        $review = $annotation->screenshot?->review;

        if (! $review || $review->project_id === null || ! $this->byPerson($annotation)) {
            return;
        }

        $existing = Decision::query()
            ->where('annotation_id', $annotation->id)
            ->where('kind', $kind)
            ->latest('id')
            ->first();

        // A keep holds until someone reopens it; an answer, while it is set.
        $holds = match ($kind) {
            Decision::KIND_KEEP => $annotation->status !== Annotation::STATUS_OPEN,
            Decision::KIND_ANSWER => trim((string) $annotation->question_answer) !== '',
            default => $annotation->status === Annotation::STATUS_VERIFIED,
        };

        if (! $holds) {
            if ($existing && $existing->retired_at === null) {
                $existing->update(['retired_at' => now()]);
            }

            return;
        }

        $fields = match ($kind) {
            Decision::KIND_KEEP => ['text' => $this->clip($annotation->body) ?: 'Keep this as it is.', 'detail' => null],
            Decision::KIND_ANSWER => ['text' => $this->clip($annotation->question_answer), 'detail' => $this->clip($annotation->body)],
            default => ['text' => $this->clip($annotation->body) ?: 'A marked problem, fixed.', 'detail' => $this->clip($annotation->resolution_note) ?: null],
        };

        $fields += [
            'project_id' => $review->project_id,
            'review_id' => $review->id,
            'page' => $this->pageOf($annotation, $review),
            'pass' => $review->pass,
            'decided_by' => $this->authorOf($annotation),
            'retired_at' => null,
        ];

        if ($existing) {
            $changed = $existing->text !== $fields['text'] || $existing->retired_at !== null;
            $existing->update($fields + ($changed ? ['decided_at' => now()] : []));

            return;
        }

        Decision::create($fields + [
            'annotation_id' => $annotation->id,
            'kind' => $kind,
            'decided_at' => now(),
        ]);
    }

    public function recordReview(Review $review): void
    {
        if ($review->project_id === null) {
            return;
        }

        $existing = Decision::query()
            ->where('review_id', $review->id)
            ->where('kind', Decision::KIND_APPROVAL)
            ->latest('id')
            ->first();

        if ($review->status !== Review::STATUS_APPROVED) {
            if ($existing && $existing->retired_at === null) {
                $existing->update(['retired_at' => now()]);
            }

            return;
        }

        $fields = [
            'project_id' => $review->project_id,
            'text' => 'Approved '.($review->pass > 1 ? 'pass '.$review->pass.' of ' : '').Str::limit((string) $review->title, 120),
            'detail' => $this->clip($review->decision_note),
            'page' => $this->pathOf($review->page_url),
            'pass' => $review->pass,
            // Only the owner link can decide a pass.
            'decided_by' => 'Owner',
            'decided_at' => $review->decision_at ?? now(),
            'retired_at' => null,
        ];

        $existing
            ? $existing->update($fields)
            : Decision::create($fields + ['review_id' => $review->id, 'kind' => Decision::KIND_APPROVAL]);
    }

    /**
     * A rule a person writes down for the project, such as "Buttons are
     * always sentence case". It holds for every pass until retired.
     */
    public function addRule(Project $project, string $text, ?Review $review = null, ?string $by = 'Owner'): ?Decision
    {
        $text = $this->clip($text);

        if ($text === '') {
            return null;
        }

        return Decision::create([
            'project_id' => $project->id,
            'review_id' => $review?->id,
            'kind' => Decision::KIND_RULE,
            'text' => $text,
            'pass' => $review?->pass,
            'decided_by' => $by,
            'decided_at' => now(),
        ]);
    }

    /** Take a decision out of force. It stays in the record as retired. */
    public function retire(Project $project, int $decisionId): bool
    {
        return Decision::query()
            ->where('project_id', $project->id)
            ->whereKey($decisionId)
            ->whereNull('retired_at')
            ->update(['retired_at' => now()]) > 0;
    }

    /** Only people decide: marks from a checklist, a vision pass or an agent do not count. */
    protected function byPerson(Annotation $annotation): bool
    {
        return in_array($annotation->source, [Annotation::SOURCE_HUMAN, Annotation::SOURCE_GUEST], true);
    }

    protected function authorOf(Annotation $annotation): ?string
    {
        if ($annotation->promoted_from_finding_id !== null) {
            $author = Finding::query()->whereKey($annotation->promoted_from_finding_id)->value('author');

            if (is_string($author) && trim($author) !== '') {
                return Str::limit(trim($author), 80, '');
            }

            return 'Guest';
        }

        return $annotation->source === Annotation::SOURCE_GUEST ? 'Guest' : 'Owner';
    }

    protected function pageOf(Annotation $annotation, Review $review): ?string
    {
        $url = $annotation->screenshot?->meta['page_url'] ?? null;

        return $this->pathOf(is_string($url) ? $url : $review->page_url);
    }

    protected function pathOf(?string $url): ?string
    {
        return ProjectService::pagePath($url);
    }

    protected function clip(?string $text): string
    {
        return Str::limit(trim((string) $text), 500);
    }
}
