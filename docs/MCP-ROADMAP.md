# MCP roadmap

**Status: future. Not built.** This captures what we'd improve in the ReviseMy MCP after comparing it with Lucidly's (lucidly.so/mcp, read 2026-10-12). Nothing here exists in code yet. Re-check Lucidly's page before acting on any of it; we compared against their public page only and never used their server.

## Two different loops

Lucidly starts with a client. They pin a comment on a live site, it becomes a ticket (LUC-42), and the agent reads it, fixes the code, replies and moves the ticket to In Review. Four tools do this: list, get, reply, update status. They also describe @mentions, turning QA notes into tickets, and creating projects from a URL.

ReviseMy starts with the agent. It captures a page, email, deck or local screen, sends a review link, reads the human's marks and proves each fix. We have 14 tools, the inline review in chat (MCP Apps), before and after images, human-only verify, a second opinion and signed decision webhooks.

We shouldn't copy their shape. A ticket system is the thing positioning says we aren't (`docs/positioning.md`: no assignees, no due dates, no backlog, no account). The gaps worth closing are the ones that make our own loop stronger.

## Where we stand

| | Lucidly | ReviseMy today |
|---|---|---|
| Who starts it | Client, on a live site | Agent, on anything visual |
| Capture | Their own, of the live site | Server capture at 2× (WebP past 4MP, 2× to 8,000px tall), waited until loaded; the `/screenshot` fallback measures first |
| Sources | Live page pins | URL, email, deck, localhost images |
| Review inside the chat | Not mentioned | Yes, MCP Apps |
| Before and after proof | Not mentioned | `resolve_marks` with `after_image` |
| Who verifies | Reviewer resolves | Human only, enforced |
| Agent critique | Not mentioned | `add_findings`, second opinion |
| Pipelines | Not mentioned | Decision webhooks, progress notifications |
| Agent replies to a thread | Yes | Yes, `reply_to_marks` and `resolve_marks` `reply`, on a timeline per mark |
| Query past feedback | Project, status, page, device, ticket | `list_reviews`, this token only |
| AI actions labeled | Yes | Yes, an Agent pill on every step, reply, after image and finding |
| Activity log, revoke | 90-day log, one-click disconnect | Not visible |
| Setup over SSH | One-step command | Token paste |
| Published rate limits | Per plan | Not stated |

## Proposed work

Ordered by value for effort. Each item ships web and inline review together (`docs/CONNECTORS.md` § MCP ↔ web parity checklist).

### 0. Capture you can trust

Every item below leans on the shot. Proof is an after image, and the human marks what they can see, so a soft or half-loaded capture undercuts all of it. Shipped:

- **Waiting:** a load gate waits for every image, CSS background, autoplaying video and font, then a quiet network, and `/function` adds a short network-idle wait. Each shot's meta records `loaded` and `incomplete_images`.
- **Sharpness:** desktop, mobile and tablet at 2× through `/function`, scaled down only to stay under a pixel budget and Chrome's 16,000px height. Thumbnails come from the browser, so no tall image is decoded in PHP.
- **Layout:** pages lay out at the full viewport width (no scrollbar strip), and tablet reads as an iPad.
- **Display:** the board and the inline review show each shot at the size the page was drawn at.
- **A vision copy:** `/function` also shoots the top of the page at 1× or less, within 1568px on the long edge and about 1.15MP, so Anthropic reads it as sent. The second opinion sends that copy, and its regions map back onto the full shot.
- **One checklist per review:** the checklist never looks at the pixels, so it now runs once, on the first shot, and takes its viewport notes from every shot. A URL capture gets one set of hints instead of the same set on each of its three shots. Vision findings stay per shot. On a later shot, the web review and the inline review both say where the checklist is.
- **Long pages stay sharp (1.9.0):** the pixel budget is 41M, so desktop holds 2× down to 8,000 CSS px. Shots past 4MP are WebP at quality 92 instead of a PNG shrunk to fit 16MB. A shot that PHP shrinks says so in its `dpr`.
- **Every mark gets a picture (1.9.0):** `/function` also shoots crop slices, the whole page at 1× in pieces GD can decode, so `look_at_marks` crops a mark anywhere on a long page, joining slices across a seam.
- **Sessions that fit the plan (1.9.0):** `session_max_ms` defaults to 120000. Every wait is fitted inside it, the sweep giving way first, and a page that never goes quiet still ends with a shot.
- **Fewer walls and overlays (1.9.0):** desktop reads as Chrome, not HeadlessChrome, at the browser's own version. Chat launchers are hidden like consent banners.
- **A measured fallback (1.9.0):** `/screenshot` now loads the page through `/content` first, so a short page gets 2× on desktop and tablet there too. PDFs render at 192 DPI and show at their screen size.
- **Element map v2 (1.9.0):** each element also carries its label, role, the element it sits in, whether it's fixed, and its type, colour and spacing. Maps are cleaned before they're stored, and the agent's meta no longer lists storage paths.

Still to do:

- **Production on `/function`.** Confirm it with `php artisan revisemy:probe-capture` after 1.9.0 deploys: desktop around 2560 wide at DPR 2, WebP, slices, map v2.
- **Vision below the fold, and off `/function`.** The vision copy covers the top 1568 CSS px of the page only (about two screens on desktop and phone), so the second opinion says nothing about the rest. The crop slices could feed it next. Shots from `/screenshot`, Browsershot and uploads have no copy and still go in whole, so a tall one can be turned down. Production runs no vision key today, so the second opinion is the checklist only.

### 0.5. Marks know their element (shipped, 1.10.0)

From ibelick/mesurer, which pins each comment to a live element. ReviseMy works on a picture, so the element map recorded with the shot stands in for the live page:

- **Pick an element.** Hover outlines the element under the cursor with its kind and size; a click (or a tap) marks the whole element, Wider steps out to the one around it, Alt-click still drops a free spot, and a drawn box is matched to the element it covers. A Snap toggle turns it off.
- **Inspect.** The composer and the board show the element's size, type, colours, padding, corners, border and gap, as the page had them.
- **For the agent.** Each pin carries `element`: summary, selector, text, role, box and styles, so it changes the right element starting from its real values. `look_at_marks` names it under each crop.
- **Your own screenshots too.** `/capture/elements.js` (and the `revisemy://capture/elements.js` resource) is the collector ReviseMy runs on its captures; agents run it in their own browser and send the map with `image_details` or `add_screenshot`.
- **Inline parity.** The inline review picks the same way, through the app-only `get_shot_elements`.
- **Small marks survive.** A person's box may be as small as 0.1% of the shot, so a button on a long page stays a box.

Still to do: a distance measure between two elements (mesurer's Alt overlay), and element-aware second-opinion findings.

### 1. Let the agent reply on a mark (shipped)

`reply_to_marks` puts the agent's reply in a mark's thread: an answer to a question, an explanation of a fix, or a question before it guesses. It works while the review waits on the person or after they ask for changes, respects comments being off, and never changes a mark's status. `get_review` already returned each pin's last 10 comments; they now carry `author_type`. The inline review shows threads read-only, and replying stays on the web.

**1.7.0** puts every step and comment on one timeline per mark (`timeline`, `awaiting_reply` and `resolved_by` on each pin, `loop.awaiting_reply_count`), adds a `reply` field to `resolve_marks`, and lets the owner answer inline (`add_comment`). We explored five shapes for this on a design canvas (thread in the card, mark timeline, two lanes, pass recap first, on the shot) and three blends of the first two, and picked the mark timeline with a "Talk only" switch.

### 2. Label what the agent did (shipped)

An Agent tag, in the sky agent tone, marks the agent's notes, the statuses it set (`status_by` on each pin), its after images, its replies and its findings. It reads the same on the review page, the board, guest links and the inline review, so a guest can tell a person from the agent at a glance. We said "Agent", not "AI", to match "your agent".

**1.7.0** draws the tag as a round pill with a chip icon, so it never reads as the In progress status, and records every state change with who made it (`annotation_events`). Marks from before rebuild their steps from the timestamps they carry.

### 3. Make `list_reviews` a real query

Add filters for status, type, page host and "has outstanding marks", and a workspace-wide scope behind the signed-in connection. Return pass number and counts only, as now. The aim is a fresh chat asking "what's still open on /pricing?" and getting an answer.

### 4. Show what each assistant did

A page listing what each connected assistant read or changed, with a one-click disconnect. Keep it short-lived (they keep 90 days) and name the assistant the way the Connect page does (`AssistantCallback::identify()`). This is their strongest trust line and we have no equivalent.

### 5. Turn notes into marks

A tool that takes pasted QA notes or a call summary and drops them as marks on a review, each tied to a screenshot position the agent picks. It stays a draft until the human looks: the agent proposes, the human's marks are the only ones that count.

### 6. Easier setup off the laptop

A one-command setup for SSH sessions and containers, where browser sign-in isn't available. Today that means pasting a try token. Also publish rate limits per plan on the connect page and in `docs/CONNECTORS.md`.

### 7. A page's history across chats

Lucidly has ticket numbers and projects. We shouldn't add either, but a review chain is already a page's history. Make it easy to ask for "the last pass on this URL" so a new chat picks up where the old one stopped. This is a lookup on existing parent and child reviews, not a new object.

## Closing the loop without polling (1.8.0)

- `wait_for_review` holds a call until the person acts, with a progress heartbeat, instead of polling every 30 seconds. REST: `GET /api/reviews/{id}/wait`.
- The inline review hands the decision back as a chat message (`ui/message`), keeps the model's context current (`ui/update-model-context`), opens full screen for marking, and keeps one live copy per review in the chat.
- `look_at_marks` shows the agent a crop of each open mark with the person's box drawn on it.

## Waiting on the platform

Checked 2026-10-15 against MCP 2026-07-28 and MCP Apps 2026-01-26. laravel/mcp rechecked 2026-12-31 at 1.4.0, which speaks 2026-07-28 as well as the older handshake (`App\Http\Middleware\AnswerOlderHosts`).

- **Asking the person mid-call** (elicitation, now "input required" in 2026-07-28). A question mark could become a native form in Claude Code, VS Code and Goose. Blocked in October because claude.ai doesn't support elicitation. laravel/mcp now speaks 2026-07-28, but its server side still has no way to ask for input.
- **Tasks** (`io.modelcontextprotocol/tasks`). "Wait for the decision" is the textbook human-approval task. No host supports it yet; `wait_for_review` stands in.
- **Subscriptions** (`subscriptions/listen`, `notifications/resources/updated`). Would let a host learn of a decision with no call open. Claude doesn't support them. laravel/mcp 1.4 answers `subscriptions/listen` but closes it at once, so there is still no push.
- **Images in `ui/message`** (draft `hostCapabilities.message`). The handoff could carry the marked shot itself.
- **Realtime in the inline review.** Reverb over `connectDomains` would replace the 12-second poll, if production runs Reverb.

## Decided against

- **Tickets, assignees, a backlog.** Positioning rules them out.
- **Teammate @mentions.** Personal feedback requests start with a reviewer’s name and an account-free link to a review or mark. A group request gives each person a separate link to the same question. Team mentions can build on the same request later.
- **A new project object.** See item 7.
- **Letting the agent verify.** Only the human verifies or reopens a mark.

## Where to lead instead

What they don't claim is proof. A fix with an after image the human can check against the mark, a human-only sign-off, and the same loop for emails and decks. Keep leading with verify and before and after in copy (`docs/positioning.md`, `config/alternatives.php`), and add Lucidly to the alternatives page only once this doc's top items have shipped.

## Open questions

- ~~Should replies from the agent be visible to guests, or only to the owner?~~ Guests see them, labelled, like every other part of the thread.
- Does a workspace-wide `list_reviews` need its own scope on the OAuth consent screen?
- Is the activity log per workspace or per connection, and who can see it?
