<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientCreditsException;
use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\MarkLifecycleService;
use App\Services\ReviewService;
use App\Services\ReviewWaiter;
use App\Services\SecondOpinionService;
use App\Support\AssistantCallback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $request->user()->workspace;

        $data = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', Review::LIST_STATUSES)],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $reviews = $workspace->reviews()
            ->when(! $request->boolean('include_archived'), fn ($q) => $q->unarchived())
            ->when($data['status'] ?? null, fn ($q, string $status) => $q->withStatus($status))
            ->latest()
            ->limit(20)
            ->with(['screenshots.annotations', 'parent'])
            ->get()
            ->map(fn (Review $review) => $review->toListSummary())
            ->values();

        return response()->json([
            'reviews' => $reviews,
            'count' => $reviews->count(),
        ]);
    }

    public function store(Request $request, ReviewService $reviews): JsonResponse
    {
        $this->throttle($request, 'create-review', 30);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'context' => ['nullable', 'string', 'max:5000'],
            'type' => ['nullable', 'string', 'in:ui,website,presentation,email'],
            'page_url' => ['nullable', 'string', 'max:2048'],
            'webhook_url' => ['nullable', 'string', 'max:2048'],
            'parent_id' => ['nullable', 'string'],
            'images' => ['nullable', 'array', 'min:1', 'max:5'],
            'images.*' => ['required'],
            // Per image, same order: its DPR and the page's element map (an
            // object, or JSON text in a multipart form). Maps are cleaned by
            // ElementMap when stored.
            'image_details' => ['nullable', 'array', 'max:5'],
            'image_details.*' => ['nullable', 'array'],
            'image_details.*.dpr' => ['nullable', 'numeric', 'between:0.5,4'],
            'image_details.*.elements' => ['nullable'],
            'image_details.*.state' => ['nullable', 'string', 'max:80'],
            'capture_url' => ['nullable', 'boolean'],
            'page_urls' => ['nullable', 'array', 'min:1', 'max:'.ReviewService::MAX_PAGES],
            'page_urls.*' => ['string', 'max:2048'],
            'sizes' => ['nullable', 'array', 'min:1', 'max:3'],
            'sizes.*' => ['string', 'in:desktop,tablet,phone'],
            'pdf' => ['nullable', 'string'],
            'html' => ['nullable', 'string', 'max:500000'],
        ]);

        try {
            $review = $reviews->createFromRequest($request->user()->workspace, $data);
        } catch (InsufficientCreditsException $e) {
            return response()->json($e->payload(), 402);
        }

        return response()->json($review->toAgentPayload(), 201);
    }

    /**
     * By id, or by the token from a review link started on the site — the
     * same handoff get_review does over MCP.
     */
    public function show(Request $request, string $publicId, ReviewService $reviews): JsonResponse
    {
        $review = $reviews->findOrAdopt($request->user()->workspace, $publicId, AssistantCallback::forCaller($request->user()));

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        return response()->json($review->toAgentPayload());
    }

    /**
     * Hold until the person acts on the review, then answer with the record;
     * wait_for_review over REST.
     */
    public function wait(Request $request, string $publicId, ReviewService $reviews, ReviewWaiter $waiter): JsonResponse
    {
        $review = $reviews->findForWorkspace($request->user()->workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        $data = $request->validate(['since' => ['nullable', 'date']]);
        $changed = $waiter->until($review, $waiter->since($review, $data['since'] ?? null));

        return response()->json(['changed' => $changed] + $review->fresh()->toAgentPayload());
    }

    public function addScreenshot(Request $request, string $publicId, ReviewService $reviews): JsonResponse
    {
        $this->throttle($request, 'add-screenshot', 60);

        $review = $reviews->findForWorkspace($request->user()->workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        $data = $request->validate([
            'image' => ['required'],
            'dpr' => ['nullable', 'numeric', 'between:0.5,4'],
            'elements' => ['nullable'],
            'state' => ['nullable', 'string', 'max:80'],
            'replace_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $reviews->addScreenshot(
            $review,
            $data['image'],
            isset($data['dpr']) ? (float) $data['dpr'] : null,
            ReviewService::elementsFrom($data['elements'] ?? null),
            $data['state'] ?? null,
            isset($data['replace_id']) ? (int) $data['replace_id'] : null,
        );

        return response()->json($review->fresh(['screenshots.annotations', 'screenshots.findings'])?->toAgentPayload());
    }

    public function addFindings(Request $request, string $publicId, ReviewService $reviews, SecondOpinionService $opinions): JsonResponse
    {
        $this->throttle($request, 'add-findings', 60);

        $review = $reviews->findForWorkspace($request->user()->workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        $data = $request->validate([
            'findings' => ['required', 'array', 'min:1', 'max:20'],
            'findings.*.body' => ['required', 'string', 'max:2000'],
            'findings.*.severity' => ['nullable', 'string', 'in:suggestion,a11y,polish'],
            'findings.*.screenshot_index' => ['nullable', 'integer', 'min:0'],
            'findings.*.related_pin' => ['nullable', 'integer', 'min:1'],
            'findings.*.area' => ['nullable', 'array'],
        ]);

        $opinions->addAgentFindings($review, $data['findings']);

        return response()->json($review->fresh(['screenshots.annotations', 'screenshots.findings'])?->toAgentPayload(), 201);
    }

    public function resolveMarks(Request $request, string $publicId, ReviewService $reviews, MarkLifecycleService $lifecycle): JsonResponse
    {
        $this->throttle($request, 'resolve-marks', 120);

        $workspace = $request->user()->workspace;
        $review = $reviews->findForWorkspace($workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        if ($review->effectiveStatus() !== Review::STATUS_CHANGES_REQUESTED) {
            return response()->json([
                'message' => 'You can only resolve marks after the human requests changes.',
                'status' => $review->effectiveStatus(),
            ], 422);
        }

        $data = $request->validate([
            'marks' => ['required', 'array', 'min:1', 'max:50'],
            'marks.*.id' => ['required', 'integer'],
            'marks.*.status' => ['nullable', 'string', 'in:in_progress,resolved'],
            'marks.*.note' => ['nullable', 'string', 'max:2000'],
            'marks.*.after_image' => ['nullable', 'string'],
            'marks.*.reply' => ['nullable', 'string', 'max:2000'],
        ]);

        ['updated' => $updated, 'skipped' => $skipped] = $lifecycle->applyAgentUpdates($review, $data['marks']);

        if ($updated->isEmpty()) {
            return response()->json([
                'message' => 'No marks were updated — see skipped for why each one was refused.',
                'skipped' => $skipped,
            ], 422);
        }

        return response()->json([
            'updated' => $updated->count(),
            // Named so a partial batch cannot be mistaken for a complete one.
            'skipped' => $skipped,
            'review' => $review->fresh(['screenshots.annotations', 'screenshots.findings', 'parent.screenshots.annotations'])?->toAgentPayload(),
        ]);
    }

    public function replyToMarks(Request $request, string $publicId, ReviewService $reviews, MarkLifecycleService $lifecycle): JsonResponse
    {
        $this->throttle($request, 'reply-marks', 120);

        $review = $reviews->findForWorkspace($request->user()->workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        if (! in_array($review->effectiveStatus(), [Review::STATUS_PENDING, Review::STATUS_CHANGES_REQUESTED], true)) {
            return response()->json([
                'message' => 'Replies are only open while the review is pending or has changes requested.',
                'status' => $review->effectiveStatus(),
            ], 422);
        }

        $data = $request->validate([
            'replies' => ['required', 'array', 'min:1', 'max:20'],
            'replies.*.id' => ['required', 'integer'],
            'replies.*.body' => ['required', 'string', 'max:2000'],
        ]);

        ['replied' => $updated, 'skipped' => $skipped] = $lifecycle->replyAsAgent($review, $data['replies']);

        if ($updated->isEmpty()) {
            return response()->json([
                'message' => 'No replies were posted — see skipped for why each one was refused.',
                'skipped' => $skipped,
            ], 422);
        }

        return response()->json([
            'posted' => $updated->count(),
            'skipped' => $skipped,
            'review' => $review->fresh()?->toAgentPayload(),
        ]);
    }

    public function requestSecondOpinion(Request $request, string $publicId, ReviewService $reviews, SecondOpinionService $opinions): JsonResponse
    {
        $this->throttle($request, 'second-opinion', 30);

        $review = $reviews->findForWorkspace($request->user()->workspace, $publicId);

        if (! $review) {
            return response()->json(['message' => 'Review not found for this try token.'], 404);
        }

        $data = $request->validate([
            'screenshot_index' => ['nullable', 'integer', 'min:0'],
        ]);

        $count = $opinions->requestForReview(
            $review,
            array_key_exists('screenshot_index', $data) ? (int) $data['screenshot_index'] : null,
        );

        return response()->json([
            'queued' => $count,
            'review' => $review->fresh(['screenshots.annotations', 'screenshots.findings'])?->toAgentPayload(),
        ]);
    }

    protected function throttle(Request $request, string $action, int $maxAttempts): void
    {
        $key = $action.':'.$request->user()->id;

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            abort(429, 'Slow down — too many reviews from this token right now.');
        }

        RateLimiter::hit($key, 60);
    }
}
