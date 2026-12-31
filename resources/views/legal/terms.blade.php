@php($support = config('revisemy.directory.support_email'))
<x-simple-page
    title="Terms — ReviseMy"
    description="Terms of use for ReviseMy at revisemy.com: workspaces, credits, your content, acceptable use and no warranty."
    eyebrow="Legal"
    heading="Terms"
    updated="December 31, 2026"
>
    <p class="text-sm text-muted-foreground">ReviseMy at revisemy.com is run by Testament Made, LLC. By using it, you agree to these terms.</p>

    <div class="mt-10">
<div class="space-y-8 text-[15px] leading-relaxed text-zinc-600">
                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Software license</h2>
                    <p class="mt-3">
                        The ReviseMy source code is released under the
                        <a href="https://osaasy.dev/" class="link" target="_blank" rel="noreferrer">O’Saasy License</a>
                        (<a href="https://github.com/heyderekj/revisemy/blob/main/LICENSE" class="link" target="_blank" rel="noreferrer">LICENSE in the repo</a>).
                        That license governs the code — including the reservation of hosted SaaS rights. These terms cover the hosted service at revisemy.com.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Try tokens, credits, and reviews</h2>
                    <p class="mt-3">
                            Connecting an assistant, or getting a try token, creates a Try workspace so agents can call MCP and REST. Try includes a monthly credit pack (no rollover). Plus, when offered, is a monthly subscription with a larger monthly grant; one-time credit packs add credits that do not expire while the workspace exists and are spent after monthly credits. Creating a review spends credits by source (images/PDF, email HTML, or URL capture). Rate limits, retention, and expiry may apply (including guest-link and review lifetimes described in product docs). Unused monthly credits do not roll over. Polar (polar.sh) is the merchant of record for paid plans and credit packs and handles payment, tax, receipts, and refunds.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Your content</h2>
                    <p class="mt-3">
                        You are responsible for the screenshots, URLs, HTML, PDFs, and notes you submit. Do not upload content you do not have rights to share. Do not use ReviseMy to probe systems you are not allowed to access (for example capture URLs you should not fetch).
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Acceptable use</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5">
                        <li>Do not abuse try tokens, spam webhooks, or attempt to disrupt the service.</li>
                        <li>Do not treat secret review or guest tokens as public marketing links.</li>
                        <li>Do not use the product to violate applicable law.</li>
                    </ul>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">No warranty</h2>
                    <p class="mt-3">
                        ReviseMy is provided “as is,” without warranty of any kind. Second-opinion hints are suggestions only — human marks and decisions are authoritative. Design outcomes remain your responsibility.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Self-hosted instances</h2>
                    <p class="mt-3">
                        If you deploy your own instance, you set the terms for your users. The O’Saasy license still applies to the software; these terms don’t bind your deployment.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Limits</h2>
                    <p class="mt-3">
                        To the extent the law allows, Testament Made, LLC isn’t liable for indirect or consequential losses, or for lost data, and its total liability is limited to what you paid ReviseMy in the 12 months before the claim.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Ending access</h2>
                    <p class="mt-3">
                        You can stop using ReviseMy at any time and ask for your workspace to be deleted. We may suspend a workspace that breaks these terms or puts the service at risk.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Changes</h2>
                    <p class="mt-3">
                        When these terms change, the date at the top changes with it. Using ReviseMy after a change means you accept it.
                    </p>
                </section>

                <section>
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900">Contact</h2>
                    <p class="mt-3">
                        @if ($support)
                            Questions about these terms: email <a href="mailto:{{ $support }}" class="link">{{ $support }}</a>.
                        @else
                            Questions about these terms: open an issue on <a href="https://github.com/heyderekj/revisemy/issues" class="link" target="_blank" rel="noreferrer">GitHub</a>.
                        @endif
                    </p>
                </section>
            </div>

            <p class="mt-12 text-sm text-zinc-500">
                Also see
                <a href="/privacy" class="link">Privacy</a>.
            </p>
    </div>
</x-simple-page>
