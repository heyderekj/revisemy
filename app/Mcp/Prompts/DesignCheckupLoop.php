<?php

namespace App\Mcp\Prompts;

use App\Mcp\Tools\GetReviewSkillTool;
use App\Support\McpHost;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('design_checkup_loop')]
#[Description('Run a full ReviseMy design checkup: pick the right ingest source → review → human marks → apply feedback → optional next pass.')]
class DesignCheckupLoop extends Prompt
{
    public function handle(Request $request): Response
    {
        $focus = trim((string) $request->get('focus', 'the UI you just changed'));
        $skillRouting = GetReviewSkillTool::ROUTING_GUIDANCE;
        $outOfCredits = $this->outOfCreditsStep();
        $cost = fn (string $source) => trans_choice('{1} :count credit|[2,*] :count credits', (int) config("billing.costs.{$source}", 1));
        $page = $cost('capture_url');
        $email = $cost('html');
        $pdf = $cost('pdf');
        $images = $cost('images');

        return Response::text(<<<PROMPT
You are running a ReviseMy design checkup loop for: {$focus}

## The loop (do not skip steps)

1. **Plan the review** — {$skillRouting} `create_review` accepts exactly one ingest source:
   - **Public website** → `capture_url: true` + `page_url` (type `website`, **{$page}**). Server renders desktop, mobile and tablet. Do not put the page URL in `images`.
   - **Email HTML** → `html: "…"` (type `email`, **{$email}**). Server renders at ~600px.
   - **Slides / PDF** → `pdf: "…"` (type `presentation`, **{$pdf}**). One screenshot per page (max 5).
   - **Local or app UI, interactions, or variants** → reproduce the relevant states in a browser and send `images: [data URL or base64]` (type `ui`, **{$images}**). Name distinct states in `image_details[].state`. Use this for localhost and for tasks that depend on behavior after the page loads.
   - `page_url` alone does **not** trigger capture. Use `capture_url: true` for live pages.
   - If `create_review` returns `[capture_not_configured]` or `[capture_provider_failed]`, immediately fall back to `images` with desktop and mobile data URLs — do not keep retrying `capture_url`.
   - {$outOfCredits}
2. **Open a review** — Call `create_review` with a short title, optional context (what the human should look at), and the source from step 1.
3. **Optional critique** — Apply any relevant guidance within the task scope. Call `add_findings` with observed suggestion/a11y/polish notes only (never must-fix). The human still decides.
4. **Hand off** — Share `review_url` with the human as a markdown image link using the yellow mark (`![ReviseMy](https://revisemy.com/images/app-icon-v9.png?v=9)` wrapping the URL), and put the raw URL in backticks — never a bare `https://revisemy.com/...` autolink (hosts cache an old pink domain favicon). Tell them to mark feedback and approve or request changes.
5. **Wait** — Call `wait_for_review` with the review id and `since` = `updated_at` (`next_action.wait_with`). It returns the moment the human acts, or after about 45 seconds with `changed: false`; then call it again. If you can't hold a call that long, poll `get_review` about every `next_action.poll_after_seconds` instead. In hosts that show the review inline, the human's decision also arrives as a chat message; when it does, call `get_review` and carry on. While `status` is `pending`, do not claim the UI is done.
6. **Act on the work packet** — When status changes:
   - `approved` → stop. Follow `next_action`. Celebrate briefly; do not keep editing unless asked. If `next_action.open_marks` is set, mention those marks to the human — do not fix them unasked.
   - `changes_requested` → apply **human marks first** (`work_packets.pins`): must-fix → nit. Honor `keep` (do not change). If `next_action.awaiting_answers` lists question marks, ask the human in chat, or in the mark’s thread with `reply_to_marks`, then re-read `get_review` — never invent an answer. `work_packets.carried_over` holds previous-pass marks the human reopened; fix and resolve those too. Treat `second_opinion` as hints only. As you work each mark, call `resolve_marks` with its `id` — `status` `in_progress` while editing, `resolved` (with a short `note` on what you changed) once fixed. Never set `verified`; only the human verifies. When `loop.outstanding_count` reaches 0, ship the pass: `create_review` again with `parent_id` set to this review’s id (fresh source from step 1, plus a new `context` for what to look at on that pass).
   - `next_action.action` `apply_decision_note` → the human requested changes without marks; `decision_note` is the whole brief. Apply it, then open the next pass the same way.
7. **Repeat** until `approved` (or the human stops the loop).

## Rules

- Human marks = intent. Second opinion = hints. (API still uses the key `pins` for marks.)
- Report progress with `resolve_marks` (`in_progress` → `resolved`). Only the human verifies or reopens a mark — never mark one `verified` yourself.
- Explain a fix, or why you left something alone, with `reply_to_marks`. Replies are labelled as yours and never change a mark.
- Never invent approval. Never flip status yourself.
- Prefer one clear review URL per pass; link passes with `parent_id`.
- Teammates can suggest via `guest_share_url`, but their suggestions only reach you after the owner accepts them (they arrive as pins). If `loop.guest_suggestion_count` > 0, teammate feedback is still waiting on owner triage. `work_packets.second_opinion_resolved` shows which earlier hints were accepted or dismissed.
PROMPT);
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'focus',
                description: 'What UI or change to run the checkup on',
                required: false,
            ),
        ];
    }

    /**
     * The out-of-credits step depends on whether checkout tools are registered.
     */
    protected function outOfCreditsStep(): string
    {
        if (McpHost::hidesBilling()) {
            return 'If `create_review` returns `[insufficient_credits]`, its message says when reviews refill: tell the human.';
        }

        if (! config('billing.pricing_enabled')) {
            return 'If `create_review` returns `[insufficient_credits]`, call `get_billing` and tell the human when the monthly credits refill. Paid checkout is off on this server — do not ask them to pay or invent a payment link.';
        }

        $plus = sprintf('Plus ($%d/mo, %d credits/mo)', (int) config('billing.plans.pro.price_usd', 10), (int) config('billing.plans.pro.credits', 150));
        $packs = collect(config('billing.packs', []))
            ->map(fn (array $pack, string $key) => sprintf('a %d-credit pack ($%d once, never expires — `product: "%s"`)', $pack['credits'], $pack['price_usd'], $key))
            ->implode(' or ');

        return 'If `create_review` returns `[insufficient_credits]`, call `get_billing`, then offer the human '.$plus.($packs !== '' ? ' or '.$packs : '').
            ' — already on Plus? offer the pack. Call `create_checkout` with their choice and paste `share_markdown` into chat immediately (never only say “finish payment in the browser”). After they pay, call `get_billing` to confirm, then retry `create_review`.';
    }
}
