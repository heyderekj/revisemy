<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesWorkspace;
use App\Mcp\Resources\ReviewApp;
use App\Services\ReviewService;
use App\Support\AssistantCallback;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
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

#[Name('get_review')]
#[Title('Get the review')]
#[Description('Poll the design checkup: status, next_action, human marks in work_packets.pins (authoritative), second_opinion hints. Follow next_action — wait, apply marks + create next pass, or stop when approved. In MCP Apps hosts this renders the review inline so the human can mark and decide there.')]
#[IsReadOnly]
#[RendersApp(ReviewApp::class)]
#[IsOpenWorld(false)]
#[IsDestructive(false)]
class GetReviewTool extends Tool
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
            'id' => 'required|string',
        ]);

        $review = $this->reviews->findOrAdopt($workspace, $data['id'], AssistantCallback::forCaller($request->user()));

        if (! $review) {
            return Response::error('No review with that id for this try token. For a review started on the site, the first agent to open it keeps it. Use the owner link for a handoff. Guest links open in a browser.');
        }

        $payload = $review->toAgentPayload();
        $next = $payload['next_action'];

        return Response::make(Response::text(
            "Status: {$payload['status_label']}\n".
            "Next action: {$next['action']} — {$next['summary']}\n".
            "Review link: {$payload['review_url']}\n\n".
            json_encode(self::forText($payload), JSON_UNESCAPED_SLASHES)
        ))->withStructuredContent($payload);
    }

    /**
     * The payload as the model reads it in the text block. Each mark is in
     * work_packets.pins with its screenshot_index, so the per-screenshot
     * copies and the severity buckets (filters of the same marks, counted in
     * loop) stay in the structured content only, where the inline review
     * reads them. That keeps a poll to one copy of each mark and hint.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function forText(array $payload): array
    {
        $payload['screenshots'] = array_map(
            fn (array $shot) => Arr::except($shot, ['pins', 'second_opinion', 'second_opinion_resolved']),
            $payload['screenshots'] ?? [],
        );

        $payload['work_packets'] = Arr::only($payload['work_packets'] ?? [], ['pins', 'carried_over', 'second_opinion']);

        return $payload;
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The review id from create_review, or an owner review link someone pasted')->required(),
        ];
    }

    /**
     * The fields an agent decides on. Only these are required, so a host that
     * checks structured content against the schema never rejects a payload
     * for a field that is sometimes absent.
     *
     * @return array<string, JsonSchema>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'title' => $schema->string()->required(),
            'status' => $schema->string()->description('pending, changes_requested or approved.')->required(),
            'status_label' => $schema->string()->required(),
            'next_action' => $schema->object([
                'action' => $schema->string()->required(),
                'summary' => $schema->string()->required(),
            ])->description('What to do next. Follow it.')->required(),
            'review_url' => $schema->string()->required(),
            'board_url' => $schema->string(),
            'guest_share_url' => $schema->string()->description('Guest link for collaborators. Share only while guest_access.open is true.'),
            'guest_access' => $schema->object([
                'open' => $schema->boolean()->required(),
                'until' => $schema->string()->nullable(),
            ]),
            'pass' => $schema->integer()->required(),
            'loop' => $schema->object()->required(),
            'work_packets' => $schema->object()->description('Human marks in work_packets.pins are authoritative.'),
        ];
    }
}
