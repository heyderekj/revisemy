<?php

namespace App\Services;

use App\Models\Decision;
use App\Models\Project;
use App\Models\Review;
use App\Models\Workspace;
use Illuminate\Support\Str;

/**
 * Finds the project a review belongs to, and reads a project's decision
 * record back in a shape small enough to hand an agent on every call.
 */
class ProjectService
{
    /** Decisions shown inline with a review; the rest are a call away. */
    public const INLINE_DECISIONS = 8;

    /** Decisions get_project_context returns at most. */
    public const CONTEXT_DECISIONS = 40;

    /**
     * A next pass stays in its parent's project. Otherwise a review of a
     * page joins the project for that site (its host), and anything else
     * the project named after its title.
     */
    public function projectFor(Review $review): ?Project
    {
        if ($review->parent_id !== null) {
            $parentProject = Review::query()->whereKey($review->parent_id)->value('project_id');

            if ($parentProject !== null) {
                return Project::find($parentProject);
            }
        }

        $workspace = $review->workspace ?? Workspace::find($review->workspace_id);

        if (! $workspace) {
            return null;
        }

        [$key, $name] = $this->keyFor($review->page_url, $review->title);

        return $this->findOrCreate($workspace, $key, $name);
    }

    /**
     * Move a review, and every pass of its chain, into the named project.
     */
    public function assignNamed(Review $review, string $name): Project
    {
        $name = Str::limit(trim($name), 120, '');
        $project = $this->findOrCreate($review->workspace, 'name:'.Str::slug($name), $name);

        $chain = $review->chain()->pluck('id');

        Review::query()->whereIn('id', $chain)->update(['project_id' => $project->id]);
        Decision::query()->whereIn('review_id', $chain)->update(['project_id' => $project->id]);

        $review->setRelation('project', $project);
        $review->project_id = $project->id;

        return $project;
    }

    /**
     * A chain that moved to another workspace (a review started on the site,
     * then opened by an agent) joins the matching project there, and takes
     * its decisions along.
     *
     * @param  iterable<int>  $chain
     */
    public function rehome(Review $review, Workspace $workspace, iterable $chain): void
    {
        $chain = collect($chain)->all();
        [$key, $name] = $this->keyFor($review->page_url, $review->title);
        $project = $this->findOrCreate($workspace, $key, $name);

        Review::query()->whereKey($chain)->update(['project_id' => $project->id]);
        Decision::query()->whereIn('review_id', $chain)->update(['project_id' => $project->id]);
    }

    /**
     * Find a project by its public id, its name, or a page on its site.
     */
    public function find(Workspace $workspace, string $reference): ?Project
    {
        $reference = trim($reference);

        if ($reference === '') {
            return null;
        }

        $projects = $workspace->projects();

        return (clone $projects)->where('public_id', $reference)->first()
            ?? (clone $projects)->where('name', $reference)->first()
            ?? (clone $projects)->where('key', $this->keyFor($reference, $reference)[0])->first()
            ?? (clone $projects)->where('key', 'name:'.Str::slug($reference))->first();
    }

    /**
     * The key and a readable name: a page's host, or a slug of the title.
     *
     * @return array{0: string, 1: string}
     */
    public function keyFor(?string $pageUrl, ?string $title): array
    {
        $host = $pageUrl ? parse_url(str_contains($pageUrl, '://') ? $pageUrl : 'https://'.$pageUrl, PHP_URL_HOST) : null;

        if (is_string($host) && str_contains($host, '.')) {
            $host = Str::lower(preg_replace('/^www\./i', '', $host));

            return ['host:'.$host, $host];
        }

        $name = trim((string) $title) !== '' ? Str::limit(trim((string) $title), 120, '') : 'Untitled';

        return ['name:'.(Str::slug($name) ?: 'untitled'), $name];
    }

    /**
     * What an agent needs before it works on the project again.
     *
     * @return array<string, mixed>
     */
    public function context(Project $project, int $limit = self::CONTEXT_DECISIONS, bool $prioritized = false): array
    {
        $query = $project->activeDecisions();

        if ($prioritized) {
            // When only a few fit, rules and keeps come before fixes and approvals.
            $cases = collect(Decision::KIND_PRIORITY)->map(fn ($kind, $i) => "WHEN '{$kind}' THEN {$i}")->implode(' ');
            $query->reorder()->orderByRaw("CASE kind {$cases} ELSE 99 END")->latest('decided_at')->latest('id');
        }

        $decisions = $query->limit($limit)->get();
        $more = max(0, $project->activeDecisions()->count() - $limit);

        return array_filter([
            'id' => $project->public_id,
            'name' => $project->name,
            'review_count' => $project->reviews()->count(),
            'decisions' => $decisions->map(fn (Decision $decision) => $decision->toAgentArray())->values()->all(),
            'more_decisions' => $more > 0 ? $more : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * One line per project, for choosing which one to read.
     *
     * @return list<array<string, mixed>>
     */
    public function summaries(Workspace $workspace, int $limit = 20): array
    {
        return $workspace->projects()
            ->whereNull('archived_at')
            ->where(fn ($q) => $q->has('reviews')->orHas('decisions'))
            ->withCount(['reviews', 'decisions' => fn ($q) => $q->whereNull('retired_at')])
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (Project $project) => [
                'id' => $project->public_id,
                'name' => $project->name,
                'review_count' => $project->reviews_count,
                'decision_count' => $project->decisions_count,
            ])
            ->all();
    }

    /**
     * The few newest decisions, carried inside every review payload so an
     * agent starts each pass knowing them.
     *
     * @return array<string, mixed>|null
     */
    public function inline(?Project $project): ?array
    {
        if (! $project) {
            return null;
        }

        $context = $this->context($project, self::INLINE_DECISIONS, prioritized: true);

        // At most 160 characters each, so they ride along on every call; get_project_context has the full text.
        $context['decisions'] = array_map(fn (array $decision) => array_map(
            fn ($value) => is_string($value) ? Str::limit($value, 157) : $value,
            $decision,
        ), $context['decisions']);

        return $context;
    }

    /** A page as people say it: its path, or / for the home page. */
    public static function pagePath(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $path = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_PATH);

        return Str::limit(is_string($path) && $path !== '' ? $path : '/', 200, '');
    }

    protected function findOrCreate(Workspace $workspace, string $key, string $name): Project
    {
        return $workspace->projects()->firstOrCreate(['key' => $key], ['name' => $name]);
    }
}
