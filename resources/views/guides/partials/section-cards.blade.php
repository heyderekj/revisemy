{{-- sections_style 'cards': each section as a card led by a small drawing, two to a row. Ids stay as anchors (/mcp-apps and /webhooks redirect to them). --}}
<x-home-section>
    @if (! empty($page['sections_heading']))
        <h2 class="text-xl font-semibold tracking-tight text-zinc-900 sm:text-2xl">{{ $page['sections_heading'] }}</h2>
    @endif
    <div @class(['grid gap-3 md:grid-cols-2', 'mt-8' => ! empty($page['sections_heading'])])>
        @foreach ($page['sections'] as $section)
            <article id="{{ $section['id'] }}" class="flex scroll-mt-8 flex-col rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
                <div class="rm-dot-grid flex h-40 flex-col justify-center rounded-2xl bg-well p-4 ring-1 ring-border" aria-hidden="true">
                    @switch($section['id'])
                        @case('claude-code-plugin')
                            <div class="rounded-xl bg-zinc-900 p-3.5 font-mono text-[12px] leading-relaxed text-zinc-300 dark:bg-black">
                                <p><span class="text-zinc-500">›</span> /plugin install revisemy@revisemy</p>
                                <p class="text-zinc-500">✓ Added the server and the checkup skill</p>
                                <p><span class="text-zinc-500">›</span> <span class="text-zinc-50">Check the new pricing page</span></p>
                            </div>
                            @break
                        @case('mcp-apps')
                            <p class="self-end rounded-xl rounded-br-sm bg-zinc-900 px-3 py-1.5 text-xs text-zinc-50 dark:bg-black">Check the new page.</p>
                            <div class="mt-2 rounded-xl bg-raised p-3 text-xs ring-1 ring-border">
                                <div class="flex items-center justify-between"><span class="font-medium text-zinc-900">Fieldnote Coffee · Pass 1</span><span class="rounded-full bg-key px-2 py-0.5 text-[11px] font-medium text-ink">2 marks</span></div>
                                <div class="mt-2.5 flex gap-1.5"><span class="rounded-full bg-chip px-2.5 py-1 text-zinc-600">Ask for changes</span><span class="btn-lit rounded-full px-2.5 py-1 font-medium">Approve</span></div>
                            </div>
                            @break
                        @case('webhooks')
                            <pre class="overflow-hidden rounded-xl bg-raised p-3.5 font-mono text-[12px] leading-relaxed text-zinc-600 ring-1 ring-border"><span class="text-zinc-900">POST</span> your-ci.example/hooks
{ event: "review.decided",
  review: { status: <span class="text-zinc-900">"approved"</span> } }</pre>
                            @break
                        @case('decisions')
                            @foreach ([['Rule', 'Buttons stay fully round'], ['Kept', 'The dark header on pricing'], ['Answered', 'Use the client’s photos']] as [$kind, $text])
                                <p class="flex items-center gap-2.5 py-1 text-xs"><span @class(['w-[4.5rem] shrink-0 rounded-md px-2 py-0.5 text-center', 'bg-key text-ink' => $kind === 'Rule', 'bg-chip text-zinc-600' => $kind !== 'Rule'])>{{ $kind }}</span><span class="truncate text-zinc-900">{{ $text }}</span></p>
                            @endforeach
                            @break
                    @endswitch
                </div>
                <h3 class="mt-5 text-[15px] font-semibold text-zinc-900">{{ $section['heading'] }}</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-zinc-600">{{ $section['body'] }}</p>
                @if (! empty($section['items']))
                    <ul class="mt-3 space-y-1.5 text-[13px] leading-relaxed text-zinc-500">
                        @foreach ($section['items'] as $item)
                            <li class="flex gap-2.5"><span class="mt-2 size-1 shrink-0 rounded-full bg-zinc-300" aria-hidden="true"></span><span>{{ $item }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @if (! empty($section['link']))
                    <a href="{{ $section['link'][0] }}" class="link mt-4 w-fit text-sm font-medium">{{ $section['link'][1] }}</a>
                @endif
            </article>
        @endforeach
    </div>
</x-home-section>
