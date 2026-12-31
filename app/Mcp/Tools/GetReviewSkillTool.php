<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

/**
 * ReviseMy's own guidance for a focused review: what evidence to gather
 * and how to post findings. It names the community skill each focus
 * pairs with, and how the person installs it, but never fetches or relays
 * another author's instructions — the directories reject servers that
 * pull behavior from outside sources, and an installed copy is the
 * person's choice to make.
 */
#[Name('get_review_skill')]
#[Title('Get review guidance')]
#[Description('Returns ReviseMy\'s guidance for a review that focuses on UI copy, typography, motion, or comparing design variants: what evidence to gather and how to post findings. Also names the community skill that pairs with the focus and how to install it. Pass focus, or skill if the user named one. Pass neither to list the supported focuses.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
#[IsDestructive(false)]
class GetReviewSkillTool extends Tool
{
    public const ROUTING_GUIDANCE = 'For a review focused on wording or recovery messages, text rendering, motion, or comparing variants, get_review_skill returns guidance on what evidence to gather. Its focus is copy, typography, motion, or variants; pass skill instead when the user named one. It is not needed for a general review. Post only findings you observed.';

    private const FOCUSES = ['copy', 'typography', 'motion', 'variants'];

    public function handle(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'skill' => 'sometimes|required|string|max:80|prohibits:focus',
            'focus' => ['sometimes', 'required', 'string', Rule::in(self::FOCUSES)],
        ]);
        $catalog = collect(config('skills.community', []))->filter(fn (array $entry) => isset($entry['mcp']))->keyBy('mcp.id');

        if ($data === []) {
            return Response::structured(['skills' => $catalog->map(fn (array $entry) => [
                'id' => $entry['mcp']['id'],
                'review_focus' => $entry['mcp']['review_focus'],
                ...Arr::only($entry, ['name', 'author', 'focus', 'source']),
            ])->values()->all()]);
        }

        $skill = isset($data['skill'])
            ? $catalog->get(Str::slug($data['skill']))
            : $catalog->firstWhere('mcp.review_focus', $data['focus']);

        if ($skill === null) {
            return Response::error('There is no guidance for that skill. Supported skills: '.implode(', ', $catalog->keys()->all()).'.');
        }

        return Response::structured([
            'id' => $skill['mcp']['id'],
            'review_focus' => $skill['mcp']['review_focus'],
            'review_workflow' => $skill['mcp']['workflow'],
            'community_skill' => Arr::only($skill, ['name', 'author', 'focus', 'source', 'install']),
            'about_community_skill' => 'The community skill is a separate project by its author. ReviseMy does not load it. If the person has installed it, it can be used alongside this guidance; credit it in findings only when it was used.',
            'next_steps' => [
                ['tool' => 'get_review', 'when' => 'The task refers to an existing ReviseMy review.'],
                ['tool' => 'create_review', 'when' => 'The task calls for a new ReviseMy review and you have evidence to share.'],
                ['tool' => 'add_findings', 'when' => 'You have observed issues to add as suggestions to that review. Use the matching screenshot index.'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'focus' => $schema->string()->enum(self::FOCUSES)->description('copy for interface wording and recovery messages, typography for rendered text, motion for transitions and gestures, or variants for comparing design options.'),
            'skill' => $schema->string()->description('Community skill ID or display name, when the user named one. Pass either skill or focus, or neither to list supported skills.'),
        ];
    }
}
