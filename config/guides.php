<?php

return [

    'pages' => [

        'connectors' => [
            'slug' => 'connectors',
            'path' => '/connectors',
            'label' => 'Connectors',
            'icon' => 'puzzle-piece',
            'title' => 'Connect ReviseMy to Claude, ChatGPT, Cursor, VS Code, Grok, Muse or Codex',
            'description' => 'Add ReviseMy to the assistant you already use. Claude, ChatGPT and Grok connect with one address, Cursor and VS Code in one click, Muse and Codex with a try token.',
            'keywords' => [
                'MCP connectors',
                'Claude custom connector',
                'ChatGPT connector',
                'Cursor MCP',
                'VS Code MCP',
                'Grok MCP',
                'Muse connector',
                'design review MCP',
            ],
            'headline' => 'Connect the assistant you already use',
            'subheadline' => 'One address for every assistant. Most connect by pasting it and clicking Connect — no account, no token to copy.',
            'problem' => 'Every assistant adds a connector a little differently, and setup docs drift from what the app actually asks for.',
            'loop' => 'Pick your assistant below and follow its two or three steps. The page shows when it’s connected, then you ask for a design checkup.',
            'steps_style' => 'cards',
            'steps_heading' => 'What happens next',
            'loop_steps' => [
                ['title' => 'Connect', 'text' => 'Paste the address and click Connect, add it in one click, or use a try token. No account.'],
                ['title' => 'See it connect', 'text' => 'This page shows the moment your assistant makes its first call.'],
                ['title' => 'Ask for a checkup', 'text' => 'Your agent calls create_review. You mark it, approve or ask for changes, and it keeps going.'],
            ],
            'hide_end_cta' => true,
            'sections_style' => 'cards',
            'sections_heading' => 'Once you’re connected',
            'hosts_first' => true,
            // Rendered by <livewire:connect-hub>, from config/hosts.php `connect`.
            'hosts' => true,
            // Folded in from /mcp-apps and /webhooks (both redirect here).
            'sections' => [
                [
                    'id' => 'claude-code-plugin',
                    'heading' => 'A plugin for Claude Code',
                    'body' => 'The ReviseMy plugin adds the server and a design-checkup skill in one step, so Claude Code knows when to ask you for a review.',
                    'items' => [
                        'In Claude Code, run /plugin marketplace add heyderekj/revisemy, then /plugin install revisemy@revisemy.',
                        'The first checkup signs you in, the same as Connect.',
                    ],
                ],
                [
                    'id' => 'mcp-apps',
                    'heading' => 'Reviews right in the chat',
                    'body' => 'In Claude and VS Code, the review opens inside the conversation, so you mark and decide without leaving it. Everywhere else your agent shares the review link. Same loop either way; comments, guest links and the full board live on the link.',
                    'items' => [
                        'Approving, asking for changes and verifying are yours: those controls exist only for you in the inline view.',
                        'Your agent reads what to do next from get_review, wherever you decided.',
                    ],
                ],
                [
                    'id' => 'webhooks',
                    'heading' => 'Webhooks for CI',
                    'body' => 'Pass an HTTPS webhook_url to create_review and ReviseMy posts a signed review.decided event when you approve or ask for changes, so a pipeline can wait on you without polling.',
                    'items' => [
                        'Verify X-ReviseMy-Signature: an HMAC-SHA256 of the raw body, keyed with the review’s owner token.',
                        'Branch on review.status, and read review.next_action for what comes next.',
                        'Later passes inherit the webhook. Addresses inside private networks are refused, redirects aren’t followed, and five failed deliveries in a row pause it.',
                    ],
                ],
                [
                    'id' => 'decisions',
                    'heading' => 'Your decisions come along',
                    'body' => 'What you keep, answer and approve becomes the project’s decision record. Your agent reads it with get_project_context and with every review, so it checks before it changes anything.',
                    'items' => [],
                    'link' => ['/decisions', 'How decisions work →'],
                ],
            ],
            'faq' => [
                [
                    'q' => 'Do I need a ReviseMy account?',
                    'a' => 'No. Connect makes a try workspace that’s yours, and the people you ask for a review only need its link.',
                ],
                [
                    'q' => 'My assistant isn’t listed.',
                    'a' => 'Any MCP client can use the address. It signs in the same way, or takes a try token as a Bearer header.',
                ],
                [
                    'q' => 'Can my agent approve for me?',
                    'a' => 'No. It creates reviews and reports its fixes. Approving, asking for changes and verifying stay with you.',
                ],
            ],
        ],

        'second-opinion' => [
            'slug' => 'second-opinion',
            'path' => '/second-opinion',
            'label' => 'Second opinion',
            'icon' => 'light-bulb',
            'mark_icon' => 's',
            'title' => 'Second opinion design hints — checklist and vision that never override your marks',
            'description' => 'A free design checklist, plus optional Claude or OpenAI vision, on every capture. Hints only — your marks decide, and nothing approves itself.',
            'keywords' => [
                'AI design critique',
                'second opinion',
                'design checklist',
                'vision design review',
                'human in the loop',
                'AI agent design hints',
            ],
            'headline' => 'Second opinion hints. Your marks decide.',
            'subheadline' => 'Every upload gets a free, type-aware checklist. Optional vision models can mark regions on the capture. Suggestions never override human marks or flip the review decision.',
            'features_heading' => 'How second opinion works',
            'problem' => 'Paste-into-chat critique often sounds decisive — and agents treat it that way. You need optional design hints that stay labeled as suggestions while humans remain the authority on approve / request-changes.',
            'loop' => 'On create_review, ReviseMy runs the free checklist immediately. If an Anthropic or OpenAI key is set on the server, vision can add dashed region hints after the response. Agents may also push findings via add_findings. You mark what matters; get_review returns work_packets with pins first and second_opinion as hints.',
            'loop_steps' => [
                [
                    'command' => 'create_review',
                    'text' => 'runs the free checklist immediately.',
                ],
                [
                    'text' => 'With an Anthropic or OpenAI key, vision can add dashed region hints.',
                ],
                [
                    'command' => 'add_findings',
                    'text' => 'lets agents push suggestions before you open the link.',
                ],
                [
                    'command' => 'get_review',
                    'text' => 'returns your marks first;',
                    'after' => [
                        ['type' => 'text', 'value' => ' '],
                        ['type' => 'command', 'value' => 'second_opinion'],
                        ['type' => 'text', 'value' => ' stays hints.'],
                    ],
                ],
            ],
            'features' => [
                [
                    'icon' => 'check',
                    'title' => 'Free checklist on every upload',
                    'body' => 'Type-aware heuristics for UI, website, email, and slides — hierarchy, contrast, CTAs, density, and more. No API key required.',
                ],
                [
                    'icon' => 'eye',
                    'title' => 'Optional vision regions',
                    'body' => 'With ANTHROPIC_API_KEY or OPENAI_API_KEY (or an OpenAI-compatible base URL), vision findings can carry an area and render as dashed markers on the screenshot.',
                ],
                [
                    'icon' => 'cursor-arrow-rays',
                    'title' => 'Human marks stay authoritative',
                    'body' => 'Solid yellow marks are yours. Second opinion never auto-flips status. Overlaps enrich under related_pin — they do not invent a conflicting must-fix.',
                ],
                [
                    'icon' => 'users',
                    'title' => 'Agent subagent path',
                    'body' => 'Agents can call add_findings before you open the link. Those land with an Agent badge as suggestions — still not decisions.',
                ],
            ],
            'checklist' => [
                'Human marks = intent (must-fix, nit, question, keep, …) exposed as work_packets.pins',
                'Findings = suggestions only (suggestion / a11y / polish)',
                'Checklist findings have no area; only vision findings may point at a region',
                'request_second_opinion re-runs checklist (+ vision when keyed)',
                'Open the craft chip on a review to see which public lenses apply for that type',
            ],
            'sources' => true,
            'sources_intro' => 'Type-aware second opinion draws on published craft principles. Findings are ReviseMy hints — not quotes, reviews, or endorsements from the people or organizations behind these works.',
            'faq' => [
                [
                    'q' => 'Do I need an API key for second opinion?',
                    'a' => 'Not for the free checklist — it runs on every upload. Vision region hints need your own Anthropic or OpenAI key on the server (BYOK). Optional REVISEMY_VISION_PROVIDER and OpenAI-compatible base URLs for Ollama and similar.',
                ],
                [
                    'q' => 'Can second opinion approve a review?',
                    'a' => 'No. Only you approve or request changes. Agents follow next_action from your decision and must treat second_opinion as hints.',
                ],
                [
                    'q' => 'How do I refresh hints?',
                    'a' => 'Use Refresh second opinion on the review page, or have the agent call request_second_opinion.',
                ],
                [
                    'q' => 'Are these designers reviewing my UI?',
                    'a' => 'No. ReviseMy distills public craft principles into checklist and vision hints. The craft chip and this page name the sources; nobody outside your loop is reviewing or endorsing your screenshots.',
                ],
            ],
        ],

        'board' => [
            'slug' => 'board',
            'path' => '/board',
            'label' => 'Board',
            'icon' => 'queue-list',
            'title' => 'Design review board — track marks from open to verified',
            'description' => 'Track every mark from open to verified. Your agent attaches before and after shots as it fixes; only you verify. Each pass stays easy to scan.',
            'keywords' => [
                'design review board',
                'mark status board',
                'open resolved verified',
                'before after evidence',
                'multi-pass design review',
                'AI agent design checklist',
            ],
            'headline' => 'Track every mark from open to verified',
            'subheadline' => 'The owner board is your checklist across passes: agents resolve with notes and after shots; you verify when it actually looks right — then approve or open the next pass.',
            'features_heading' => 'What the board does',
            'checklist_heading' => 'How status stays honest',
            'problem' => 'Marks get lost in chat threads. “Fixed?” and “looks right?” blur together. Without a shared status board, agents claim done and humans re-explain the same pixel notes on every pass.',
            'loop' => 'You mark on the review. Agents call resolve_marks with notes and optional after images. You open /r/{token}/board to move marks through open → in progress → resolved → verified. When outstanding marks clear, approve — or request changes so the agent opens the next pass with parent_id and fresh captures.',
            'loop_steps' => [
                [
                    'text' => 'Mark regions on the review with must-fix, nice to have, question, or keep.',
                ],
                [
                    'command' => 'resolve_marks',
                    'text' => 'lets the agent move a mark to in progress or resolved — with a note and optional after image.',
                ],
                [
                    'text' => 'You verify (or reopen) on the board. Agents never verify for you.',
                ],
                [
                    'command' => 'create_review',
                    'text' => 'with',
                    'after' => [
                        ['type' => 'text', 'value' => ' '],
                        ['type' => 'command', 'value' => 'parent_id'],
                        ['type' => 'text', 'value' => ' opens the next pass after you request changes.'],
                    ],
                ],
            ],
            'product_shots' => [
                'stylized' => 'board',
                'alt' => 'ReviseMy board — marks moving from open to resolved to verified across a review pass',
            ],
            'features' => [
                [
                    'icon' => 'queue-list',
                    'title' => 'Four clear columns',
                    'body' => 'Open, in progress, resolved, and verified — so “agent is working,” “agent says done,” and “human signed off” never look the same.',
                ],
                [
                    'icon' => 'photo',
                    'title' => 'Before / after on the mark',
                    'body' => 'Agents can attach evidence when they resolve. You verify against the pixels, not a chat summary.',
                ],
                [
                    'icon' => 'arrows-right-left',
                    'title' => 'Pass ledger + verify focus',
                    'body' => 'Multi-pass reviews show a revision ledger. When the agent resolves a batch, the review surfaces “Awaiting your verify” so you can verify-all or reopen.',
                ],
                [
                    'icon' => 'check',
                    'title' => 'Owner-only board',
                    'body' => 'The board is an owner tool on the secret review token. Guests leave suggestions on the review; they do not run the board.',
                ],
            ],
            'checklist' => [
                'Open → in progress → resolved → verified is the lifecycle',
                'Agents may set in_progress and resolved via resolve_marks — never verified',
                'Only you verify or reopen; that gate keeps “looks right” human',
                'Request changes when you want a new pass with fresh captures',
                'Outstanding marks drive next_action until the board is clear enough to approve',
                'Pass ledger and verify focus live on the review page; the board is still best for scanning columns',
            ],
            'faq' => [
                [
                    'q' => 'How is the board different from the review page?',
                    'a' => 'The review page is where you mark on the pixels, answer questions, triage second opinion / guest hints, verify resolved marks, and decide approve / request changes. The board (/r/{token}/board) is the status checklist across all marks — better for scanning columns.',
                ],
                [
                    'q' => 'Can guests use the board?',
                    'a' => 'No. Guests use the guest link for suggestions on the review. The board is owner-only on the review token.',
                ],
                [
                    'q' => 'What should the agent call when a mark is fixed?',
                    'a' => 'resolve_marks with the mark id, status in_progress then resolved, a note, and optional after images. You still verify on the board or via Awaiting your verify on the review.',
                ],
                [
                    'q' => 'What’s a pass?',
                    'a' => 'A pass is one capture set in the loop. Request changes and the agent opens pass 2+ with create_review + parent_id and new screenshots. The pass ledger keeps decisions and mark counts readable across those rounds.',
                ],
            ],
        ],

        'guest-links' => [
            'slug' => 'guest-links',
            'path' => '/guest-links',
            'label' => 'Guest links',
            'icon' => 'link',
            'mark_icon' => 'g',
            'title' => 'Guest links — another set of eyes, no accounts',
            'description' => 'Share a private guest link for another set of eyes — no accounts. Guests suggest, your marks decide. Links expire in 7 days, 14, never or on a date.',
            'keywords' => [
                'guest design review link',
                'guest share link',
                'client design review',
                'no account design review',
                'guest suggestions',
                'review link expiry',
            ],
            'headline' => 'Another set of eyes — without handing over the board',
            'subheadline' => 'Share a private guest link when you want a teammate or client on the capture — no accounts. Guests leave suggestions only; your marks stay authoritative. Expiry defaults to 7 days, or pick 14 days, never, or a custom date.',
            'features_heading' => 'How guest links work',
            'checklist_heading' => 'Owner vs guest at a glance',
            'problem' => 'You want a second human on the pixels without giving them approve / request-changes power — and without creating accounts. Chat threads blur who decided what; a shared owner link lets anyone decide.',
            'loop' => 'On the owner review (/r/{token}), open Share to copy or regenerate the guest link (/r/{share_token}). Guests leave named suggestions (G#) and can comment on marks. You accept or dismiss; only owner marks (M#) and decisions drive next_action. The board stays owner-only.',
            'loop_steps' => [
                [
                    'text' => 'Open Share on the owner review and copy the guest link — or regenerate if the old one leaked.',
                ],
                [
                    'text' => 'Set expiry to 7 days (default), 14 days, never, or a custom date. Expired links show a clear message.',
                ],
                [
                    'text' => 'Guests leave G# suggestions and optional comments. You accept what belongs in the brief; your M# marks stay authoritative.',
                ],
            ],
            'features' => [
                [
                    'icon' => 'link',
                    'title' => 'Private guest link',
                    'body' => 'A separate share_token URL — not the owner review link. No accounts for guests. Regenerating rotates the link and resets expiry to seven days.',
                ],
                [
                    'icon' => 'users',
                    'title' => 'Suggestions only (G#)',
                    'body' => 'Guest notes are labeled G#. They never approve, request changes, or verify. Your M# marks still run the show.',
                ],
                [
                    'icon' => 'queue-list',
                    'title' => 'Board stays owner-only',
                    'body' => 'Guests work on the review capture. Status columns and verification live on /r/{token}/board for the owner.',
                ],
                [
                    'icon' => 'check',
                    'title' => 'Expiry you control',
                    'body' => 'Default seven days. Switch to 14 days, never, expire now, or pick a custom end date — then regenerate when access should end early.',
                ],
            ],
            'checklist' => [
                'Owner /r/{token} — mark, decide, guest links, board',
                'Guest /r/{share_token} — suggestions and comments only',
                'M# = authoritative marks; G# = guest; S# = second opinion',
                'Regenerate rotates the guest token; old links stop working',
                'Need a reviewer path? See /for/reviewers and /board',
            ],
            'faq' => [
                [
                    'q' => 'Can a guest approve the review?',
                    'a' => 'No. Guests leave suggestions. Only the owner link can approve, request changes, verify marks, or manage guest links.',
                ],
                [
                    'q' => 'What happens when a guest link expires?',
                    'a' => 'The guest URL shows that the link expired. Extend or clear expiry from Share on the owner review, or regenerate a fresh link.',
                ],
                [
                    'q' => 'Is the owner review link different?',
                    'a' => 'Yes. Anyone with the owner token can mark and decide — treat it like a password. Use a guest link when you want eyes without that power.',
                ],
            ],
        ],

        'decisions' => [
            'slug' => 'decisions',
            'path' => '/decisions',
            'label' => 'Decisions',
            'icon' => 'bookmark',
            'title' => 'Decisions — what your agent remembers about a project',
            'description' => 'Reviews of the same site share a project. It keeps what people settled, and your agent reads it before every pass so it never undoes a decision.',
            'keywords' => [
                'design decision record',
                'agent memory for design feedback',
                'project decisions',
                'design review history',
            ],
            'headline' => 'Your agent remembers what you decided',
            'subheadline' => 'Reviews of the same work share a project. The project keeps what people settled, and your agent reads it before every pass.',
            'features_heading' => 'What goes in the record',
            'problem' => 'Each pass starts from a fresh chat. The agent doesn’t know the client asked to keep the blue, or that the header spacing was fixed last week, so it changes things back and you mark the same problem twice.',
            'loop' => 'ReviseMy groups reviews by the site or name they share. When people keep a mark, answer a question, verify a fix or approve a pass, that goes in the project’s record. Your agent gets the record with every review, and can ask for it with get_project_context before it starts.',
            'hero_partial' => 'guides.partials.decisions-hero',
            'koati_callout' => true,
            'steps_style' => 'cards',
            'steps_heading' => 'How the record fills',
            'loop_steps' => [
                ['title' => 'Review as usual', 'text' => 'Keeping a mark, answering a question, verifying a fix and approving a pass each add a decision. No extra step.'],
                ['title' => 'Write a rule', 'text' => 'Open Decisions on a review to add something that should always hold, like “Buttons stay fully round”.'],
                ['title' => 'Your agent checks first', 'text' => 'The record comes with every review. Retire a decision when it no longer holds.'],
            ],
            'features' => [
                ['icon' => 'check', 'title' => 'Filled as you review', 'body' => 'Kept marks, answered questions, verified fixes and approved passes are saved without any extra step.'],
                ['icon' => 'bookmark', 'title' => 'Rules you write down', 'body' => 'Open Decisions on a review to add a rule for the whole project, or retire one that’s out of date.'],
                ['icon' => 'eye', 'title' => 'Read by your agent', 'body' => 'Every review carries the project’s most important decisions. get_project_context returns the full record for one page or the whole project.'],
                ['icon' => 'users', 'title' => 'People decide', 'body' => 'Agents only read the record. Nothing an agent does can add or change a decision.'],
            ],
            'faq' => [
                ['q' => 'Do I have to set up a project?', 'a' => 'No. ReviseMy groups reviews by the site they capture, or by the project name your agent passes to create_review.'],
                ['q' => 'Can my agent write decisions?', 'a' => 'No. Agents read the record. Only people add rules, keep marks, verify fixes and approve passes.'],
                ['q' => 'Is it on every plan?', 'a' => 'Yes. Every review gets its project’s decisions, on Try and Plus.'],
                ['q' => 'How is this different from Koati?', 'a' => 'ReviseMy’s record is only what people settled about how the work looks. Koati, from the same studio, is the inbox for agreed work: requests, agreements and where the work lives. They’re separate products with no link between them.'],
            ],
        ],

        'teams' => [
            'slug' => 'teams',
            'path' => '/teams',
            'label' => 'Teams',
            'icon' => 'users',
            'title' => 'Teams — invite people to review with you',
            'description' => 'Sign in with your email, invite your team, and share the same reviews, decisions and credits. No price per person.',
            'keywords' => [
                'design review for teams',
                'agency design feedback',
                'shared review workspace',
                'invite team design review',
            ],
            'headline' => 'Review together, with one plan',
            'subheadline' => 'Sign in with your email to open your reviews anywhere, then invite the people you work with. Everyone sees the same reviews and decisions.',
            'features_heading' => 'How teams work',
            'problem' => 'Review links work, but they live in one browser and one person’s chat. A teammate can’t find last week’s reviews, and each person pays for their own credits.',
            'loop' => 'Signing in is optional and needs only your email. Your reviews in this browser come with you. With Plus, invite people by email; they join the same workspace, see the same reviews and decisions, and spend the same credits. Agents connected by anyone in the workspace work on the same reviews.',
            'hero_partial' => 'guides.partials.teams-hero',
            'steps_style' => 'cards',
            'steps_heading' => 'Set up in a minute',
            'loop_steps' => [
                ['title' => 'Sign in', 'text' => 'Enter your email at /login. We send a link, and the reviews in this browser come with you.'],
                ['title' => 'Invite people', 'text' => 'On Your reviews, add their emails under People. Plus covers everyone, with no price per person.'],
                ['title' => 'Review together', 'text' => 'Everyone sees the same reviews, decisions and credits. Remove people or leave any time.'],
            ],
            'features' => [
                ['icon' => 'envelope', 'title' => 'Email sign-in, no password', 'body' => 'A one-time link opens your reviews in any browser. You never need to sign in to review.'],
                ['icon' => 'users', 'title' => 'No price per person', 'body' => 'Invites come with Plus. Everyone shares the plan’s credits.'],
                ['icon' => 'bookmark', 'title' => 'One record of decisions', 'body' => 'Everyone works from the same decisions, so the agent hears one story.'],
                ['icon' => 'link', 'title' => 'Clients still need nothing', 'body' => 'Share a guest link for clients. They suggest without signing in.'],
            ],
            'faq' => [
                ['q' => 'Do my clients need to sign in?', 'a' => 'No. Send them a guest link from the review.'],
                ['q' => 'What happens to the reviews I made before signing in?', 'a' => 'The first time you sign in, the reviews in that browser become yours, wherever you sign in next.'],
                ['q' => 'How many people can I invite?', 'a' => 'Up to 50 people in a workspace.'],
            ],
        ],

        'precise-marks' => [
            'slug' => 'precise-marks',
            'path' => '/precise-marks',
            'label' => 'Precise marks',
            'icon' => 'cursor-arrow-rays',
            'mark_icon' => 'm',
            'title' => 'Mark and inspect page elements with ReviseMy',
            'description' => 'Click a part, pick out words, draw, move or resize it, and your agent gets exactly what you pointed at.',
            'keywords' => ['design annotation', 'element inspection', 'design feedback'],
            'headline' => 'Show your agent exactly what to change',
            'subheadline' => 'Attach feedback to a spot, an area, or a captured element so your agent can find the right part of the page.',
            'problem' => 'A note like “give the button more space” can leave your agent guessing which button you mean and what spacing it starts with.',
            'loop_steps' => [
                ['text' => 'Open a review and click a spot or drag around an area. When the capture includes an element map, you can select the whole button, heading, or card.'],
                ['text' => 'Press Point beside Page and Snap to swap tools, for anything a click can’t say: one note on several parts, move or resize a part, put it inside another, match one to another, or draw. Page puts one note on the whole page. Drag across words to mark just those.'],
                ['text' => 'Write a note, or press Ask for… to say Remove, Move, or a change of size or room without typing. You can also save it with neither. Add a picture when you have an example in mind.'],
                ['text' => 'Use Inspect to see captured values like font size, colour, and padding. Attach the relevant value to your mark or reply.'],
                ['text' => 'Ask for changes. Your agent gets your note and, when available, the element’s selector, text, and styles.'],
            ],
            'faq' => [
                ['q' => 'Can I mark a plain screenshot?', 'a' => 'Yes. Spot and area marks work on screenshots. Element selection and style inspection require a capture with a matching element map.'],
                ['q' => 'Does a mark cover the phone version too?', 'a' => 'When the page was captured at several sizes, a mark on the widest one covers the same part on the others. You can keep it to one size in the note. All sizes shows them side by side.'],
                ['q' => 'What does “Found on this page” mean?', 'a' => 'While the page is being captured, ReviseMy looks for pictures that didn’t load, scripts that stopped, text that’s hard to read, one button with two names, and pages that scroll sideways. Your agent sees the list, and you can turn any of them into a mark.'],
            ],
        ],

        'live-page-review' => [
            'slug' => 'live-page-review',
            'path' => '/live-page-review',
            'label' => 'Live page review',
            'icon' => 'computer-desktop',
            'title' => 'Review a captured web page in Live view — ReviseMy',
            'description' => 'Switch from a screenshot to Live view and inspect or mark elements on a captured web page.',
            'keywords' => ['live page review', 'website feedback', 'element markup'],
            'headline' => 'Review the page in Live view',
            'subheadline' => 'Open the captured page inside the review and place feedback directly on its elements.',
            'problem' => 'A screenshot shows what the page looked like. Sometimes you also need to scroll through the captured layout and identify the exact part you want changed.',
            'loop_steps' => [
                ['text' => 'Start a review from a public page link and open a capture with Live available.'],
                ['text' => 'Switch from Screenshot to Live, then select an element and leave a mark.'],
                ['text' => 'Ask your agent for changes and use the next pass to check the result.'],
            ],
            'faq' => [
                ['q' => 'Does Live run the original website?', 'a' => 'Live shows the captured page in the web review. The site’s scripts and form submissions are disabled, so workflows like sign-in and checkout belong in separate captured states.'],
            ],
        ],

        'pdf-markup' => [
            'slug' => 'pdf-markup',
            'path' => '/pdf-markup',
            'label' => 'PDF markup and export',
            'icon' => 'document',
            'title' => 'Mark up and export annotated PDFs — ReviseMy',
            'description' => 'Leave layout and text feedback on a PDF, then download a copy with your marks.',
            'keywords' => ['PDF markup', 'annotated PDF export', 'slide review'],
            'headline' => 'Review a PDF down to the sentence',
            'subheadline' => 'Mark a layout issue, point at a single sentence, or download a copy with your feedback attached.',
            'problem' => 'Page numbers can get someone to the right slide, but they still have to find the line, chart, or caption your note refers to.',
            'loop_steps' => [
                ['text' => 'Add a PDF to a review and open the page you want to mark.'],
                ['text' => 'Draw around an area or select text to comment, highlight, or strike out.'],
                ['text' => 'Hand the review to your agent or use Download PDF to save the original or a PDF with marks.'],
            ],
            'faq' => [
                ['q' => 'What if my PDF is scanned?', 'a' => 'Use spot or area marks on scanned pages. Text markup requires selectable text in the PDF.'],
            ],
        ],

        'changelog' => [
            'slug' => 'changelog',
            'path' => '/changelog',
            'label' => 'Changelog',
            'title' => 'ReviseMy changelog — SemVer release notes',
            'description' => 'Versioned release notes for ReviseMy. Semantic Versioning releases for the human-in-the-loop design checkup loop, connectors, and review board.',
            'keywords' => [
                'ReviseMy changelog',
                'release notes',
                'SemVer',
                'design review updates',
            ],
            'headline' => 'What shipped',
            'subheadline' => 'Release notes for ReviseMy — newest first.',
            'changelog' => true,
        ],

    ],

];
