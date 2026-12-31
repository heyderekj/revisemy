# Connectors & packaging (post-v1)

ReviseMy’s product surface is **MCP tools** (`create_review`, `get_review`, `list_reviews`, `add_screenshot`) plus a thin REST API. Plugins and marketplace listings are install UX on top of the same Cloud-hosted (or self-hosted) endpoint.

## Today (v1)

| Host | How |
|------|-----|
| **Claude (web, desktop, phone)** | Customize → Connectors → Add custom connector with the URL → **Connect** (OAuth, makes a try workspace) — inline review via MCP Apps |
| **ChatGPT** | Settings → Connectors → custom connector with the URL → **Connect** (OAuth only; the app takes no key) |
| **Cursor / VS Code** | One-click deep links (`App\Support\InstallLinks`), then sign in — VS Code renders the review inline |
| **Claude Code** | `claude mcp add --transport http revisemy <url>`, then `/mcp` to sign in — agent shares `review_url` |
| **Grok** | grok.com/connectors → New Connector → Custom, paste the URL, click Connect (OAuth; the form has no token field). Grok does not render MCP Apps, so the agent must paste `review_url` in the chat. The CLI can still send a try token as a Bearer header |
| **Muse** | Get a try token, then paste the full prompt on the connect page. It includes the address, bearer token, and the checkup loop. Signing in inside Muse is still rough |
| **Codex** | `[mcp_servers.revisemy]` in `~/.codex/config.toml` with `bearer_token_env_var` |
| **Any MCP client** | HTTP MCP at `/mcp/revisemy`: OAuth, or a Bearer try token |
| **REST-only agents** | `/api/reviews` with Sanctum Bearer token |

## When assistants use ReviseMy

MCP has no keyword triggers: the model picks a tool from its description and the server's instructions. `App\Support\AssistantPhrases::WHEN` opens the instructions with when ReviseMy fits (something visual to judge before it ships) and when it doesn't (code or PR review), and `create_review`'s description leads with the same. A workspace adds its own words both ways on **Your reviews** (`⚡review-phrases`), stored in `workspaces.assistant_phrases` and added, quoted, to the instructions for that workspace's sessions. Hosts read instructions when a chat starts, so a change applies to the next chat. The `check_page` prompt (url, optional focus) starts a review of one live page from a host's prompt menu; `design_checkup_loop` covers the whole loop.

## Inline review (MCP Apps)

`create_review` and `get_review` declare a `ui://revisemy/review-app` resource ([MCP Apps](https://modelcontextprotocol.io/extensions/apps/overview)). Hosts that support the extension (Claude web/desktop, Copilot, Goose, …) render the review inline in a sandboxed iframe — the human loop (mark, reply, react, verify, decide) plus a board view and guest link sharing, without leaving the chat. Guest expiry and rotation, drag-and-drop columns, and second-opinion triage are available on `review_url` / `board_url`.

- **Screenshot view**: marks and second-opinion hints overlaid on the shots; click a spot or drag a box to leave a mark; open a mark for the focus-cropped detail (same `MarkFocus` crop as the web board sheet).
- **Board view**: marks grouped Open → In progress → Resolved → Verified (including previous-pass marks), with a mark detail panel, replies, reactions, and verify / reopen.
- **Share** refreshes the guest link and shows when it expires. Select the URL to copy it manually if the host blocks the clipboard. **Manage link on the web** opens the sharing settings.
- **Decision bar**: approve / request changes with an optional note (`h-8` controls aligned with web Flux `size="sm"`). Like the web, a decision waits 8 seconds with **Undo** and **Send now** before it goes. Once decided, **Reopen for review** sets it back to pending on the latest pass (`decide_review` with `pending`, `Review::canChangeStatus()`).
- **While the review is made**: the host sends the call's arguments (`ui/notifications/tool-input`) before the result, so the board says what it's capturing (page host, which viewports) with an elapsed timer instead of a blank loading line. A failed call shows the tool's error, and a cancelled one says so. Hosts that send a `progressToken` also get `notifications/progress` from `create_review` for each step: opening the page, each viewport, saving (`App\Support\ToolProgress`). Without a token the call answers once, in JSON, as before.
- A **Refresh** control plus a slow auto-poll while the review is `pending` or `changes_requested`, so the board updates as the agent resolves marks. The poll pauses while the review is off-screen or the tab is hidden.
- **Hand back on decide** (`ui/message`): approving or asking for changes posts one short message into the chat as the person ("I asked for changes on Pricing page, pass 2: 3 marks to fix. Go ahead."), so the agent starts now. If the host doesn't answer within a few seconds, the review says "Tell your agent in the chat to carry on."
- **Model context** (`ui/update-model-context`): after any real change, the review replaces what the agent knows: id, title, pass, status, open marks and which wait on a reply. It never starts a turn.
- **Full screen** (`ui/request-display-mode`): a Full screen control where `hostContext.availableDisplayModes` includes it; on `platform: mobile` starting a mark asks for it. Full screen uses Whole page fit and pads by `safeAreaInsets`.
- **Size and teardown**: the review reports its height (`ui/notifications/size-changed`) and stops its timers on `ui/resource-teardown`.
- **One live copy**: every `get_review` leaves another copy in the chat. Copies share an origin, so they compare the `snapshot_at` of their first result over a `BroadcastChannel`; older ones fold to a one-line card and stop polling and updating context.

- Each mark's **timeline**: who marked it, every step after (started, resolved with an after image, reopened, verified) and every comment, with the agent's labelled **Agent**. "Talk only" folds the bare steps away. The owner can reply and react from the same card.

These are backed by the app-only `add_mark`, `add_comment`, `set_comment_reaction`, `decide_review`, `verify_mark`, `get_shot_elements` and `get_mark_brief` tools. Hosts without MCP Apps (Grok, Claude Code CLI) ignore the UI metadata. `create_review` and `get_review` still return `review_url` as plain text, and the agent must paste that link. The loop is unchanged.

### MCP ↔ web parity checklist

When changing review/board chrome, ship the matching update in `resources/views/mcp/review-app.blade.php` in the **same PR**.

| Keep aligned | Source of truth |
|--------------|-----------------|
| Marker / status / severity colors & labels | `Annotation::markerClass()`, `statusBadgeClass()`, `severityLabels()`, `statusLabels()` |
| Board column labels & empty copy | `Annotation::boardColumnMeta()` |
| Mark focus crop | `MarkFocus` → pin `focus_preview` in `Review::markToArray()` |
| Opening a mark: click its pin, chip, card or board card to see the crop, feedback, suggested copy, answer, element, before/after and timeline | `components/mark-detail` (review page popover, board sheet) on the web; `mcp/partials/mark-detail` inline. A `?mark=` link opens one on the web. The review page popover sits beside its mark, so there the words lead and the crop, the element and Inspect are folded under Details. |
| Shot display size (width ÷ DPR, so 2× captures stay sharp) | `Screenshot::pixelRatio()` on the board; `shotFrameStyle()` reads `meta.dpr` inline |
| The Agent tag on the agent's notes, statuses, after images, replies and findings | `x-agent-tag` (`Annotation::TONES['agent']`), used by both |
| Canvas controls: viewport picker, collapsible brief, fit width / whole page / actual size | `review.partials.canvas` and its `setFit()` on the web; `setFit()` and `shotFrameStyle()` inline |
| Control height | Web Flux `size="sm"` (`h-8`) |
| Header: the title, then one quiet line with the pass and the live page's domain as a link (no separate "Open live site" row); a status shows for the capture only when something is off; view switches as a chip-coloured track with the active segment raised, and the size picker in a track of its own | `review.partials.header` (with `x-review-board-switch`, shared with the board) + the canvas toolbar in `review.partials.canvas` on the web; the header block at the top of the inline review |
| Mark timeline: steps and comments, who did each, "Talk only" | `App\Support\MarkTimeline` → pin `timeline`; `components/mark-timeline` on the web, `mcp/partials/mark-timeline` inline |
| Who did it: the Agent / You / guest pills | `Annotation::ACTOR_PILLS`; `components/who-pill` on the web |
| Element picking: hover outline, click snaps, Alt-click for a spot, drag matches, Snap toggle, Wider, Inspect, the element chip on marks | `resources/js/element-pick.js` (one hit-test; inlined as source in the inline review), `App\Support\ElementTarget`, `components/element-chip` + `element-inspect` on the web, `mcp/partials/element-chip` + `element-inspect` inline, chip colour `Annotation::ELEMENT_CHIP`. Inspect rows attach the selected property and its captured value as removable chips on a mark or reply. The agent receives the property and its element snapshot in `element_references`. The inline review gets the element list from the app-only `get_shot_elements`, because its sandbox can't fetch it. |
| Touch: a finger scrolls and opens marks, Mark turns the next drag or tap into a mark (then turns itself off), 44px hit areas on point marks | `marking` / `coarse` in the canvas (`review.partials.canvas`) on the web; `marking` / `coarse` and `startDraw()` inline |
| Marks list: every shot's marks in one list, fixes to check first, then open, in progress, with verified marks folded under Done. A card names its status only once it has moved past Open | `Annotation::LIST_ORDER` / `listRank()`; `listedMarks()` and `review.partials.sidebar` on the web, `listPins()` / `donePins()` inline |
| Replying on a mark: the reply box is always under an open mark, and Enter sends it (Shift+Enter for a new line). One box holds the words, Request feedback and the send button | `review.partials.mark-actions` on the web, `mcp/partials/mark-detail` inline |
| The card for a new mark: a note, then one row with the kind of mark, Ask for…, the dots and Save mark. Each button opens its choices above the row, one set at a time. The dots hold what the mark is on (with Wider and Use area), the sizes it covers, Show an example and Inspect. A note is never required: a mark saved without one says what its kind does | `components/mark-options`, shared by both; `Annotation::wordless()` through `MarkAsk::body()`, for the web and `add_mark` |
| Quick asks on a new mark, in one row: Remove, Move, and minus and plus for Size and Room (`MarkAsk::STEPS`), with no words needed. Move puts the note away until the person points at where the part goes | `App\Support\MarkAsk` (labels, sides, the sentence that opens the mark's body, the pin's `ask`), `components/mark-ask-picker`, and `drop()` / `arrow()` in `resources/js/element-pick.js`, shared by both |
| The tool strip: one slot for the tool in hand, which fans out the others (Point, Several or Shift-click, Move, Put inside, Match, Size, Draw) to swap in, with Whole page and Snap beside it, and the bar that says what the tool in hand is waiting for. Put inside and Match start here, not in the note. A mark on several parts asks for Remove, Line up, In order or Match | `components/mark-tools` and `components/mark-ask-picker`, shared by both; `App\Support\MarkPointing` (parts and drawn lines) and `MarkAsk`; `setTool()` / `useTool()` in the canvas on the web and inline |
| Words and whole page: dragging across words marks just those (the shot's `lines` in the element map), and Whole page leaves a note with no box | `rmPick.words()` in `resources/js/element-pick.js`, `MarkPointing::words()`; `startWords()` / `startWholePage()` on the web, `openWords()` and `composer.whole` inline |
| An example with a note: a picked, pasted or dropped picture, kept as a `KIND_EXAMPLE` screenshot | `components/mark-example` and `resources/js/example-picture.js`, shared by both; `MarkLifecycleService::storeExample()` |
| The agent's question with answers to tap (`reply_to_marks` `options`), and "Needs your answer" on the mark's card | `components/mark-question` on the web, `mcp/partials/mark-timeline` inline; `Annotation::needsAnswer()` |
| Found on this page: what the capture found broken, at the top of the hints, each with Mark it | `App\Support\PageProblems` → screenshot `problems`; `review.partials.problems` on the web, `shotProblems()` inline |
| Sizes: a mark covers its part at every size, or only one; a mark made on another size shows dashed | `App\Support\MarkSizes` → pin `sizes`, `also_at`; `review.partials.size-mark` on the web, `coveringPins()` inline |
| What a mark draws on the picture beyond its box: numbered parts, ink, the line or part it goes to, the size it's pulled to | `components/mark-drawing`, shared by both; `MarkPointing::drawing()` on the web, `pinDrawing()` inline, `MarkCrop` for the picture the agent looks at |
| The kind of mark: four presses, Must fix, Nice to have, Question, Keep this (guests too) | `Annotation::severityLabels()`, `components/mark-type-picker`, shared by both |
| The kind of mark guessed from the note's words: praise alone is a keep, a polite request (“Can we…”) is a fix, a real question waits for an answer | `resources/js/mark-type.js`, inlined as source in the inline review |
| Hints: guest suggestions above the second opinion | `visibleHints()` on the web, `allFindings()` inline (numbers keep the server's order) |
| Review status: the 8-second undo on a decision, reopening on the latest pass | `ReviewService::setStatus()`, `Review::canChangeStatus()`; `review.partials.status-menu` on the web |
| Send to your agent: with open marks it leads the decision and Approve steps back; Copy prompt gives the open marks as one prompt for any coding agent, most important first, with each mark's words, element, answer and a signed picture link | `App\Support\MarkBrief`; Copy prompt in the Send to your agent sheet on the web (`review.partials.handoff` + `components/handoff-actions`), beside the decision and under Share inline through the app-only `get_mark_brief`, because its sandbox can't fetch `/r/{token}/prompt.md` |

| The project's decisions: rules, and what people kept, answered, verified as fixed and approved, for this page or all, newest first, with who and which pass | `ProjectService::context()` / `inline()` → payload `project`; on the web a pill at the canvas's bottom right that grows into a floating panel (`review.partials.decisions-dock`, owners, mouse and trackpad), inline a Decisions chip beside Share that opens the same list under the controls. Labels are `Decision::KIND_LABELS`. Adding and retiring rules is web only for now. |
| Personal feedback requests | Share or an open mark starts a request on the web. The inline Share and mark detail open the same form through the review link. |

**Web only:** All sizes (every size side by side) and changing a saved mark's sizes, guest-link expiry, rotation, and comment settings, creating and managing personal feedback requests, the Send to your agent sheet (Open in Claude, ChatGPT or Cursor, and the wait for an agent to take a review started at `/new`), the guests’ welcome line, “I’m done” and “Start your own review” link, the owner’s “… is done” line for guests who finished, link previews for pasted review links, the “Your reviews” link in the header, drag-and-drop column moves, second-opinion accept/dismiss/refresh, title edit, Echo realtime, the Live view (the page's captured code in a sandboxed frame; MCP hosts already run the inline review in a sandboxed frame and don't allow another inside it), switching an approved review straight to changes requested (and back), archiving (both are list chores for “Your reviews”), and the phone layout around the shot: the dock under it (mark chips, All, the decision), the list as a bottom sheet that can fill the screen and follows a pull on its head, pulling a mark or a note down to put it away, sheets that sit on the keyboard (`resources/js/touch.js`), opening on the Mobile capture, the screenshot steppers, placement magnifier, and pinch zoom. The inline review lives inside a chat that already lays itself out for phones.

The seven app tools (`add_mark`, `add_comment`, `set_comment_reaction`, `decide_review`, `verify_mark`, `get_shot_elements`, `get_mark_brief`) are marked `Visibility::App`, so the model does not see them in its tool list. Any holder of the Sanctum token can invoke them by name over the same endpoint. That matches ReviseMy's existing trust model — the token owner *is* the human, exactly as the token-gated `/r/{token}` owner link already assumes. Their descriptions say "human-in-the-loop UI only — agents must never call this," mirroring the "never verify a mark yourself" instruction agents already follow.

**Handoff by link.** A review started on the site at `/new` (`reviews.origin = web`) belongs to the try workspace that browser got, the same one a later Connect from that browser lands in. `get_review`, `look_at_marks`, `wait_for_review` and REST `GET /api/reviews/{id}` also take the review link (or its bare owner token) through `ReviewService::findOrAdopt()`. The first agent to present it moves the review, and any later passes, into its own workspace and sets `handed_off_at`; after that the link only reaches the agent that holds it. Guest links never hand a review over, and agent-made reviews never move. It's the same trust model: the owner link is the reviewer's whole login.

The iframe's CSP resource-domain allowlist is derived from `app.url` plus the screenshot disk's URL; override with `REVISEMY_MCP_APP_RESOURCE_DOMAINS` (comma-separated origins) if screenshots load from a CDN/bucket host the derivation can't see.

## Decision webhooks (event-driven pipelines)

Pass `webhook_url` (https) to `create_review` — over MCP or REST — and ReviseMy POSTs to it when the human decides, so CI/CD and other tooling can gate on approval instead of polling `get_review`. Follow-up passes inherit the parent's webhook.

- **Payload**: `{ "event": "review.decided", "decided_at": …, "review": <the get_review agent payload> }` — check `review.status` (`approved` / `changes_requested`) and `review.next_action`.
- **Headers**: `X-ReviseMy-Event`, `X-ReviseMy-Review` (public id), and `X-ReviseMy-Signature: sha256=<hmac>` — an HMAC-SHA256 of the raw body keyed with the review's owner token (the secret in `review_url`, which the creator already holds). Verify it before trusting the payload.
- **Delivery**: queued, 10s timeout, 3 attempts with backoff (10s / 60s / 5m); redirects aren't followed and count as a failure. Failures are logged and never block the human's decision. After 5 deliveries in a row fail, the webhook pauses; `get_review` shows `webhook: { paused, failures, last_error }` (never the URL). A later pass inherits the pause; passing `webhook_url` again starts fresh.
- **Trust stance**: the token holder chooses the target URL and the payload contains only data that holder already has, but the request leaves from this container, so the URL must not resolve to a private, loopback or link-local address — checked when it's saved and again before every send (`App\Support\OutboundUrl`). `http://` is allowed only in local/testing environments.

## Next packaging steps

### Cursor plugin / marketplace

- Ship a plugin that stores the user’s try token and points at `https://<app>.laravel.cloud/mcp/revisemy`
- Optional: deep link from the homepage “Add to Cursor” button
- Keep tool names stable so the plugin never forks the protocol

### Connect (OAuth)

Shipped. `routes/ai.php` accepts a Sanctum try token or a Passport access token (`AuthenticateMcp`) and serves the OAuth discovery documents and dynamic registration (`Mcp::oauthRoutes()`). An assistant that signs in is sent to `/connect`, which is one button: it makes a try workspace (the same rate limit as Get a try token) or, with a pasted try token, attaches to that workspace. That click is the consent, so Passport's own page is skipped once (`App\Models\OAuthClient::skipsAuthorization`). After that, a browser that is still signed in skips consent only when the code goes back to an assistant we know (`App\Support\AssistantCallback`: Claude, ChatGPT, Grok, VS Code, Cursor, or a loopback port). Registration is open, so any other return address always asks on `resources/views/oauth/authorize.blade.php`. Cursor and VS Code register `cursor://` and `vscode://` callbacks, allowed by `config/mcp.php` (`custom_schemes`). Claude Code's `http://localhost:<port>` callback may come back on any port. Tokens last an hour and refresh for 60 days, with a 60-second grace on a just-swapped refresh token. Only `PASSPORT_PRIVATE_KEY` is needed: the public key is worked out from it (`App\Support\PassportKeys`), because a mismatched pair turned down every token Claude was given on 2026-10-10 (`docs/CONNECTOR-FAILURES.md`). `routes/oauth.php` re-registers authorize, token and registration with a `connect.*` log line each and per-assistant rate limits. Discovery documents and the 401 challenge come from `App\Support\OAuthMetadata`. The Connect and consent pages name the assistant by its return address (`AssistantCallback::identify()`), not the name it registered, and warn when a client named like Claude, ChatGPT or Grok returns somewhere else. A bad sign-in link renders `resources/views/oauth/error.blade.php` instead of Passport's JSON (`RenderAuthorizeError`). After a deploy, `php artisan revisemy:probe-connect` runs Claude's whole flow and names the failing step. Tests: `tests/Feature/McpOAuthTest.php`, `ConnectReliabilityTest.php`, `ProbeConnectTest.php`. A missing Passport key pair must not turn the URL probe into a 500 — Grok, Claude and ChatGPT only start Connect after a 401 with `WWW-Authenticate`.

### Directory listings (Claude and ChatGPT)

Both directories read the tools closely before they list a server ([Claude's review criteria](https://claude.com/docs/connectors/building/review-criteria), [ChatGPT's submission guidelines](https://developers.openai.com/apps-sdk/app-submission-guidelines)). `tests/Feature/DirectoryReadinessTest.php` holds the server to what they check:

- **Annotations.** Every tool has a title and sets `readOnlyHint`, `destructiveHint` and `openWorldHint` explicitly. Only `cancel_subscription` is destructive; changing a mark's status or deciding a review is an update the person can undo, not a deletion.
- **Descriptions describe.** A tool's description says what it does and when it fits. It never tells the model how to behave ("must never call", "immediately paste"). Behaviour belongs in the server instructions. The inline review's own tools are kept from the model by app visibility, so their descriptions just name who uses them.
- **No billing on ChatGPT.** ChatGPT doesn't allow plans, credits, checkout or prices in apps. A ChatGPT connection (`App\Support\McpHost`, by the OAuth app's return address) gets no billing tools, no credit costs in the create_review schema, and an `[insufficient_credits]` error that only says when reviews refill. Credits are still spent and enforced the same way.

Still to do before submitting: a public docs page for the connector, a support contact, carousel screenshots of the inline review, and a demo workspace with sample reviews for reviewers.

### ChatGPT Action / custom GPT

- Publish an OpenAPI shim that mirrors `/api/reviews` (or MCP-over-HTTP if supported)
- Same auth header pattern

### Agent skill

Add a small `SKILL.md` that teaches agents *when* to call ReviseMy:

- After UI changes, before claiming “done”
- When proposing layout options (A/B/C screenshots)
- When a stakeholder needs a link without installing Cursor

The skill should not reimplement tools — it only points at the MCP server.

The plugin also ships the **homepage skills** (`homepage-craft`, `review-homepage`, `find-strongest-section`, `show-dont-tell`, `cut-homepage`, `brand-pass`, `faith-homepage`) in `plugin/skills/`. They work without the server; `review-homepage` uses `create_review` and `add_findings` when it's connected and hands the rest to `design-checkup`. `skills.sh.json` points the `npx skills` CLI at `plugin/skills/`; see `docs/INDUSTRY-PACKS.md` for how industry overlays build on them. `DiscoveryTest` checks every skill there names only real tools.

For **taste while implementing** (animation easing, press feedback, depth), pair with [emilkowalski/skills](https://github.com/emilkowalski/skills) (`npx skills@latest add emilkowalski/skills`). Those skills guide the coding agent; ReviseMy second opinion stays hints only, discloses craft lenses via the review chip / `taste` payload, and never overrides human marks. After human marks are fixed (or on a polish pass), run `find-animation-opportunities` against the codebase — not as a second-opinion lens (captures are stills).

## Design rule

Tool names and JSON payloads stay **host-agnostic**. Every connector is: base URL + auth. The one list of hosts and their steps lives in `config/hosts.php` (`connect`), rendered by the connect hub on `/connect`, the homepage and `/connectors`.
