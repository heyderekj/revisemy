<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesWorkspace;
use App\Mcp\Resources\ReviewApp;
use App\Services\ReviewService;
use App\Support\MarkBrief;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
 * App-only (Visibility::App): Copy as prompt in the inline review. The
 * sandboxed frame can't fetch /r/{token}/prompt.md, so it asks here for the
 * same text the web dialog shows (MarkBrief).
 */
#[Name('get_mark_brief')]
#[Title('Copy marks as a prompt')]
#[Description('Returns the open marks as one prompt the person can paste into another coding agent, for the inline review\'s Share menu. get_review already carries every mark.')]
#[RendersApp(ReviewApp::class, visibility: [Visibility::App])]
#[IsReadOnly]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class GetMarkBriefTool extends Tool
{
    use ResolvesWorkspace;

    public function __construct(protected ReviewService $reviews) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->workspace($request);

        if ($workspace instanceof Response) {
            return $workspace;
        }

        $data = $request->validate([
            'review_id' => 'required|string',
        ]);

        $review = $this->reviews->findForWorkspace($workspace, $data['review_id']);

        if (! $review) {
            return Response::error('No review with that id for this try token.');
        }

        // No top-level id: the inline review reads this as data, not a review.
        return Response::structured([
            'brief' => MarkBrief::for($review),
            'mark_count' => MarkBrief::workCount($review),
        ]);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'review_id' => $schema->string()->description('The review public id')->required(),
        ];
    }
}
