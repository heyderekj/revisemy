@php
    $h2 = 'text-lg font-semibold tracking-tight text-zinc-900';
    $term = 'font-medium text-zinc-800';
    $support = config('revisemy.directory.support_email');
    $tryDays = (int) config('billing.plans.free.review_retention_days', 7);
    $plusDays = (int) config('billing.plans.pro.review_retention_days', 90);
    $tryTokenDays = (int) config('billing.plans.free.token_days', 90);
    $plusTokenDays = (int) config('billing.plans.pro.token_days', 365);
@endphp
<x-simple-page
    title="Privacy — ReviseMy"
    description="What ReviseMy keeps, who it shares it with, how long it stays, and how to have it deleted."
    eyebrow="Legal"
    heading="Privacy"
    updated="December 31, 2026"
>
    <p class="text-sm text-muted-foreground">ReviseMy at revisemy.com is run by Testament Made, LLC. This page covers that hosted service.</p>

    <div class="mt-10">
        <div class="space-y-8 text-[15px] leading-relaxed text-zinc-600">
            <section>
                <h2 class="{{ $h2 }}">What ReviseMy is</h2>
                <p class="mt-3">
                    Visual feedback for your agent. Your agent sends a screenshot, a page link, a PDF or an email, you mark what matters on it, and your agent reads your marks and fixes the next pass. Nobody needs an account: a try token or a one-click Connect makes a workspace, and the review link is the login.
                </p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">What we keep</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    <li><span class="{{ $term }}">Workspaces</span> — a token that lets your agent call ReviseMy, its plan and credit balance. No name or email is needed.</li>
                    <li><span class="{{ $term }}">Reviews</span> — what your agent sends (screenshots, captured pages, PDFs, email HTML), the title and context it gives, and the marks, comments, replies and decisions people add.</li>
                    <li><span class="{{ $term }}">Project decisions</span> — what people kept, answered and approved across a project’s reviews, so later passes start from it.</li>
                    <li><span class="{{ $term }}">Connected assistants</span> — when an assistant such as Claude or ChatGPT connects, we keep its access token, the app’s name and the last tool it called, so the connect page can show it worked.</li>
                    <li><span class="{{ $term }}">Email, if you sign in</span> — the address and the workspaces it belongs to, used to send one-time sign-in links and team invites. Signing in is optional.</li>
                    <li><span class="{{ $term }}">Feedback widget</span> — when someone sends feedback from a site that uses the widget, a picture of the part of the page they could see, with the text and layout of what’s in it, what they drew and wrote, their name if they gave one, and the page’s address without anything after a “?” or “#”. It goes to the reviews of whoever added the widget. Their IP address is used only to limit how much one person can send.</li>
                    <li><span class="{{ $term }}">Guest links and webhooks</span> — guest share settings, and a webhook URL if your agent gives one for decision events.</li>
                    <li><span class="{{ $term }}">Payments</span> — if you buy Plus or credits, an order reference and plan status from our payment provider. We never see or store card details.</li>
                    <li><span class="{{ $term }}">Logs</span> — standard request logs (IP address, time, path) to keep the service running and stop abuse.</li>
                </ul>
            </section>

            <section>
                <h2 class="{{ $h2 }}">What your assistant sends</h2>
                <p class="mt-3">
                    When you use ReviseMy from Claude, ChatGPT or another assistant, we receive only what its tools send: the work to review, a title and context, and replies to marks. We don’t read your chat history, memory or files, and we don’t ask the assistant for them.
                </p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Why we keep it</h2>
                <p class="mt-3">
                    To show your reviews to the people you share them with, to hand their marks back to your agent, to keep a project’s decisions, to sign you in, to bill for paid plans, and to keep the service secure. We don’t sell any of it, show ads, or build profiles of you. We don’t use your reviews to train AI models.
                </p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Who else handles it</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    <li><span class="{{ $term }}">Hosting and storage</span> — Laravel Cloud runs the app, its database and screenshot storage.</li>
                    <li><span class="{{ $term }}">Page capture</span> — when your agent asks us to capture a page, a hosted browser service loads that URL and returns the screenshot.</li>
                    <li><span class="{{ $term }}">Second opinion</span> — when it’s on, screenshots are sent to an AI provider (Anthropic or OpenAI) to suggest hints. Their API terms don’t let them train on that data.</li>
                    <li><span class="{{ $term }}">Email</span> — an email delivery provider sends sign-in links and invites.</li>
                    <li><span class="{{ $term }}">Payments</span> — Polar is the merchant of record for Plus and credit packs, and handles payment, tax and receipts under its own privacy policy.</li>
                    <li><span class="{{ $term }}">Errors</span> — Laravel Nightwatch receives errors and a sample of requests, without request bodies.</li>
                    <li><span class="{{ $term }}">Site analytics</span> — Fathom counts visits to the public pages without cookies. It never sees reviews.</li>
                </ul>
                <p class="mt-3">We share data beyond these only when the law requires it.</p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">How long it stays</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    <li>Reviews stay for {{ $tryDays }} days on Try and {{ $plusDays }} days on Plus. They’re deleted, with their screenshots, about a month after that.</li>
                    <li>Try tokens expire after {{ $tryTokenDays }} days without renewal, Plus tokens after {{ $plusTokenDays }}. Expired tokens are removed the next day.</li>
                    <li>Project decisions and your sign-in email stay as long as the workspace does.</li>
                    <li>Payment records are kept as long as tax law requires.</li>
                </ul>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Your choices</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    <li>Disconnect an assistant any time from Your reviews.</li>
                    <li>Delete a review, with its screenshots, from Your reviews.</li>
                    <li>Ask us to export or delete everything in your workspace, including your email, and we’ll do it within 30 days.</li>
                </ul>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Children</h2>
                <p class="mt-3">ReviseMy isn’t meant for children under 13, and we don’t knowingly collect their data.</p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Running your own copy</h2>
                <p class="mt-3">
                    ReviseMy’s code is open. If you run it yourself, you decide where data lives and how long it stays, and this page doesn’t apply to your copy.
                </p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Changes</h2>
                <p class="mt-3">When this page changes, the date at the top changes with it.</p>
            </section>

            <section>
                <h2 class="{{ $h2 }}">Contact</h2>
                <p class="mt-3">
                    Testament Made, LLC runs ReviseMy.
                    @if ($support)
                        For questions or data requests, email <a href="mailto:{{ $support }}" class="link">{{ $support }}</a>.
                    @else
                        For questions or data requests, open an issue on <a href="https://github.com/heyderekj/revisemy/issues" class="link" target="_blank" rel="noreferrer">GitHub</a>.
                    @endif
                </p>
            </section>
        </div>

        <p class="mt-12 text-sm text-zinc-500">
            Also see
            <a href="/terms" class="link">Terms</a>.
        </p>
    </div>
</x-simple-page>
