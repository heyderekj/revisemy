<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesWorkspace;
use App\Mcp\Resources\ReviewApp;
use App\Models\Annotation;
use App\Services\MarkLifecycleService;
use App\Services\ReviewService;
use App\Support\ElementTarget;
use App\Support\FeedbackText;
use App\Support\MarkAsk;
use App\Support\MarkPointing;
use App\Support\MarkSizes;
use App\Support\NormalizedArea;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\RendersApp;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Ui\Enums\Visibility;

/**
 * App-only (Visibility::App): invoked by the human through the inline review
 * UI, never by the model. Human marks are authoritative — an agent must never
 * call this to plant marks. Visibility hides it from the model's tool list;
 * the token holder is the human, matching the token-gated web review page.
 */
#[Name('add_mark')]
#[Title('Add a mark')]
#[Description('Adds the person\'s mark (M#) to a screenshot when they mark in the inline review. The agent\'s own notes go through add_findings or reply_to_marks.')]
#[RendersApp(ReviewApp::class, visibility: [Visibility::App])]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[IsReadOnly(false)]
class AddMarkTool extends Tool
{
    use ResolvesWorkspace;

    public function __construct(
        protected ReviewService $reviews,
        protected MarkLifecycleService $lifecycle,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->workspace($request);

        if ($workspace instanceof Response) {
            return $workspace;
        }

        $data = $request->validate([
            'review_id' => 'required|string',
            'screenshot_id' => 'required|integer',
            'x' => 'required|numeric|between:0,1',
            'y' => 'required|numeric|between:0,1',
            'area' => 'nullable|array',
            'area.x' => 'required_with:area|numeric|between:0,1',
            'area.y' => 'required_with:area|numeric|between:0,1',
            'area.w' => 'required_with:area|numeric|between:'.NormalizedArea::MIN_MARK_SIDE.',1',
            'area.h' => 'required_with:area|numeric|between:'.NormalizedArea::MIN_MARK_SIDE.',1',
            'element' => 'nullable|integer|min:0',
            'selector' => 'nullable|string|max:300',
            'snap' => 'nullable|boolean',
            'severity' => 'required|in:'.implode(',', Annotation::severities()),
            'body' => ['nullable', ...array_diff(FeedbackText::bodyRules(), ['required'])],
            'ask' => 'nullable|in:'.implode(',', MarkAsk::all()),
            'move_to' => 'nullable|integer|min:0',
            'move_place' => 'nullable|in:'.implode(',', array_keys(MarkAsk::PLACES)),
            'scale' => 'nullable|integer|between:'.MarkAsk::MIN_SCALE.','.MarkAsk::MAX_SCALE,
            'parts' => 'nullable|array|max:'.MarkPointing::MAX_PARTS,
            'parts.*' => 'integer|min:0',
            'strokes' => 'nullable|array|max:'.MarkPointing::MAX_STROKES,
            'words' => 'nullable|array|size:4',
            'words.*' => 'integer|min:0',
            'whole_page' => 'nullable|boolean',
            'all_sizes' => 'nullable|boolean',
            'found' => 'nullable|string|max:20',
            'example' => 'nullable|string|starts_with:data:image/|max:1000000',
            'element_references' => 'sometimes|array|max:'.ElementTarget::MAX_REFERENCES,
            'element_references.*' => 'regex:/^\d+(?::[A-Za-z ]{1,24})?$/D',
        ]);

        $review = $this->reviews->findForWorkspace($workspace, $data['review_id']);

        if (! $review) {
            return Response::error('No review with that id for this token.');
        }

        if (! $review->isOpenForFeedback()) {
            return Response::error('This review is no longer open for feedback.');
        }

        $screenshot = $review->screenshots()->whereKey($data['screenshot_id'])->first();

        if (! $screenshot) {
            return Response::error('No screenshot with that id on this review.');
        }

        if ($screenshot->captureFailed()) {
            return Response::error('Replace the failed screenshot before adding a mark.');
        }

        if (isset($data['found'])) {
            return $this->lifecycle->markProblem($screenshot, $data['found'])
                ? Response::structured($review->refresh()->toAgentPayload())
                : Response::error('That one is already marked.');
        }

        $strokes = MarkPointing::strokes($data['strokes'] ?? null);
        $parts = $strokes === [] ? MarkPointing::parts($screenshot, array_map('intval', $data['parts'] ?? [])) : [];

        $words = isset($data['words']) ? MarkPointing::words($screenshot, array_map('intval', $data['words'])) : null;
        $whole = (bool) ($data['whole_page'] ?? false);

        $ask = $data['severity'] === Annotation::SEVERITY_KEEP ? null : MarkAsk::make(
            $data['ask'] ?? null,
            $screenshot,
            isset($data['move_to']) ? (int) $data['move_to'] : null,
            $data['move_place'] ?? null,
            isset($data['element']) ? ['index' => (int) $data['element']] : null,
            isset($data['scale']) ? (int) $data['scale'] : null,
            $parts !== [],
        );
        $note = FeedbackText::sanitizeBody($data['body'] ?? '');

        if ($note === '' && $ask === null && isset($data['ask'])) {
            return Response::error('Leave a note on this spot.');
        }

        $body = MarkAsk::body($ask, $note, $data['severity'], $parts);

        try {
            $example = $this->lifecycle->storeExample($screenshot, $data['example'] ?? null);
        } catch (ValidationException) {
            return Response::error('That example isn\'t a picture I can read. Try another one.');
        }

        $target = $words['target'] ?? ElementTarget::resolve(
            $screenshot, (float) $data['x'], (float) $data['y'],
            isset($data['area']) ? array_map('floatval', Arr::only($data['area'], ['x', 'y', 'w', 'h'])) : null,
            isset($data['element']) ? (int) $data['element'] : ($data['selector'] ?? null),
        );
        $sizes = MarkSizes::for($review->screenshots, $screenshot, $whole || $strokes !== [] || ! ($data['snap'] ?? true) ? null : $target, $data['all_sizes'] ?? null);

        $mark = $this->lifecycle->createMark(
            $screenshot,
            (float) $data['x'],
            (float) $data['y'],
            $words ? MarkPointing::around($words['rects']) : (isset($data['area']) && ! $whole ? [
                'x' => (float) $data['area']['x'],
                'y' => (float) $data['area']['y'],
                'w' => (float) $data['area']['w'],
                'h' => (float) $data['area']['h'],
            ] : null),
            $data['severity'],
            $body,
            [
                'source' => Annotation::SOURCE_HUMAN,
                'element' => isset($data['element']) ? (int) $data['element'] : ($data['selector'] ?? null),
                'snap' => ! $whole && ($data['snap'] ?? true),
                ...($words ? ['target' => $words['target']] : []),
                'element_references' => ElementTarget::references($screenshot, $data['element_references'] ?? []),
                'ask' => $ask,
                'example_screenshot_id' => $example?->id,
                'pointing' => ($sizes ? ['sizes' => $sizes] : []) + match (true) {
                    $whole => ['whole' => true],
                    $words !== null => ['words' => Arr::only($words, ['quote', 'rects'])],
                    default => array_filter(['strokes' => $strokes, 'parts' => $strokes === [] ? $parts : MarkPointing::under($screenshot, $strokes)]),
                },
            ],
        );

        return Response::structured($review->refresh()->toAgentPayload())
            ->withMeta('revisemy', ['created_mark_id' => $mark->id, 'created_mark_number' => $mark->number]);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'review_id' => $schema->string()->description('The review public id')->required(),
            'screenshot_id' => $schema->integer()->description('The screenshot id from the review payload')->required(),
            'x' => $schema->number()->description('Normalized x of the mark point (0–1)')->required(),
            'y' => $schema->number()->description('Normalized y of the mark point (0–1)')->required(),
            'area' => $schema->object()->description('Optional normalized rectangle {x, y, w, h} (top-left origin)'),
            'severity' => $schema->string()->enum(Annotation::severities())->description('must-fix, nit, question, or keep')->required(),
            'element_references' => $schema->array()->items($schema->string())->description('Captured Inspect references in index:property format'),
            'body' => $schema->string()->description('The human note for this mark. Optional'),
            'ask' => $schema->string()->enum(MarkAsk::all())->description('What the person asks for without typing it'),
            'move_to' => $schema->integer()->description('For ask move or match: index of the other element, from get_shot_elements'),
            'move_place' => $schema->string()->enum(array_keys(MarkAsk::PLACES))->description('For ask move: which side of that element, or inside it'),
            'scale' => $schema->integer()->description('For ask bigger or smaller: the size it should be, in percent of now'),
            'parts' => $schema->array()->items($schema->integer())->description('Indexes of every element, in order, when the mark is on several'),
            'strokes' => $schema->array()->description('Lines drawn by hand: each a list of [x, y] points (0–1)'),
            'words' => $schema->array()->items($schema->integer())->description('The words pointed at, as [line, word, line, word] in the shot\'s list'),
            'whole_page' => $schema->boolean()->description('True when the note is about the whole page, not one place'),
            'all_sizes' => $schema->boolean()->description('Whether the mark is about this part at every captured size, or only this one. Left out, a mark on the widest size covers them all'),
            'found' => $schema->string()->description('The key of a problem the capture found, from the screenshot\'s problems, to mark it as it is'),
            'example' => $schema->string()->description('A picture that shows what the person means, as a data URL'),
            'element' => $schema->integer()->description('Optional index of the element the person picked, from get_shot_elements; the mark snaps to its box'),
            'selector' => $schema->string()->description('Optional selector of the picked element, when there is no index'),
            'snap' => $schema->boolean()->description('False keeps the mark free of any element (default true)'),
        ];
    }
}
