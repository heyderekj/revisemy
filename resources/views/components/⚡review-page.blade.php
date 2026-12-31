<?php

use App\Livewire\Concerns\ChangesReviewStatus;
use App\Livewire\Concerns\FindsReviewMarks;
use App\Models\Annotation;
use App\Models\AnnotationComment;
use App\Models\Finding;
use App\Models\Review;
use App\Models\Screenshot;
use App\Services\DecisionRecorder;
use App\Services\MarkLifecycleService;
use App\Services\ProjectService;
use App\Services\ReviewService;
use App\Services\SecondOpinionService;
use App\Support\ElementTarget;
use App\Support\FeedbackText;
use App\Support\MarkAsk;
use App\Support\MarkPointing;
use App\Support\MarkSizes;
use App\Support\MarkBrief;
use App\Support\NormalizedArea;
use App\Support\PageProblems;
use App\Support\ReviewFingerprint;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    use ChangesReviewStatus, FindsReviewMarks;

    #[Locked]
    public string $token;

    #[Locked]
    public string $mode = 'owner';

    public Review $review;

    public string $guestName = '';

    public int $activeScreenshotIndex = 0;

    public string $draftBody = '';

    #[Locked]
    public array $draftBodyReferences = [];

    public string $draftSeverity = Annotation::SEVERITY_MUST_FIX;

    /** What the note asks for in one press (MarkAsk), or null. */
    public ?string $draftAsk = null;

    /** How big the part should be, in percent of now, once it's been pulled. */
    public ?int $draftScale = null;

    /** @var array<string, mixed>|null Moving or matching (MarkAsk), once the other part's been pointed at. */
    #[Locked]
    public ?array $pendingMove = null;

    /** @var array<string, mixed>|null Several parts, or a drawing (MarkPointing). */
    #[Locked]
    public ?array $pendingPointing = null;

    /** Whether the note covers its part at every size, once there's a choice (MarkSizes). */
    public bool $draftAllSizes = true;

    /** @var list<array<string, mixed>> Where the pending part is on the page's other sizes. */
    #[Locked]
    public array $pendingElsewhere = [];

    public ?float $pendingX = null;

    public ?float $pendingY = null;

    public ?float $pendingW = null;

    public ?float $pendingH = null;

    /**
     * The element the pending mark is on, resolved here from the shot's
     * element map, never taken from the browser.
     */
    #[Locked]
    public ?array $pendingTarget = null;

    #[Locked]
    public ?array $pendingPdfAnchor = null;

    /** The element around the pending one, for "Wider". */
    #[Locked]
    public ?int $pendingParent = null;

    public string $decisionNote = '';

    public string $contextDraft = '';

    public bool $editingContext = false;

    public string $titleDraft = '';

    public bool $editingTitle = false;

    /** Which hints show: all, one second-opinion category, or guest suggestions. */
    public string $hintFilter = 'all';


    public string $markCommentBody = '';

    #[Locked]
    public array $markCommentBodyReferences = [];

    public ?int $activeCommentMarkId = null;

    /** The mark opened in the popover (sheet on phones). In the URL, so a link can open one. */
    #[Url(as: 'mark', history: false)]
    public ?int $openMarkId = null;

    /**
     * The last thing that can be taken back, for the toast's Undo: Koati's
     * way of deleting without asking first. Locked, so the browser can't
     * write its own.
     *
     * @var array{kind: string, at: int, mark?: array<string, mixed>, comments?: list<array<string, mixed>>, findings?: list<int>, pins?: list<int>}|null
     */
    #[Locked]
    public ?array $undoable = null;

    public string $questionAnswerDraft = '';

    public ?int $answeringMarkId = null;

    public string $shareExpiryDate = '';

    public string $feedbackAudience = 'person';

    public string $feedbackName = '';

    public string $feedbackGroupNames = '';

    public string $feedbackQuestion = '';

    #[Locked]
    public ?int $feedbackMarkId = null;

    #[Locked]
    public bool $showFeedbackRequests = false;

    #[Locked]
    public ?int $createdFeedbackId = null;

    /** What the review looked like at the last load (ReviewFingerprint), so a poll can skip an unchanged one. */
    #[Locked]
    public string $liveVersion = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->loadReview();

        // A phone opens on the phone-sized capture, when there is one, rather
        // than a desktop page shrunk to fit. A ?mark= link keeps its own shot.
        if ($this->openMarkId === null && $this->activeScreenshotIndex === 0 && $this->requestIsFromPhone()) {
            $phone = $this->review->screenshots->values()
                ->search(fn (Screenshot $shot) => strtok((string) ($shot->meta['viewport'] ?? ''), '-') === 'mobile');

            if ($phone !== false) {
                $this->activeScreenshotIndex = $phone;
            }
        }

        // A ?mark= link opens the mark with its reply box, as a click does.
        if ($this->openMarkId !== null && $this->review->allowsComments() && ($this->isOwner() || $this->review->allowsGuestAccess())) {
            $this->activeCommentMarkId = $this->openMarkId;
        }

        if ($this->isOwner() && request()->boolean('feedback')) {
            $this->showFeedbackRequests = true;
            $this->feedbackMarkId = $this->openMarkId;
        }
    }

    /** Client hints where the browser sends them, else the user agent's own word for a phone. */
    protected function requestIsFromPhone(): bool
    {
        if (request()->header('Sec-CH-UA-Mobile') === '?1') {
            return true;
        }

        return (bool) preg_match('/iPhone|iPod|Android.+Mobile|Windows Phone|Mobile Safari/i', (string) request()->userAgent());
    }

    public function hydrate(): void
    {
        if ($this->mode === 'guest') {
            abort_unless(hash_equals((string) $this->review->share_token, $this->token), 404);
        }
    }

    public function loadReview(): void
    {
        $review = Review::query()
            ->where(fn ($q) => $q->where('token', $this->token)->orWhere('share_token', $this->token))
            ->with(['screenshots.annotations.comments', 'screenshots.annotations.afterScreenshot', 'screenshots.annotations.example', 'screenshots.annotations.events.afterScreenshot', 'screenshots.findings.example'])
            ->firstOrFail();

        $this->mode = hash_equals((string) $review->token, $this->token) ? 'owner' : 'guest';
        abort_if($this->mode === 'guest' && ! hash_equals((string) $review->share_token, $this->token), 404);

        // The previous-pass strip and the pass ledger are owner-only, and this
        // runs on a 3s poll — so guests and first passes never pay for the
        // parent's screenshots, annotations, and comment threads.
        if ($this->mode === 'owner' && $review->parent_id !== null) {
            $review->load([
                'parent.screenshots.annotations.comments',
                'parent.screenshots.annotations.afterScreenshot',
                'parent.screenshots.annotations.example',
                'parent.screenshots.annotations.events.afterScreenshot',
            ]);
        }

        $this->review = $review;
        $this->liveVersion = ReviewFingerprint::for($review);

        if ($this->mode === 'guest' && ! $review->allowsGuestAccess()) {
            $this->titleDraft = '';
            $this->contextDraft = '';

            return;
        }

        if (! $this->editingContext) {
            $this->contextDraft = (string) ($review->context ?? '');
        }

        if (! $this->editingTitle) {
            $this->titleDraft = (string) $review->title;
        }

        $this->syncHintFilter();

        if ($this->openMarkId !== null) {
            $index = $this->shotIndexForMark($this->openMarkId);

            if ($index === null) {
                $this->openMarkId = null;
            } elseif ($this->pendingX === null && $index !== $this->activeScreenshotIndex) {
                // Opened from a link: show the shot it sits on.
                $this->activeScreenshotIndex = $index;
            }
        }
    }

    /**
     * The poll: a few cheap counts, and a reload only when someone changed
     * something. Owner and guests see each other's marks, comments and
     * suggestions within seconds, with or without realtime configured.
     */
    public function refreshIfChanged(): void
    {
        if (ReviewFingerprint::for($this->review) === $this->liveVersion) {
            $this->skipRender();

            return;
        }

        $this->loadReview();
    }

    /** Which of this pass's shots holds the mark, or null when it isn't on this pass. */
    protected function shotIndexForMark(int $annotationId): ?int
    {
        foreach ($this->review->screenshots->values() as $index => $shot) {
            if ($shot->annotations->contains('id', $annotationId)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Open a mark beside where it sits on the shot. Marks from the pass this
     * one built on aren't on this canvas, so they stay in the list.
     */
    public function openMark(int $annotationId): void
    {
        $index = $this->shotIndexForMark($annotationId);

        if ($index === null) {
            return;
        }

        if ($this->pendingX !== null) {
            $this->cancelPin();
        }

        if ($this->openMarkId !== $annotationId) {
            $this->cancelMarkComment();
            $this->cancelAnswerQuestion();
        }

        $this->activeScreenshotIndex = $index;
        $this->openMarkId = $annotationId;

        // The reply box is part of an open mark, ready to type in.
        if ($this->review->allowsComments() && ($this->isOwner() || $this->review->allowsGuestAccess())) {
            $this->activeCommentMarkId = $annotationId;
        }
    }

    public function closeMark(): void
    {
        if ($this->openMarkId !== null && ($this->activeCommentMarkId === $this->openMarkId || $this->answeringMarkId === $this->openMarkId)) {
            $this->cancelMarkComment();
            $this->cancelAnswerQuestion();
        }

        $this->openMarkId = null;
    }

    /** The open mark, with the shot it sits on, or null. */
    public function openedMark(): ?Annotation
    {
        if ($this->openMarkId === null) {
            return null;
        }

        foreach ($this->review->screenshots as $shot) {
            $mark = $shot->annotations->firstWhere('id', $this->openMarkId);

            if ($mark) {
                // A copy with a bare shot, so the loaded review never points back at itself.
                return (clone $mark)->setRelation('screenshot', $shot->withoutRelations());
            }
        }

        return null;
    }

    public function isOwner(): bool
    {
        return $this->mode === 'owner';
    }

    protected function managesReview(): bool
    {
        return $this->isOwner();
    }

    protected function reloadReview(): void
    {
        $this->loadReview();
    }

    /** This browser connected the workspace behind the review, so it can jump to the rest. */
    public function canListReviews(): bool
    {
        return $this->isOwner() && auth('web')->user()?->workspace_id === $this->review->workspace_id;
    }

    public function showDecisionNote(): bool
    {
        return $this->review->isOpenForFeedback() && $this->isOwner();
    }

    public function showDecisionCallout(): bool
    {
        return (bool) $this->review->decision_note && ! $this->showDecisionNote();
    }

    public function showStatusCallout(): bool
    {
        return $this->isOwner() && in_array($this->review->effectiveStatus(), ['changes_requested', 'approved'], true);
    }

    public function selectScreenshot(int $index): void
    {
        if (! $this->review->screenshots->values()->has($index) || $this->activeScreenshotIndex === $index) {
            return;
        }

        $this->activeScreenshotIndex = $index;
        $this->hintFilter = 'all';
        $this->openMarkId = null;
        $this->cancelPin();
    }

    public function setHintFilter(string $filter): void
    {
        $allowed = ['all', 'guest', Finding::SEVERITY_SUGGESTION, Finding::SEVERITY_A11Y, Finding::SEVERITY_POLISH];

        if (in_array($filter, $allowed, true)) {
            $this->hintFilter = $filter;
        }
    }

    /** Back to All when the chosen kind has no open hints left. */
    protected function syncHintFilter(): void
    {
        if ($this->hintFilter !== 'all' && $this->visibleHints()->isEmpty()) {
            $this->hintFilter = 'all';
        }
    }

    /**
     * Open hints on this shot, guests first (a person asked) then the second
     * opinion, narrowed by the filter. Second opinion is the owner's alone.
     *
     * @return \Illuminate\Support\Collection<int, Finding>
     */
    public function visibleHints()
    {
        $hints = $this->isOwner()
            ? $this->openGuestSuggestions->concat($this->openSecondOpinion)
            : $this->openGuestSuggestions;

        return match ($this->hintFilter) {
            'all' => $hints->values(),
            'guest' => $hints->filter(fn (Finding $f) => $f->isGuest())->values(),
            default => $hints->filter(fn (Finding $f) => ! $f->isGuest() && $f->severity === $this->hintFilter)->values(),
        };
    }

    public function visionEnabled(): bool
    {
        return app(SecondOpinionService::class)->visionEnabled();
    }

    /**
     * Open the composer on a point or a box. $element is the element the
     * person clicked (its index in the shot's element map); the mark snaps
     * to its box. A drawn box is matched to the element it covers while
     * $snap is on. A spot is just a spot.
     */
    public function startPin(float $x, float $y, ?float $w = null, ?float $h = null, ?int $element = null, bool $snap = true): bool
    {
        if ($this->mode === 'guest' && ! $this->review->allowsGuestAccess()) {
            return false;
        }

        if (! $this->review->isOpenForFeedback() || $this->activeScreenshot()?->captureFailed()) {
            return false;
        }

        $this->openMarkId = null;

        $x = max(0, min(1, $x));
        $y = max(0, min(1, $y));
        $w = $w !== null ? max(0, min(1 - $x, $w)) : null;
        $h = $h !== null ? max(0, min(1 - $y, $h)) : null;

        $hasRegion = $w !== null && $h !== null && $w >= NormalizedArea::MIN_MARK_SIDE && $h >= NormalizedArea::MIN_MARK_SIDE;

        $this->pendingX = $hasRegion ? $x + ($w / 2) : $x;
        $this->pendingY = $hasRegion ? $y + ($h / 2) : $y;
        $this->pendingW = $hasRegion ? $w : null;
        $this->pendingH = $hasRegion ? $h : null;
        $this->pendingTarget = null;
        $this->pendingElsewhere = [];
        $this->pendingPdfAnchor = null;

        if (($element !== null || ($hasRegion && $snap)) && $screenshot = $this->activeScreenshot()) {
            $area = $hasRegion ? ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] : null;
            $this->targetPending(ElementTarget::resolve($screenshot, $this->pendingX, $this->pendingY, $area, $element), $screenshot);
        }

        $this->draftBody = '';
        $this->draftBodyReferences = [];
        $this->draftSeverity = Annotation::SEVERITY_MUST_FIX;
        $this->clearAsk();
        $this->pendingPointing = null;

        return true;
    }

    protected function clearAsk(): void
    {
        $this->draftAsk = null;
        $this->draftScale = null;
        $this->pendingMove = null;
    }

    /**
     * Several: open the note on more than one part, in the order they were
     * clicked. The mark sits on the first.
     */
    public function startParts(array $elements): void
    {
        $shot = $this->activeScreenshot();
        $elements = array_values(array_filter($elements, 'is_int'));

        if (! $shot || $elements === [] || ($map = $shot->hasElementTargets() ? $shot->elementMap() : null) === null || ! isset($map['elements'][$elements[0]])) {
            return;
        }

        $box = ElementTarget::area($map['elements'][$elements[0]], $shot->cssSize());
        $opened = $this->startPin($box['x'], $box['y'], $box['w'], $box['h'], $elements[0]);

        if ($opened && $parts = MarkPointing::parts($shot, $elements)) {
            $this->pendingPointing = ['parts' => $parts];
            $this->pendingParent = null;
        }
    }

    /**
     * Draw: open the note on lines the person drew. The mark is the box
     * around them, on whatever they go over.
     */
    public function startDrawing(array $strokes): void
    {
        $shot = $this->activeScreenshot();
        $strokes = MarkPointing::strokes($strokes);

        if (! $shot || $strokes === []) {
            return;
        }

        $box = MarkPointing::bounds($strokes);
        // A straight line has no height of its own.
        [$w, $h] = [max($box['w'], 0.004), max($box['h'], 0.004)];

        if ($this->startPin(min($box['x'], 1 - $w), min($box['y'], 1 - $h), $w, $h, snap: false)) {
            $this->pendingPointing = array_filter(['strokes' => $strokes, 'parts' => MarkPointing::under($shot, $strokes)]);
        }
    }

    /**
     * Open the note on the words from one to another, by their places in the
     * shot's element map: [line, word, line, word].
     */
    public function startWords(array $at): void
    {
        $words = MarkPointing::words($this->activeScreenshot(), $at);

        if ($words === null) {
            return;
        }

        $box = MarkPointing::around($words['rects']);

        if ($this->startPin($box['x'], $box['y'], $box['w'], $box['h'], snap: false)) {
            $this->pendingTarget = $words['target'];
            $this->findElsewhere();
            $this->pendingPointing = ['words' => Arr::only($words, ['quote', 'rects'])];
        }
    }

    /** Open a note on the whole page: it has no box, only the shot it's about. */
    public function startWholePage(): void
    {
        if ($this->startPin(0.5, 0)) {
            $this->pendingPointing = ['whole' => true];
        }
    }

    /** @return list<array<string, mixed>> the parts of a mark on several */
    protected function pendingParts(): array
    {
        return isset($this->pendingPointing['strokes']) ? [] : ($this->pendingPointing['parts'] ?? []);
    }

    /**
     * Point at the other part: the pending mark's part moves to this place by
     * it, or without a place, should look like it.
     */
    public function placePendingMove(int $element, ?string $place = null): bool
    {
        if ($this->pendingX === null || (! $this->isOwner() && ! $this->review->allowsGuestAccess())) {
            return false;
        }

        $move = MarkAsk::make($place === null ? MarkAsk::MATCH : MarkAsk::MOVE, $this->activeScreenshot(), $element, $place, $this->pendingTarget);

        if ($move === null) {
            return false;
        }

        $this->pendingMove = $move;
        $this->draftAsk = $move['do'];

        return true;
    }

    /** @return array<string, mixed>|null */
    protected function pendingAsk(): ?array
    {
        return match (true) {
            $this->draftSeverity === Annotation::SEVERITY_KEEP => null,
            in_array($this->draftAsk, [MarkAsk::MOVE, MarkAsk::MATCH], true) => ($this->pendingMove['do'] ?? null) === $this->draftAsk ? $this->pendingMove : null,
            default => MarkAsk::make($this->draftAsk, scale: $this->draftScale, several: $this->pendingParts() !== []),
        };
    }

    /**
     * Step the pending mark out to the element around the one it's on.
     */
    public function widenPendingElement(): void
    {
        $screenshot = $this->activeScreenshot();
        $parent = $this->pendingParent;
        $map = $screenshot?->elementMap();

        if (! $screenshot || $parent === null || $map === null || ! isset($map['elements'][$parent])) {
            return;
        }

        $box = ElementTarget::area(['box' => $map['elements'][$parent]['box']], $screenshot->cssSize());
        $this->targetPending(ElementTarget::fromMap($map, $screenshot->cssSize(), $box['x'] + $box['w'] / 2, $box['y'] + $box['h'] / 2, null, $parent), $screenshot);

        // The bigger part may hold the one it was pointed at.
        if ($this->pendingMove !== null) {
            $this->clearAsk();
        }
    }

    public function startPdfPin(int $shotId, string $kind, string $quote, array $rects): void
    {
        $shot = $this->activeScreenshot();
        if (! $shot?->isPdfPage() || $shot->id !== $shotId || ! $this->review->isOpenForFeedback()
            || (! $this->isOwner() && ! $this->review->allowsGuestAccess())
            || ! in_array($kind, ['comment', 'highlight', 'strikeout'], true)) {
            return;
        }

        $quote = mb_substr(trim($quote), 0, 2000);
        $boxes = [];
        foreach (array_slice($rects, 0, 60) as $rect) {
            if (! is_array($rect) || count(array_filter(array_intersect_key($rect, array_flip(['x', 'y', 'w', 'h'])), 'is_numeric')) !== 4) {
                continue;
            }
            $x = max(0, min(1, (float) $rect['x']));
            $y = max(0, min(1, (float) $rect['y']));
            $w = min(1 - $x, (float) $rect['w']);
            $h = min(1 - $y, (float) $rect['h']);
            if ($w > 0 && $h > 0) {
                $boxes[] = compact('x', 'y', 'w', 'h');
            }
        }
        if ($quote === '' || $boxes === []) {
            return;
        }

        $x = min(array_column($boxes, 'x'));
        $y = min(array_column($boxes, 'y'));
        $w = max(array_map(fn ($b) => $b['x'] + $b['w'], $boxes)) - $x;
        $h = max(array_map(fn ($b) => $b['y'] + $b['h'], $boxes)) - $y;
        $this->startPin($x, $y, $w, $h, snap: false);
        [$this->pendingX, $this->pendingY, $this->pendingW, $this->pendingH] = [$x + $w / 2, $y + $h / 2, $w, $h];
        $this->pendingPdfAnchor = ['page' => $shot->meta['page'], 'kind' => $kind, 'quote' => $quote, 'rects' => $boxes];
        if ($kind !== 'comment') {
            $this->draftBody = match ($kind) {
                'highlight' => 'Highlighted text',
                'strikeout' => 'Remove this text.',
            };
        }
    }

    /**
     * Keep the pending mark where it was drawn, on no element.
     */
    public function dropPendingElement(): void
    {
        $this->pendingTarget = null;
        $this->pendingElsewhere = [];
        $this->pendingParent = null;
    }

    /**
     * Take a resolved target; a picked one moves the pending mark onto the
     * element's box.
     *
     * @param  array<string, mixed>|null  $target
     */
    protected function targetPending(?array $target, Screenshot $screenshot): void
    {
        $this->pendingTarget = $target;
        $this->findElsewhere();
        $map = $target !== null ? $screenshot->elementMap() : null;
        $this->pendingParent = $map !== null && is_int($target['index'] ?? null) ? ElementTarget::parentOf($map, $target['index']) : null;

        if (($target['via'] ?? null) !== 'picked') {
            return;
        }

        $box = ElementTarget::area($target, $screenshot->cssSize());
        $this->pendingX = $box['x'] + $box['w'] / 2;
        $this->pendingY = $box['y'] + $box['h'] / 2;
        $this->pendingW = $box['w'];
        $this->pendingH = $box['h'];
    }

    /**
     * A pick from the Live view: the element the person chose on the page's
     * own code, named by the capture's selector rules. It lands as a normal
     * mark on the active shot using the screenshot's element positions.
     * Older review snapshots still support marks from the measured box.
     *
     * @param  array{x?: mixed, y?: mixed, w?: mixed, h?: mixed}  $box
     */
    public function markLiveElement(string $selector, array $box, ?int $shotId = null): bool
    {
        $screenshot = $this->activeScreenshot();

        if (! $screenshot?->canMarkPreview() || ($shotId !== null && $screenshot->id !== $shotId)
            || ! $this->review->isOpenForFeedback() || (! $this->isOwner() && ! $this->review->allowsGuestAccess())) {
            return false;
        }

        $css = $screenshot->cssSize();
        $elements = $screenshot->hasElementTargets() ? array_values((array) ($screenshot->elementMap()['elements'] ?? [])) : [];
        $index = $selector === '' ? false : array_search($selector, array_column($elements, 'selector'), true);

        if ($index !== false && is_array($elements[$index]['box'] ?? null) && $css['w'] > 0 && $css['h'] > 0) {
            $b = $elements[$index]['box'];
            $this->startPin(($b['x'] + $b['w'] / 2) / $css['w'], ($b['y'] + $b['h'] / 2) / $css['h'], element: $index);
        } elseif ($screenshot->previewSource() === 'legacy' && $css['w'] > 0 && $css['h'] > 0) {
            $num = fn (string $key) => is_numeric($box[$key] ?? null) ? (float) $box[$key] : 0.0;
            $this->startPin($num('x') / $css['w'], $num('y') / $css['h'], $num('w') / $css['w'], $num('h') / $css['h']);
        } else {
            return false;
        }

        return $this->pendingX !== null;
    }

    protected function activeScreenshot(): ?Screenshot
    {
        return $this->review->screenshots->values()->get($this->activeScreenshotIndex);
    }

    public function toggleDraftElementReference(string $key): void
    {
        if ($this->pendingX !== null && ($this->isOwner() || $this->review->allowsGuestAccess())) {
            $this->draftBodyReferences = ElementTarget::toggleReference($this->activeScreenshot(), $this->draftBodyReferences, $key);
        }
    }

    public function toggleCommentElementReference(string $key, int $annotationId): void
    {
        if ($this->activeCommentMarkId !== $annotationId) {
            $this->startMarkComment($annotationId);
        }

        if ($this->activeCommentMarkId === $annotationId && $this->review->allowsComments()
            && ($this->isOwner() || $this->review->allowsGuestAccess())) {
            $mark = $this->ownedAnnotation($annotationId);
            $this->markCommentBodyReferences = ElementTarget::toggleReference($mark?->screenshot, $this->markCommentBodyReferences, $key);
        }
    }

    public function cancelPin(): void
    {
        $this->pendingX = null;
        $this->pendingY = null;
        $this->pendingW = null;
        $this->pendingH = null;
        $this->pendingTarget = null;
        $this->pendingElsewhere = [];
        $this->pendingPdfAnchor = null;
        $this->pendingParent = null;
        $this->draftBody = '';
        $this->draftBodyReferences = [];
        $this->clearAsk();
        $this->pendingPointing = null;
    }

    /** Look for the pending part on the page's other sizes, and guess whether the note is about them too. */
    protected function findElsewhere(): void
    {
        if ($shot = $this->activeScreenshot()) {
            $this->pendingElsewhere = MarkSizes::elsewhere($this->review->screenshots, $shot, $this->pendingTarget);
            $this->draftAllSizes = MarkSizes::coversAll($this->review->screenshots, $shot);
        }
    }

    /** @return array<string, mixed>|null the sizes the pending note covers (MarkSizes) */
    public function pendingSizes(?bool $all = null): ?array
    {
        $shot = $this->pendingElsewhere === [] ? null : $this->activeScreenshot();

        return $shot ? MarkSizes::make($this->review->screenshots, $shot, $this->pendingElsewhere, $all ?? $this->draftAllSizes) : null;
    }

    /** @return Collection<int, Annotation> marks made on another size that cover this one */
    public function coveringMarks(Screenshot $shot): Collection
    {
        return $this->review->screenshots->flatMap->annotations
            ->filter(fn (Annotation $mark) => MarkSizes::areaOn($mark->pointing['sizes'] ?? null, $shot) !== null)
            ->values();
    }

    public function setMarkSizes(int $annotationId, bool $all, MarkLifecycleService $lifecycle): void
    {
        $mark = $this->isOwner() && $this->review->isOpenForFeedback() ? $this->ownedAnnotation($annotationId) : null;

        if ($mark) {
            $lifecycle->setSizes($this->review, $mark, $all);
            $this->loadReview();
        }
    }

    /** @param  ?string  $example  a picture to go with the note, as a data URL */
    public function savePin(?string $example = null): void
    {
        if ($this->mode === 'guest' && ! $this->review->allowsGuestAccess()) {
            return;
        }

        if (! $this->review->isOpenForFeedback() || $this->pendingX === null || $this->pendingY === null) {
            return;
        }

        $this->draftBody = FeedbackText::sanitizeBody($this->draftBody);
        $this->guestName = FeedbackText::sanitizeName($this->guestName);

        $ask = $this->pendingAsk();

        $rules = [
            // A mark needs no note, unless it was asked for something that doesn't fit it.
            'draftBody' => $this->draftAsk !== null && $ask === null ? FeedbackText::bodyRules() : ['nullable', 'string', 'max:2000'],
            'draftSeverity' => ['required', 'in:'.implode(',', Annotation::severities())],
        ];

        $messages = [
            'draftBody.required' => 'Leave a note on this spot.',
        ];

        if (! $this->isOwner()) {
            FeedbackText::throttleGuest($this->review->id);
            $rules['guestName'] = FeedbackText::nameRules();
            $messages = array_merge($messages, FeedbackText::nameMessages('guestName'), [
                'guestName.required' => 'Add your name so the owner knows who suggested this.',
            ]);
        }

        $this->validate($rules, $messages);

        $screenshot = $this->review->screenshots->values()->get($this->activeScreenshotIndex);

        if (! $screenshot || $screenshot->captureFailed()) {
            return;
        }

        $body = MarkAsk::body($ask, $this->draftBody, $this->draftSeverity, $this->pendingParts());

        try {
            $example = app(MarkLifecycleService::class)->storeExample($screenshot, $example);
        } catch (ValidationException) {
            $this->addError('draftBody', 'That example isn’t a picture we can read. Try another one.');

            return;
        }

        $pointing = (($sizes = $this->pendingSizes()) ? ['sizes' => $sizes] : []) + ($this->pendingPointing ?? []) ?: null;

        $hasRegion = $this->pendingPdfAnchor !== null || ($this->pendingW !== null && $this->pendingH !== null
            && $this->pendingW >= NormalizedArea::MIN_MARK_SIDE && $this->pendingH >= NormalizedArea::MIN_MARK_SIDE);

        $area = $hasRegion ? [
            'x' => max(0, min(1, $this->pendingX - ($this->pendingW / 2))),
            'y' => max(0, min(1, $this->pendingY - ($this->pendingH / 2))),
            'w' => $this->pendingW,
            'h' => $this->pendingH,
        ] : null;

        if ($area) {
            $area['x'] = max(0, min(1 - $area['w'], $area['x']));
            $area['y'] = max(0, min(1 - $area['h'], $area['y']));
        }

        if ($this->isOwner()) {
            app(MarkLifecycleService::class)->createMark(
                $screenshot,
                $this->pendingX,
                $this->pendingY,
                $area,
                $this->draftSeverity,
                $body,
                [
                    'source' => Annotation::SOURCE_HUMAN,
                    'target' => $this->pendingTarget,
                    'pdf_anchor' => $this->pendingPdfAnchor,
                    'element_references' => $this->draftBodyReferences ?: null,
                    'ask' => $ask,
                    'pointing' => $pointing,
                    'example_screenshot_id' => $example?->id,
                ],
            );
        } else {
            $screenshot->findings()->create([
                'source' => Finding::SOURCE_GUEST,
                'author' => $this->guestName,
                'severity' => $this->draftSeverity,
                'body' => $body,
                'x' => isset($this->pendingPointing['whole']) ? null : $this->pendingX,
                'y' => isset($this->pendingPointing['whole']) ? null : $this->pendingY,
                'area' => $area,
                'target' => $this->pendingTarget,
                'pdf_anchor' => $this->pendingPdfAnchor,
                'element_references' => $this->draftBodyReferences ?: null,
                'ask' => $ask,
                'pointing' => $pointing,
                'example_screenshot_id' => $example?->id,
                'status' => Finding::STATUS_OPEN,
            ]);
        }

        $this->cancelPin();
        $this->loadReview();
    }

    public function deletePin(int $annotationId): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $annotation = Annotation::query()
            ->whereKey($annotationId)
            ->whereHas('screenshot', fn ($q) => $q->where('review_id', $this->review->id))
            ->with('comments')
            ->first();

        if (! $annotation) {
            return;
        }

        // Kept whole, comments too, so Undo puts back exactly what was there.
        $this->offerUndo('Removed M'.$annotation->number, [
            'kind' => 'mark',
            'mark' => $annotation->getAttributes(),
            'comments' => $annotation->comments->map->getAttributes()->all(),
        ]);

        $annotation->delete();
        $this->loadReview();
    }

    /**
     * Remember what just happened and show the toast. Only the latest action
     * can be undone, and only for a short while (UNDO_SECONDS).
     *
     * @param  array<string, mixed>  $state
     */
    protected function offerUndo(string $message, array $state): void
    {
        $this->undoable = $state + ['at' => now()->timestamp];
        $this->dispatch('undoable', message: $message);
    }

    public const UNDO_SECONDS = 15;

    public function undo(): void
    {
        $state = $this->undoable;
        $this->undoable = null;

        if (! $state || ! $this->isOwner() || ! $this->review->isOpenForFeedback()
            || now()->timestamp - (int) $state['at'] > self::UNDO_SECONDS) {
            return;
        }

        $shotIds = $this->review->screenshots()->pluck('id');

        if ($state['kind'] === 'mark' && $shotIds->contains($state['mark']['screenshot_id'] ?? null)) {
            Annotation::query()->insert($state['mark']);

            foreach ($state['comments'] ?? [] as $comment) {
                \App\Models\AnnotationComment::query()->insert($comment);
            }
        }

        if ($state['kind'] === 'findings') {
            // Marks made from the hints go; the hints come back open.
            Annotation::query()
                ->whereKey($state['pins'] ?? [])
                ->whereIn('screenshot_id', $shotIds)
                ->delete();

            Finding::query()
                ->whereKey($state['findings'] ?? [])
                ->whereIn('screenshot_id', $shotIds)
                ->update(['status' => Finding::STATUS_OPEN, 'related_pin' => null]);
        }

        $this->loadReview();
    }

    /**
     * Owner can verify/reopen marks while waiting on the first look and after
     * requesting changes (so the agent's resolutions can be checked next pass).
     */
    public function canManageMarks(): bool
    {
        return $this->isOwner() && $this->review->allowsMarkManagement();
    }

    public function verifyMark(int $annotationId, MarkLifecycleService $lifecycle): void
    {
        if (! $this->canManageMarks()) {
            return;
        }

        $annotation = $this->ownedAnnotation($annotationId);

        if ($annotation) {
            $lifecycle->verify($annotation);
        }

        $this->loadReview();
    }

    public function verifyAllResolved(MarkLifecycleService $lifecycle): void
    {
        if (! $this->canManageMarks()) {
            return;
        }

        $lifecycle->verifyAllResolved($this->review);
        $this->loadReview();
    }

    public function reopenMark(int $annotationId, MarkLifecycleService $lifecycle): void
    {
        if (! $this->canManageMarks()) {
            return;
        }

        $annotation = $this->ownedAnnotation($annotationId);

        if ($annotation) {
            $lifecycle->reopen($annotation);
        }

        $this->loadReview();
    }

    public function startAnswerQuestion(int $annotationId): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $annotation = $this->ownedAnnotation($annotationId);

        if (! $annotation || $annotation->severity !== Annotation::SEVERITY_QUESTION) {
            return;
        }

        $this->answeringMarkId = $annotationId;
        $this->questionAnswerDraft = (string) ($annotation->question_answer ?? '');
        $this->resetValidation(['questionAnswerDraft']);
    }

    public function cancelAnswerQuestion(): void
    {
        $this->answeringMarkId = null;
        $this->questionAnswerDraft = '';
        $this->resetValidation(['questionAnswerDraft']);
    }

    public function answerQuestion(int $annotationId, MarkLifecycleService $lifecycle): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $annotation = $this->ownedAnnotation($annotationId);

        if (! $annotation || $annotation->severity !== Annotation::SEVERITY_QUESTION) {
            return;
        }

        $this->questionAnswerDraft = FeedbackText::sanitizeBody($this->questionAnswerDraft);

        $this->validate([
            'questionAnswerDraft' => FeedbackText::bodyRules(1000),
        ], [
            'questionAnswerDraft.required' => 'Write the answer the agent should follow.',
        ]);

        $lifecycle->answerQuestion($annotation, $this->questionAnswerDraft);

        $this->cancelAnswerQuestion();
        $this->loadReview();
    }

    /**
     * Marks on this pass and the one before it waiting for the human to
     * verify the agent's fixes.
     */
    public function awaitingVerificationMarks()
    {
        return $this->review->screenshots
            ->concat($this->review->parent?->screenshots ?? collect())
            ->flatMap->annotations
            ->filter(fn (Annotation $mark) => $mark->awaitsVerification())
            ->sortBy('number')
            ->values();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function passLedgerEntries(): array
    {
        return $this->review->passLedger();
    }


    public function startMarkComment(int $annotationId): void
    {
        if (! $this->review->allowsComments()) {
            return;
        }

        if ($this->mode === 'guest' && ! $this->review->allowsGuestAccess()) {
            return;
        }

        // Opening another mark clears the box; the same one keeps what's typed.
        $this->openMark($annotationId);
        if ($this->openMarkId !== $annotationId) {
            return;
        }

        $this->activeCommentMarkId = $annotationId;
        $this->resetValidation(['markCommentBody', 'guestName']);
    }

    public function cancelMarkComment(): void
    {
        $this->activeCommentMarkId = null;
        $this->markCommentBody = '';
        $this->markCommentBodyReferences = [];
        $this->resetValidation(['markCommentBody', 'guestName']);
    }

    /**
     * Threaded notes on a mark. Guests must sign with a name (same as suggestions);
     * owners may leave the name blank and post as Owner.
     */
    public function addMarkComment(int $annotationId, MarkLifecycleService $lifecycle): void
    {
        if (! $this->review->allowsComments()) {
            return;
        }

        if ($this->mode === 'guest' && ! $this->review->allowsGuestAccess()) {
            return;
        }

        $annotation = $this->ownedAnnotation($annotationId);

        if (! $annotation) {
            return;
        }

        $this->markCommentBody = FeedbackText::sanitizeBody($this->markCommentBody);
        $this->guestName = FeedbackText::sanitizeName($this->guestName);

        $rules = [
            'markCommentBody' => FeedbackText::bodyRules(),
        ];

        $messages = [];

        if ($this->mode === 'guest') {
            FeedbackText::throttleGuest($this->review->id);
            $rules['guestName'] = FeedbackText::nameRules();
            $messages = FeedbackText::nameMessages('guestName');
        }

        $this->validate($rules, $messages);

        $lifecycle->addComment(
            $annotation,
            $this->mode === 'owner' ? AnnotationComment::AUTHOR_OWNER : AnnotationComment::AUTHOR_GUEST,
            $this->markCommentBody,
            $this->guestName,
            $this->markCommentBodyReferences,
        );

        // The box stays open on the mark, empty, for the next reply.
        $this->markCommentBody = '';
        $this->markCommentBodyReferences = [];
        $this->loadReview();
    }

    /**
     * What the capture found broken on this shot, with the number of the mark
     * made from each, if there is one.
     */
    public function problems(): array
    {
        $shot = $this->isOwner() ? $this->activeScreenshot() : null;

        return $shot === null ? [] : array_map(fn (array $problem) => $problem + [
            'mark' => $shot->annotations->first(fn (Annotation $mark) => ($mark->pointing['found'] ?? null) === $problem['key'])?->number,
        ], PageProblems::for($shot));
    }

    /** @param  ?string  $key  one of them, or null for all */
    public function markProblem(?string $key, MarkLifecycleService $lifecycle): void
    {
        $shot = $this->activeScreenshot();

        if (! $shot || ! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $marks = array_values(array_filter(array_map(
            fn (string $each) => $lifecycle->markProblem($shot, $each),
            $key !== null ? [$key] : array_column($this->problems(), 'key'),
        )));

        if ($marks !== []) {
            $this->offerUndo(
                count($marks) === 1 ? 'Added M'.$marks[0]->number : 'Added '.count($marks).' marks',
                ['kind' => 'findings', 'pins' => array_column($marks, 'id')],
            );
        }

        $this->loadReview();
    }

    /** Tap one of the answers the agent offered. */
    public function pickOption(int $annotationId, int $commentId, int $at, MarkLifecycleService $lifecycle): void
    {
        $mark = $this->isOwner() && $this->review->allowsComments() ? $this->ownedAnnotation($annotationId) : null;

        if ($mark && $lifecycle->pickOption($mark, $commentId, $at)) {
            $this->loadReview();
        }
    }

    public function setCommentReaction(int $commentId, string $reaction, bool $selected): void
    {
        if (! $this->review->allowsComments() || (! $this->isOwner() && ! $this->review->allowsGuestAccess())) {
            return;
        }

        $comment = AnnotationComment::query()->whereKey($commentId)
            ->whereHas('annotation.screenshot', fn ($query) => $query->where('review_id', $this->review->id))
            ->first();

        if ($comment) {
            $comment->setReaction($reaction, AnnotationComment::reactionActor($this->isOwner()), $selected);
            $this->loadReview();
        }
    }

    public function acceptFinding(int $findingId, ?string $asSeverity = null): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $finding = Finding::query()
            ->whereKey($findingId)
            ->whereHas('screenshot', fn ($q) => $q->where('review_id', $this->review->id))
            ->first();

        if (! $finding || ! $finding->isOpen()) {
            return;
        }

        $pin = $this->promoteFinding($finding, $asSeverity);
        $this->offerUndo('Added M'.$pin?->number, ['kind' => 'findings', 'findings' => [$finding->id], 'pins' => array_filter([$pin?->id])]);
        $this->loadReview();
    }

    public function dismissFinding(int $findingId): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $finding = Finding::query()
            ->whereKey($findingId)
            ->whereHas('screenshot', fn ($q) => $q->where('review_id', $this->review->id))
            ->first();

        if (! $finding || ! $finding->isOpen()) {
            return;
        }

        $finding->update(['status' => Finding::STATUS_DISMISSED]);
        $this->offerUndo('Dismissed a hint', ['kind' => 'findings', 'findings' => [$finding->id], 'pins' => []]);
        $this->loadReview();
    }

    /**
     * Batch-accept open findings on the active screenshot.
     * $panel: "second" (non-guest) or "guest".
     */
    public function acceptOpenFindings(string $panel = 'all'): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $shot = $this->activeScreenshot;

        if (! $shot) {
            return;
        }

        $findings = $shot->findings
            ->filter(fn (Finding $finding) => $finding->isOpen())
            ->filter(fn (Finding $finding) => match ($panel) { 'guest' => $finding->isGuest(), 'all' => true, default => ! $finding->isGuest() })
            ->values();

        $pins = $findings->map(fn (Finding $finding) => $this->promoteFinding($finding)?->id)->filter()->values()->all();

        if ($findings->isNotEmpty()) {
            $count = $findings->count();
            $this->offerUndo("Added {$count} ".($count === 1 ? 'mark' : 'marks'), ['kind' => 'findings', 'findings' => $findings->pluck('id')->all(), 'pins' => $pins]);
        }

        $this->loadReview();
    }

    /**
     * Batch-dismiss open findings on the active screenshot.
     * $panel: "second" (non-guest) or "guest".
     */
    public function dismissOpenFindings(string $panel = 'all'): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $shot = $this->activeScreenshot;

        if (! $shot) {
            return;
        }

        $findings = $shot->findings
            ->filter(fn (Finding $finding) => $finding->isOpen())
            ->filter(fn (Finding $finding) => match ($panel) { 'guest' => $finding->isGuest(), 'all' => true, default => ! $finding->isGuest() })
            ->values();

        foreach ($findings as $finding) {
            $finding->update(['status' => Finding::STATUS_DISMISSED]);
        }

        if ($findings->isNotEmpty()) {
            $count = $findings->count();
            $this->offerUndo("Dismissed {$count} ".($count === 1 ? 'hint' : 'hints'), ['kind' => 'findings', 'findings' => $findings->pluck('id')->all(), 'pins' => []]);
        }

        $this->loadReview();
    }

    protected function promoteFinding(Finding $finding, ?string $asSeverity = null): ?Annotation
    {
        if (! $finding->isOpen()) {
            return null;
        }

        $severity = $asSeverity && in_array($asSeverity, Annotation::severities(), true)
            ? $asSeverity
            : $finding->pinSeverity();

        $screenshot = $finding->screenshot;
        $area = $finding->region();

        $x = $finding->x !== null
            ? (float) $finding->x
            : ($area ? (float) $area['x'] + ((float) $area['w'] / 2) : 0.5);
        $y = $finding->y !== null
            ? (float) $finding->y
            : ($area ? (float) $area['y'] + ((float) $area['h'] / 2) : (isset($finding->pointing['whole']) ? 0 : 0.5));

        $pin = app(MarkLifecycleService::class)->createMark(
            $screenshot,
            (float) $x,
            (float) $y,
            $area,
            $severity,
            $finding->body,
            [
                'source' => Annotation::sourceFromFinding($finding),
                'promoted_from_finding_id' => $finding->id,
                'pdf_anchor' => $finding->pdf_anchor,
            ]
            // A guest's pick carries over as it was; a hint that points
            // nowhere on the page is tied to no element.
            + ['element_references' => $finding->element_references, 'ask' => $severity === Annotation::SEVERITY_KEEP ? null : $finding->ask, 'pointing' => $finding->pointing, 'example_screenshot_id' => $finding->example_screenshot_id]
            + ($finding->target !== null || ($area === null && $finding->x === null) ? ['target' => $finding->target] : []),
        );

        $finding->update([
            'status' => Finding::STATUS_ACCEPTED,
            'related_pin' => $pin->number,
        ]);

        return $pin;
    }

    public function refreshSecondOpinion(SecondOpinionService $opinions): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $opinions->requestForReview($this->review, $this->activeScreenshotIndex);
        $this->loadReview();
    }

    /** A guest finished: they say so, and the owner sees who and how much they left. */
    public bool $guestFinished = false;

    public function finishGuestPass(): void
    {
        abort_if($this->isOwner() || ! $this->review->allowsGuestAccess(), 404);

        if (! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->guestName = FeedbackText::sanitizeName($this->guestName);
        FeedbackText::throttleGuest($this->review->id);
        $this->validate(['guestName' => FeedbackText::nameRules()], array_merge(FeedbackText::nameMessages('guestName'), [
            'guestName.required' => 'Add your name so the owner knows who looked.',
        ]));

        $this->review->recordGuestFinish($this->guestName);
        $this->guestFinished = true;
        Flux::modal('guest-finish')->close();
        $this->loadReview();
    }

    /**
     * Guests who said they were done, newest first, for the owner.
     *
     * @return list<array{name: string, at: \Illuminate\Support\Carbon, suggestions: int}>
     */
    public function guestFinishes(): array
    {
        if (! $this->isOwner()) {
            return [];
        }

        return collect($this->review->guest_finishes ?? [])
            ->filter(fn ($finish) => is_array($finish) && is_string($finish['name'] ?? null))
            ->map(fn (array $finish) => [
                'name' => $finish['name'],
                'at' => \Illuminate\Support\Carbon::parse($finish['at'] ?? now()),
                'suggestions' => (int) ($finish['suggestions'] ?? 0),
            ])
            ->reverse()
            ->values()
            ->all();
    }

    /**
     * The open marks as one prompt for any coding agent (MarkBrief), read
     * when the owner opens Copy as prompt rather than on every render.
     */
    #[Renderless]
    public function markBrief(): string
    {
        abort_unless($this->isOwner(), 404);

        return MarkBrief::for($this->review);
    }

    public function startFeedbackRequest(?int $markId = null): void
    {
        abort_unless($this->isOwner(), 404);
        abort_if($markId !== null && $this->shotIndexForMark($markId) === null, 404);

        $this->reset('feedbackAudience', 'feedbackName', 'feedbackGroupNames', 'feedbackQuestion', 'createdFeedbackId');
        $this->resetValidation(['feedbackAudience', 'feedbackName', 'feedbackGroupNames', 'feedbackQuestion']);
        $this->feedbackMarkId = $markId;
        $this->showFeedbackRequests = true;

        Flux::modal('share-review')->close();
        Flux::modal('feedback-requests')->show();
    }

    #[Computed]
    public function feedbackRequests()
    {
        return $this->review->feedbackRequests()->with('annotation:id,number')->latest('id')->get()
            ->groupBy(fn ($feedback) => $feedback->group_id ?? 'person-'.$feedback->id);
    }

    public function createFeedbackRequest(): void
    {
        abort_unless($this->isOwner(), 404);
        abort_if($this->review->isExpired() || ! $this->review->allowsComments(), 403);

        $group = $this->feedbackAudience === 'group';
        $nameField = $group ? 'feedbackGroupNames' : 'feedbackName';
        $this->feedbackName = FeedbackText::sanitizeName($this->feedbackName);
        $this->feedbackQuestion = FeedbackText::sanitizeBody($this->feedbackQuestion);
        $data = $this->validate([
            'feedbackAudience' => ['required', 'in:person,group'],
            $nameField => ['required', 'string', $group ? 'max:1000' : 'max:40'],
            'feedbackQuestion' => FeedbackText::bodyRules(1000),
        ]);

        $names = $group
            ? collect(preg_split('/\R/u', $data[$nameField]))->map(FeedbackText::sanitizeName(...))->filter(fn ($name) => $name !== '')->values()
            : collect([$data[$nameField]]);

        if ($group) {
            if ($names->count() < 2 || $names->count() > 12 || $names->contains(fn ($name) => mb_strlen($name) > 40)) {
                $this->addError($nameField, 'Enter 2 to 12 names, one per line. Keep each name to 40 characters.');

                return;
            }

            if ($names->map(fn ($name) => mb_strtolower($name))->uniqueStrict()->count() !== $names->count()) {
                $this->addError($nameField, 'Use a different name for each reviewer.');

                return;
            }
        }

        $markId = $this->feedbackMarkId;
        abort_if($markId !== null && $this->shotIndexForMark($markId) === null, 404);

        $groupId = $group ? (string) Str::ulid() : null;
        $expiresAt = now()->addDays(Review::SHARE_EXPIRY_DAYS);
        $rows = $names->map(fn ($name) => [
            'annotation_id' => $markId,
            'group_id' => $groupId,
            'reviewer_name' => $name,
            'question' => $data['feedbackQuestion'],
            'token' => 'f-'.Str::random(40),
            'expires_at' => $expiresAt,
        ]);

        $created = RateLimiter::attempt('feedback-create:'.$this->review->id, 30, fn () => DB::transaction(
            fn () => $this->review->feedbackRequests()->createMany($rows),
        ), 3600);

        if (! $created) {
            $this->addError($nameField, 'Too many requests created. Try again in an hour.');

            return;
        }

        $this->createdFeedbackId = $created->first()->id;
        $this->reset('feedbackName', 'feedbackGroupNames', 'feedbackQuestion');
        unset($this->feedbackRequests);
    }

    public function revokeFeedbackRequest(int $id): void
    {
        abort_unless($this->isOwner(), 404);

        $this->review->feedbackRequests()->whereKey($id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        unset($this->feedbackRequests);
    }

    public function regenerateShareToken(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->review->regenerateShareToken();
        $this->loadReview();

        $this->dispatch('share-url-updated', url: $this->review->shareUrl());
    }

    /**
     * A preset guest-link end. 'never' follows the review: the link closes
     * when the review does.
     *
     * @param  '7d'|'14d'|'never'|string  $preset
     */
    public function setShareExpiry(string $preset): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $presets = Review::shareExpiryPresets();

        if ($preset !== 'never' && ! isset($presets[$preset])) {
            return;
        }

        $this->review->update([
            'share_expires_at' => $preset === 'never' ? null : $this->review->shareExpiryFromPreset($presets[$preset]),
        ]);

        $this->resetValidation('shareExpiryDate');
        $this->loadReview();
    }

    /**
     * Custom guest-link end from the share calendar (Y-m-d, end of that day).
     * A day on or after the review's close means the link follows the review.
     */
    public function setShareExpiryDate(string $date): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->shareExpiryDate = $date;

        $this->validate([
            'shareExpiryDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'shareExpiryDate.after_or_equal' => 'Pick today or a later day.',
        ]);

        $this->review->update([
            'share_expires_at' => \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->shareExpiryDate, config('app.timezone'))
                ->endOfDay(),
        ]);

        $this->resetValidation('shareExpiryDate');
        $this->loadReview();
    }

    public function toggleComments(): void
    {
        if (! $this->isOwner()) {
            return;
        }

        $this->review->update([
            'comments_enabled' => ! $this->review->allowsComments(),
        ]);
        $this->loadReview();
    }

    public function startEditContext(): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->contextDraft = (string) ($this->review->context ?? '');
        $this->editingContext = true;
    }

    public function cancelEditContext(): void
    {
        $this->editingContext = false;
        $this->contextDraft = (string) ($this->review->context ?? '');
        $this->resetValidation('contextDraft');
    }

    public function blurSaveContext(): void
    {
        if (! $this->editingContext) {
            return;
        }

        $draft = trim($this->contextDraft);
        $current = trim((string) ($this->review->context ?? ''));

        if ($draft === $current) {
            $this->cancelEditContext();

            return;
        }

        $this->saveContext();
    }

    public function saveContext(): void
    {
        if (! $this->editingContext || ! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->validate([
            'contextDraft' => ['nullable', 'string', 'max:5000'],
        ]);

        $context = trim($this->contextDraft);
        $this->review->update([
            'context' => $context !== '' ? $context : null,
        ]);

        $this->editingContext = false;
        $this->loadReview();
    }

    public function startEditTitle(): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->titleDraft = (string) $this->review->title;
        $this->editingTitle = true;
    }

    public function cancelEditTitle(): void
    {
        $this->editingTitle = false;
        $this->titleDraft = (string) $this->review->title;
        $this->resetValidation('titleDraft');
    }

    public function blurSaveTitle(): void
    {
        if (! $this->editingTitle) {
            return;
        }

        if (trim($this->titleDraft) === trim((string) $this->review->title)) {
            $this->cancelEditTitle();

            return;
        }

        $this->saveTitle();
    }

    public function saveTitle(): void
    {
        if (! $this->editingTitle || ! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->validate([
            'titleDraft' => ['required', 'string', 'max:200'],
        ], [
            'titleDraft.required' => 'Give this review a title.',
        ]);

        $this->review->update([
            'title' => trim($this->titleDraft),
        ]);

        $this->editingTitle = false;
        $this->loadReview();
    }

    public function approve(): void
    {
        $this->decide(Review::STATUS_APPROVED);
    }

    public function requestChanges(): void
    {
        $this->decide(Review::STATUS_CHANGES_REQUESTED);
    }

    protected function decide(string $status): void
    {
        if (! $this->isOwner() || ! $this->review->isOpenForFeedback()) {
            return;
        }

        $this->validate([
            'decisionNote' => ['nullable', 'string', 'max:5000'],
        ]);

        $madeOnSite = $this->review->origin === Review::ORIGIN_WEB;

        app(ReviewService::class)->decide($this->review, $status, $this->decisionNote ?: null);

        $this->loadReview();

        // Made on the site, so no chat is waiting on it: either no agent has
        // it yet, or the one that does may have finished. Offer the prompt.
        if ($madeOnSite && $status === Review::STATUS_CHANGES_REQUESTED) {
            $this->dispatch('handoff-ready', asked: true);
        }
    }

    /**
     * Live updates over the review's public (token-keyed) channel, with the
     * polling heartbeat on the view as a fallback when Echo is unavailable.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        // Leading dot matches the exact broadcastAs() name (no namespace prefix).
        return [
            "echo:review.{$this->token},.MarkUpdated" => 'loadReview',
            "echo:review.{$this->token},.ReviewDecided" => 'loadReview',
            "echo:review.{$this->token},.ReviewHandedOff" => 'loadReview',
        ];
    }

    public function getActiveScreenshotProperty()
    {
        return $this->review->screenshots->values()->get($this->activeScreenshotIndex);
    }

    public function getOpinionPendingProperty(): bool
    {
        return $this->review->screenshots->contains(
            fn (Screenshot $shot) => $shot->second_opinion_status === Screenshot::OPINION_QUEUED
        );
    }

    /**
     * Marks on the shot being viewed. Cached because the canvas overlay, the
     * mark strip, and the sidebar each ask for the same collection on every
     * render — and this component re-renders on a poll.
     *
     * @return \Illuminate\Support\Collection<int, Annotation>
     */
    /**
     * The newest pass built on this one, for the "Pass N is ready" link. A
     * guest goes to that pass's guest link, while it's open to guests.
     *
     * @return array{pass: int, url: string}|null
     */
    public string $ruleDraft = '';

    /** Owners write a rule down for every pass on the project. */
    public function addRule(): void
    {
        $project = $this->isOwner() ? $this->review->project : null;

        if (! $project || trim($this->ruleDraft) === '') {
            return;
        }

        app(DecisionRecorder::class)->addRule($project, $this->ruleDraft, $this->review);
        $this->ruleDraft = '';
        unset($this->projectRecord);
    }

    /** Owners take a decision out of force; it stays in the record as retired. */
    public function retireDecision(int $id): void
    {
        $project = $this->isOwner() ? $this->review->project : null;

        if ($project && app(DecisionRecorder::class)->retire($project, $id)) {
            unset($this->projectRecord);
        }
    }

    /**
     * The project's decision record for the floating panel: what people
     * already settled, and which page the open screenshot shows. Owners
     * only; guests see the review, not the workspace's history.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function projectRecord(): ?array
    {
        $project = $this->isOwner() ? $this->review->project : null;

        if (! $project) {
            return null;
        }

        $shot = $this->activeScreenshot();
        $pageUrl = $shot?->meta['page_url'] ?? null;

        return app(ProjectService::class)->context($project, 30) + [
            'page' => ProjectService::pagePath(is_string($pageUrl) ? $pageUrl : $this->review->page_url),
        ];
    }

    #[Computed]
    public function newerPass(): ?array
    {
        $newest = $this->review->newestPass();

        if (! $newest) {
            return null;
        }

        if ($this->isOwner()) {
            return ['pass' => (int) $newest->pass, 'url' => $newest->reviewUrl()];
        }

        return $newest->allowsGuestAccess() ? ['pass' => (int) $newest->pass, 'url' => $newest->shareUrl()] : null;
    }

    /** Marks still open on this review, for the tab title. */
    public function openMarkCount(): int
    {
        return $this->review->screenshots
            ->flatMap->annotations
            ->whereIn('status', [Annotation::STATUS_OPEN, Annotation::STATUS_IN_PROGRESS])
            ->count();
    }

    #[Computed]
    public function activeMarks()
    {
        return $this->activeScreenshot?->annotations ?? collect();
    }

    /**
     * Every mark on this pass for the list, whichever shot is showing: what
     * needs you first (Annotation::LIST_ORDER), then by shot and number.
     * Each comes with its shot's index, and the shot's label when marks sit
     * on more than one, so a card can say where it is.
     *
     * @return \Illuminate\Support\Collection<int, array{mark: Annotation, shot: int, label: ?string}>
     */
    #[Computed]
    public function listedMarks()
    {
        $shots = $this->review->screenshots->values();
        $labelled = $shots->filter(fn (Screenshot $shot) => $shot->annotations->isNotEmpty())->count() > 1;

        return $shots
            ->flatMap(fn (Screenshot $shot, int $index) => $shot->annotations->map(fn (Annotation $mark) => [
                'mark' => $mark,
                'shot' => $index,
                'label' => $labelled ? $shot->railLabel($index) : null,
            ]))
            ->sortBy(fn (array $row) => [$row['mark']->listRank(), $row['shot'], $row['mark']->number])
            ->values();
    }

    /**
     * Open checklist hints on the first shot, counted only while a later shot
     * is showing. The checklist covers the whole review, so it lives there.
     */
    #[Computed]
    public function checklistElsewhereCount(): int
    {
        if ($this->activeScreenshotIndex === 0) {
            return 0;
        }

        return ($this->review->screenshots->first()?->findings ?? collect())
            ->filter(fn (Finding $f) => $f->isOpen() && $f->isChecklistSource())
            ->count();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Finding>
     */
    #[Computed]
    public function openSecondOpinion()
    {
        return ($this->activeScreenshot?->findings ?? collect())
            ->filter(fn (Finding $f) => $f->isOpen() && ! $f->isGuest())
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Finding>
     */
    #[Computed]
    public function openGuestSuggestions()
    {
        return ($this->activeScreenshot?->findings ?? collect())
            ->filter(fn (Finding $f) => $f->isOpen() && $f->isGuest())
            ->values();
    }
};
?>

<div
    class="rm-desk flex h-svh max-h-svh flex-col overflow-hidden"
    x-data
    x-init="
        if (! Alpine.store('rmFocus')) {
            {{-- mark: the one open in the popover. from: canvas, list or key, so the
                 drawer knows whether to come forward for it. --}}
            Alpine.store('rmFocus', {
                finding: null,
                mark: null,
                from: null,
                {{-- The open note waits while the person points at another part: 'move', 'inside' or 'match'. --}}
                placing: false,
                {{-- The Size tool was used, so the note opens with the handle out. --}}
                sizing: false,
                {{-- Which choices are open under a new mark's note: 'kind', 'ask' or 'more'. --}}
                drawer: null,
                widening: false,
                open(id, from = 'canvas', toggle = true) {
                    this.finding = null;
                    if (toggle && this.mark === id) { this.close(); return; }
                    this.from = from;
                    this.mark = id;
                    window.dispatchEvent(new CustomEvent('rm-mark', { detail: { id } }));
                },
                close() {
                    if (this.mark === null) return;
                    this.mark = null;
                    window.dispatchEvent(new CustomEvent('rm-mark', { detail: { id: null } }));
                },
            });
        }
        if (! Alpine.store('rmPanel')) {
            Alpine.store('rmPanel', {
                {{-- Only the compact panel collapses. On desktop, CSS keeps it docked. --}}
                open: false,
                {{-- Phones: the open drawer sits at half height, or fills the screen under the header. --}}
                full: false,
                compact() {
                    return ! window.matchMedia('(min-width: 64rem)').matches;
                },
                minimize() {
                    if (! this.open || ! this.compact()) return false;
                    this.open = false;
                    this.full = false;
                    return true;
                },
            });
        }
    "
    x-on:rm-mark.window="$event.detail.id ? $wire.openMark($event.detail.id) : $wire.closeMark()"
    {{-- Cheap when nothing changed (refreshIfChanged skips the render), so it
         can run often; and at once when the tab comes back into view. --}}
    wire:poll.visible.{{ $this->opinionPending ? '3s' : '5s' }}="refreshIfChanged"
    x-on:visibilitychange.document="document.visibilityState === 'visible' && $wire.refreshIfChanged()"
>
    {{-- Keeps the ring in step when the server closes a mark (deleted, other shot). --}}
    <span hidden wire:key="open-mark-{{ $openMarkId ?? 0 }}" x-init="$store.rmFocus.mark = @js($openMarkId)"></span>

    {{-- What the A/C/J/K keys read at the moment they're pressed. --}}
    <span hidden @if ($review->isOpenForFeedback()) data-open-for-feedback @endif>
        @foreach (($mode === 'owner' || $review->allowsGuestAccess() ? $this->activeMarks : collect())->sortBy('number') as $orderedMark)
            <span data-mark-order="{{ $orderedMark->id }}"></span>
        @endforeach
    </span>

    {{-- Open marks in the tab title, so a background tab says when there's work. --}}
    @php($openCount = $mode === 'guest' && ! $review->allowsGuestAccess() ? 0 : $this->openMarkCount())
    <span
        hidden
        wire:key="tab-title-{{ $openCount }}"
        x-data
        x-init="document.title = document.title.replace(/^\(\d+\) /, '') ; if ({{ $openCount }} > 0) document.title = '({{ $openCount }}) ' + document.title"
    ></span>

    {{-- Koati's shell: the work sits on an inset panel over the desk. --}}
    <div class="rm-shell">
    @include('review.partials.header')

    @if ($this->isOwner())
        @include('review.partials.feedback-requests')
    @endif

    @if (($mode === 'owner' || $review->allowsGuestAccess()) && ($newer = $this->newerPass))
        <a
            href="{{ $newer['url'] }}"
            data-newer-pass
            class="flex items-center justify-center gap-1.5 bg-key/15 px-4 py-2 text-sm font-medium text-zinc-900 transition-colors hover:bg-key/25"
        >Pass {{ $newer['pass'] }} is ready <flux:icon.arrow-right variant="micro" class="size-4" /></a>
    @endif

    @if ($mode === 'guest' && ! $review->allowsGuestAccess())
        <div class="mx-auto flex w-full max-w-sm flex-1 flex-col items-center justify-center px-4 py-16 text-center sm:px-6">
            <div class="hatch flex size-14 items-center justify-center rounded-2xl text-zinc-300">
                <flux:icon.lock-closed class="size-6 text-zinc-500" />
            </div>
            <h2 class="mt-5 text-lg font-semibold text-zinc-900">This guest link has expired</h2>
            <p class="mt-1.5 text-sm text-muted-foreground">Ask whoever shared it for a new one.</p>
            <p class="mt-4 text-sm text-muted-foreground">Or <a href="{{ route('reviews.new') }}" class="link">start your own review</a>.</p>
        </div>
    @else
    <div class="relative flex min-h-0 w-full flex-1 flex-col overflow-hidden bg-well lg:flex-row">
        {{-- Shared by both panes: @include passes locals down, never back up. --}}
        @php($shot = $this->activeScreenshot)
        @php($suggestionNumbers = $review->suggestionDisplayNumbers())

        {{-- A drawer that fills a phone leaves the picture no room: put it away, or its picker and pins sit on the list. --}}
        <div class="flex min-h-0 min-w-0 flex-1 flex-col max-lg:overflow-hidden" x-bind:class="{ 'max-lg:invisible': $store.rmPanel.full && $store.rmPanel.open }">
            @include('review.partials.canvas')
        </div>

        @include('review.partials.sidebar')
    </div>

    @endif
    {{-- Koati's way: act at once, offer Undo. A decision waits a few seconds
         before it reaches the agent, so it can be taken back too. --}}
    @if ($this->isOwner())
        <div
            x-data="{
                message: '',
                pending: null,
                left: 0,
                timer: null,
                plain: false,
                show(message, plain = false) {
                    this.clear();
                    this.message = message;
                    this.plain = plain;
                    this.timer = setTimeout(() => this.clear(), 12000);
                },
                decide(kind) {
                    this.clear();
                    this.pending = kind;
                    this.left = 8;
                    this.timer = setInterval(() => { if (--this.left <= 0) this.commit(); }, 1000);
                },
                commit() {
                    const kind = this.pending;
                    this.clear();
                    kind === 'approve' ? $wire.approve() : $wire.requestChanges();
                },
                undo() {
                    const deciding = this.pending;
                    this.clear();
                    if (! deciding) $wire.undo();
                },
                {{-- Keys, Linear-style: A approves, C asks for changes (both keep
                     the undo window), J/K step through marks. Never while typing. --}}
                {{-- Read from the page when a key is pressed, not when this first rendered:
                     marks come and go, and the review can be decided, without a reload. --}}
                get marks() {
                    return Array.from(document.querySelectorAll('[data-mark-order]')).map((el) => Number(el.dataset.markOrder));
                },
                key(e) {
                    if (e.metaKey || e.ctrlKey || e.altKey || e.target.closest('input, textarea, select, [contenteditable]')) return;
                    {{-- A new mark's note or a dialog is open: its keys are its own, never a decision. --}}
                    if (document.querySelector('.rm-note-composer, dialog[open]')) return;
                    const open = !! document.querySelector('[data-open-for-feedback]');
                    if (open && e.key === 'a') { e.preventDefault(); this.decide('approve'); }
                    else if (open && e.key === 'c') { e.preventDefault(); this.decide('changes'); }
                    else if ((e.key === 'j' || e.key === 'k') && this.marks.length) {
                        e.preventDefault();
                        const at = this.marks.indexOf($store.rmFocus?.mark);
                        const next = e.key === 'j' ? Math.min(at + 1, this.marks.length - 1) : Math.max(at - 1, 0);
                        $store.rmFocus.open(this.marks[at === -1 ? 0 : next], 'key', false);
                    }
                },
                clear() {
                    clearTimeout(this.timer);
                    clearInterval(this.timer);
                    this.timer = null;
                    this.message = '';
                    this.pending = null;
                },
            }"
            x-on:undoable.window="show($event.detail.message)"
            x-on:rm-toast.window="show($event.detail.message, true)"
            x-on:rm-decide.window="decide($event.detail.kind)"
            x-on:keydown.window="key($event)"
            x-on:beforeunload.window="if (pending) { $event.preventDefault(); $event.returnValue = ''; }"
            x-show="message || pending"
            x-cloak
            x-transition:enter="transition duration-200 ease-[cubic-bezier(0.23,1,0.32,1)]"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:leave="transition duration-150"
            x-transition:leave-end="opacity-0"
            class="pointer-events-none fixed inset-x-0 top-16 z-[70] flex justify-center px-4 md:top-auto md:bottom-6"
            role="status"
            aria-live="polite"
        >
            <div class="pointer-events-auto flex items-center gap-1 rounded-full bg-zinc-900 py-1.5 pl-4 pr-1.5 text-sm text-white shadow-lg shadow-black/20">
                <span x-show="! pending" x-text="message"></span>
                <span x-show="pending" class="tabular-nums" x-text="(pending === 'approve' ? 'Approving' : @js($review->isAwaitingAgent() ? 'Asking for changes' : 'Sending changes to the agent')) + ' in ' + left + 's'"></span>
                <button type="button" class="relative tap-y ml-2 rounded-full px-3 py-1 font-medium text-key transition-colors night:text-white hover:bg-white/10" x-show="pending || ! plain" x-on:click="undo()">Undo</button>
                <button type="button" x-show="pending" class="rounded-full bg-white/10 px-3 py-1 font-medium transition-colors hover:bg-white/20" x-on:click="commit()">Send now</button>
            </div>
        </div>
    @endif
</div>
</div>
