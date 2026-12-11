<?php

namespace App\Mcp\Tools;

use App\Exceptions\InsufficientCreditsException;
use App\Mcp\Concerns\ResolvesWorkspace;
use App\Mcp\Resources\ReviewApp;
use App\Services\ProjectService;
use App\Services\ReviewService;
use App\Support\BrandAssets;
use App\Support\McpHost;
use App\Support\ToolProgress;
use Generator;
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

#[Name('create_review')]
#[Title('Make a review')]
#[Description('Use when the person wants something visual (a web page, app screen, email or slide deck) checked, proofed, marked up or signed off before it ships, or after UI changes. Not for code or pull request review. Sends it to the person to mark up, then approve or send back. Takes exactly one source: capture_url with page_url (a public website, or page_urls for up to 5 of its pages), html (an email), pdf (slides) or images (local UI as data URLs). Returns a review_url for the person. With parent_id, it opens the next pass after they asked for changes. In hosts that support MCP Apps the review also renders inline. A website capture takes 20 to 60 seconds.')]
#[RendersApp(ReviewApp::class)]
#[IsDestructive(false)]
#[IsOpenWorld]
#[IsReadOnly(false)]
class CreateReviewTool extends Tool
{
    use ResolvesWorkspace;

    public function __construct(protected ReviewService $reviews) {}

    /**
     * A capture takes 20 to 60 seconds. When the host asks for progress, say
     * what's happening as it happens (ToolProgress); otherwise answer once.
     */
    public function handle(Request $request): Response|ResponseFactory|Generator
    {
        $token = $request->meta()['progressToken'] ?? null;

        if (is_string($token) || is_int($token)) {
            return ToolProgress::stream($token, fn () => $this->create($request));
        }

        return $this->create($request);
    }

    protected function create(Request $request): Response|ResponseFactory
    {
        $workspace = $this->workspace($request);

        if ($workspace instanceof Response) {
            return $workspace;
        }

        $data = $request->validate([
            'title' => 'required|string|max:160',
            'context' => 'nullable|string|max:5000',
            'type' => 'nullable|string|in:ui,website,presentation,email',
            'page_url' => 'nullable|string|max:2048',
            'webhook_url' => 'nullable|string|max:2048',
            'parent_id' => 'nullable|string',
            'project' => 'nullable|string|max:120',
            'images' => 'nullable|array|min:1|max:5',
            'images.*' => 'required|string',
            'image_details' => 'nullable|array|max:5',
            'image_details.*' => 'nullable|array',
            'image_details.*.dpr' => 'nullable|numeric|between:0.5,4',
            'image_details.*.elements' => 'nullable',
            'image_details.*.state' => 'nullable|string|max:80',
            'capture_url' => 'nullable|boolean',
            'page_urls' => 'nullable|array|min:1|max:'.ReviewService::MAX_PAGES,
            'page_urls.*' => 'string|max:2048',
            'sizes' => 'nullable|array|min:1|max:3',
            'sizes.*' => 'string|in:desktop,tablet,phone',
            'pdf' => 'nullable|string',
            'html' => 'nullable|string|max:500000',
        ], [
            'title.required' => 'Give the review a short title — what should they look at?',
        ]);

        try {
            $review = $this->reviews->createFromRequest($workspace, Arr::except($data, ['project']));
        } catch (InsufficientCreditsException $e) {
            return McpHost::hidesBilling()
                ? Response::make(Response::error($e->refillMessage()))->withStructuredContent($e->refillPayload())
                : Response::make(Response::error($e->getMessage()))->withStructuredContent($e->payload());
        } catch (ValidationException $e) {
            return Response::error(collect($e->errors())->flatten()->first() ?? 'Could not create the review.');
        }

        if (filled($data['project'] ?? null) && empty($data['parent_id'])) {
            app(ProjectService::class)->assignNamed($review, $data['project']);
        }

        $payload = $review->toAgentPayload();
        $passLabel = $payload['pass'] > 1 ? " (pass {$payload['pass']})" : '';
        $url = $payload['review_url'];
        $share = BrandAssets::markdownShareLink($url);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $truncated = collect($payload['screenshots'] ?? [])->first(fn ($shot) => ($shot['meta']['truncated'] ?? false) === true);
        $pagesNote = $truncated
            ? 'Only the first '.count($payload['screenshots']).' of '.$truncated['meta']['total_pages'].' PDF pages were rendered — split the deck to review the rest.'."\n\n"
            : '';
        $captureNote = $this->captureNote($payload);

        return Response::make(Response::text(
            "Review created{$passLabel} — waiting on the human.\n\n".
            "Review link (always share this with the human, even if the board also rendered inline):\n{$url}\n\n".
            $captureNote.
            $pagesNote.
            "Hosts that support MCP Apps also render the board in this chat. Every other host only has this link. Do not finish the turn without it.\n\n".
            "Loop: share the link → human marks + decides → you poll get_review → follow next_action.\n\n".
            "Optional: call add_findings (suggestion/a11y/polish) before sharing.\n\n".
            "{$share}\n\n".
            "Then poll get_review with id `{$payload['id']}`.\n\n".
            "```json\n{$json}\n```"
        ))->withStructuredContent($payload);
    }

    /**
     * A failed capture still opens the review, with a blank placeholder shot,
     * so the human gets a link. The agent has to hear that it failed, or it
     * shares a review with nothing on it.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function captureNote(array $payload): string
    {
        $notes = [];
        foreach ($payload['screenshots'] as $shot) {
            $quality = $shot['capture_quality'];
            if (($quality['status'] ?? null) === 'failed') {
                $reason = $shot['meta']['capture_error'] ?? 'Capture failed.';
                preg_match('/\[(capture_[a-z_]+)\]\s*(.*)/s', $reason, $failure);
                $tag = isset($failure[1]) ? "[{$failure[1]}] " : '';
                $detail = $failure[2] ?? $reason;
                $notes[] = "{$tag}Capture failed for {$shot['label']}. {$detail} Call add_screenshot with id `{$payload['id']}` and replace_id {$shot['id']} before sharing the link.";
            } elseif (($quality['status'] ?? null) === 'partial') {
                $notes[] = "{$shot['label']}: {$quality['message']} Verify or recapture it before treating missing content as a design issue.";
            }
        }

        return $notes === [] ? '' : implode("\n", $notes)."\n\n";
    }

    /**
     * A source's cost from config/billing.php, as the schema says it. Empty
     * on hosts that keep billing out of apps (McpHost).
     */
    protected function cost(string $source): string
    {
        if (McpHost::hidesBilling()) {
            return '';
        }

        $credits = (int) config("billing.costs.{$source}", 1);

        return ' Costs '.$credits.' '.($credits === 1 ? 'credit' : 'credits').'.';
    }

    /** The capture's cost is per page, said only where costs are. */
    protected function perPage(): string
    {
        return McpHost::hidesBilling() ? '' : ' Costs '.(int) config('billing.costs.capture_url', 5).' credits per page.';
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Short title for this pass.')->required(),
            'context' => $schema->string()->description('What the person should look at on this pass. Each pass has its own focus, so write it fresh rather than repeating the last one.'),
            'type' => $schema->string()
                ->enum(['ui', 'website', 'presentation', 'email'])
                ->description('What kind of content this is: ui (default), website, presentation (slides) or email. Sets the second-opinion lens: emails get CTA, dark-mode and client checks, slides get density checks, websites get above-the-fold and responsive checks. A follow-up pass inherits the parent\'s type.'),
            'page_url' => $schema->string()->description('The live page\'s URL. With capture_url true, ReviseMy captures it at desktop, tablet and phone sizes; a follow-up pass defaults to the parent\'s page_url. With images, html or pdf it is only a label and captures nothing.'),
            'webhook_url' => $schema->string()->description('Optional https URL that receives a POST when the person decides (event review.decided, HMAC-signed with the review token), so a pipeline can wait on approval. A follow-up pass inherits it.'),
            'parent_id' => $schema->string()->description('The previous pass\'s review id, to open the next pass after changes were requested.'),
            'project' => $schema->string()->description('Optional project name, so reviews of the same work share one decision record. Without it, a review joins the project for its page_url\'s site, or one named after its title; a follow-up pass stays in its parent\'s project.'),
            'images' => $schema->array()
                ->items($schema->string()->description('A screenshot as an https image URL, a data URL or base64. Not a page URL.'))
                ->min(1)
                ->max(5)
                ->description('1 to 5 screenshots of local or in-app UI, as data URLs or base64. The source for anything on localhost, which remote capture can\'t reach.'.$this->cost('images')),
            'image_details' => $schema->array()
                ->items($schema->object()->description('{dpr, elements, state} for the image at the same position. state is an optional label such as Mobile menu open.'))
                ->max(5)
                ->description('Optional, one per image in the same order. dpr: device pixels per CSS px (2 for a retina screenshot). elements: the result of running '.url('/capture/elements.js').' with page.evaluate in the browser that took the screenshot, right after a full-page shot at the top of the page. state: the same name on each pass lets the person compare. For menus, forms and signed-in pages, '.url('/capture/states.mjs').' captures named states from an existing Playwright or Puppeteer page.'),
            'capture_url' => $schema->boolean()
                ->description('Capture page_url on ReviseMy\'s servers at desktop, tablet and phone sizes (or those named in sizes), sharp at 2×. Public URLs only. If capture is unavailable or fails, the error names [capture_not_configured] or [capture_provider_failed], and images is the fallback.'.$this->cost('capture_url')),
            'page_urls' => $schema->array()
                ->items($schema->string())
                ->min(1)
                ->max(ReviewService::MAX_PAGES)
                ->description('With capture_url, up to '.ReviewService::MAX_PAGES.' pages of a site to capture into one review, in order, such as a whole sign-up flow. Takes the place of page_url. Each page is its own capture, so a review of several pages takes longer: pick sizes to keep it quick. A follow-up pass with neither page_url nor page_urls recaptures the same pages.'.$this->perPage()),
            'sizes' => $schema->array()
                ->items($schema->string()->enum(['desktop', 'tablet', 'phone']))
                ->min(1)
                ->max(3)
                ->description('With capture_url, which sizes to capture: desktop, tablet, phone. All three when left out. Fewer sizes capture faster; a follow-up pass on the same page keeps the sizes it asks for.'),
            'pdf' => $schema->string()
                ->description('A PDF as an https URL or base64, up to 20 MB and 150 pages. The review opens it as searchable pages the person can mark. type defaults to presentation.'.$this->cost('pdf')),
            'html' => $schema->string()
                ->description('The raw HTML of an email, rendered about 600px wide like a mail client. type defaults to email. If rendering is unavailable, the error names [capture_not_configured] or [capture_provider_failed], and images is the fallback.'.$this->cost('html')),
        ];
    }
}
