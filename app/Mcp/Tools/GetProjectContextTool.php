<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesWorkspace;
use App\Services\ProjectService;
use App\Services\ReviewService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_project_context')]
#[Title('Get project decisions')]
#[Description('Returns what people already settled on a project in this workspace: parts to keep, answered questions and approved passes, newest first, with the page and who decided. A project is found by its id, its name, a page URL on its site, or a review id. With no arguments, returns the workspace\'s projects. Decisions come only from people on the review; this tool reads them and changes nothing.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
#[IsDestructive(false)]
class GetProjectContextTool extends Tool
{
    use ResolvesWorkspace;

    public function __construct(
        protected ProjectService $projects,
        protected ReviewService $reviews,
    ) {}

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->workspace($request);

        if ($workspace instanceof Response) {
            return $workspace;
        }

        $data = $request->validate([
            'project' => 'nullable|string|max:2000',
            'page_url' => 'nullable|string|max:2000',
            'review_id' => 'nullable|string|max:2000',
        ]);

        $project = null;

        if (filled($data['review_id'] ?? null)) {
            $review = $this->reviews->findOwned($workspace, $data['review_id']);
            $project = $review?->project;
        } elseif (filled($data['project'] ?? null) || filled($data['page_url'] ?? null)) {
            $project = $this->projects->find($workspace, (string) ($data['project'] ?? $data['page_url']));
        } else {
            return Response::structured(['projects' => $this->projects->summaries($workspace)]);
        }

        if (! $project) {
            return Response::structured([
                'project' => null,
                'note' => 'No project matches yet. One starts with the first review of that site; until then nothing has been decided.',
                'projects' => $this->projects->summaries($workspace),
            ]);
        }

        return Response::structured(['project' => $this->projects->context($project)]);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('A project id or name, as get_project_context or a review payload gives it'),
            'page_url' => $schema->string()->description('A page on the project\'s site, such as https://example.com/pricing'),
            'review_id' => $schema->string()->description('A review id or owner review link; returns that review\'s project'),
        ];
    }
}
