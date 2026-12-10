{{-- A docs page: the page's markdown, with the one docs sidebar beside it on a
     wide screen (folded above it on a narrow one) and this page's sections on
     the right. The overview at /docs adds a card for every page. --}}
@php
    $isIndex = $page['slug'] === 'index';
    $isCurrent = fn (array $doc) => $doc['slug'] === $page['slug'];
@endphp

<x-layouts.app
    :title="$isIndex ? 'Docs · ReviseMy' : $page['title'].' · ReviseMy docs'"
    :description="$page['description']"
    :keywords="['ReviseMy docs', 'ReviseMy MCP', 'design review API', 'MCP server docs', 'visual feedback for agents']"
    schema="page"
>
    <x-site-shell fathom="Docs">
        <div class="lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
            {{-- Wide screens: one sidebar for every page, for reviewers and developers alike. --}}
            <aside class="hidden border-r border-border lg:block">
                <x-docs-nav class="sticky top-16 max-h-[calc(100dvh-4rem)] overflow-y-auto px-5 py-8" />
            </aside>

            <div class="min-w-0">
                <x-home-section first>
                    <p class="text-sm font-medium text-muted-foreground">{{ $page['group'] }}</p>
                    <h1 class="mt-3 max-w-2xl text-[clamp(2rem,5vw,2.75rem)] font-semibold leading-[1.08] tracking-tight text-zinc-900">{{ $page['title'] }}</h1>
                    <p class="mt-4 max-w-2xl text-[15px] leading-relaxed text-pretty text-zinc-600 sm:text-base">{{ $page['description'] }}</p>
                </x-home-section>

                <x-home-section joined class="!pt-0">
                    {{-- Phone and tablet: the docs, folded. --}}
                    <details class="group mb-8 rounded-xl bg-card lg:hidden">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-medium text-zinc-900 [&::-webkit-details-marker]:hidden">
                            <span>Docs <span class="font-normal text-zinc-500">· {{ $page['nav'] }}</span></span>
                            <flux:icon.chevron-down variant="micro" class="size-4 text-zinc-500 transition-transform group-open:rotate-180" />
                        </summary>
                        <x-docs-nav class="px-2 pb-4 pt-1" />
                    </details>

                    <div class="xl:grid xl:grid-cols-[minmax(0,1fr)_10rem] xl:gap-10">
                        <article
                            class="rm-docs min-w-0"
                            x-data
                            x-init="$el.querySelectorAll('pre').forEach((pre) => {
                                const button = document.createElement('button');
                                button.type = 'button';
                                button.className = 'rm-docs-copy';
                                button.textContent = 'Copy';
                                button.addEventListener('click', () => {
                                    navigator.clipboard.writeText(pre.querySelector('code')?.textContent ?? pre.textContent);
                                    button.textContent = 'Copied';
                                    setTimeout(() => button.textContent = 'Copy', 1600);
                                });
                                pre.append(button);
                            })"
                        >
                            {!! $rendered['html'] !!}
                        </article>

                        @if (count($rendered['headings']) > 1)
                            <aside class="hidden xl:block">
                                <nav aria-label="On this page" class="sticky top-24 text-[13px]">
                                    <p class="mb-3 font-medium text-muted-foreground">On this page</p>
                                    <ul class="space-y-2 border-l border-border pl-3">
                                        @foreach ($rendered['headings'] as $heading)
                                            <li><a href="#{{ $heading['id'] }}" class="block text-zinc-600 transition-colors hover:text-zinc-900">{{ $heading['text'] }}</a></li>
                                        @endforeach
                                    </ul>
                                </nav>
                            </aside>
                        @endif
                    </div>

                    {{-- The way on, and the way to fix this page. --}}
                    <div class="mt-12 flex flex-col gap-3 border-t border-border pt-6 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex flex-wrap gap-2">
                            @if ($neighbours['previous'])
                                <a href="{{ $neighbours['previous']['path'] }}" class="inline-flex h-8 items-center gap-1.5 rounded-full bg-chip px-3.5 text-sm font-medium text-zinc-700 transition-colors hover:bg-chip-hover">
                                    <flux:icon.arrow-left variant="micro" class="size-3.5" />
                                    {{ $neighbours['previous']['nav'] }}
                                </a>
                            @endif
                            @if ($neighbours['next'])
                                <a href="{{ $neighbours['next']['path'] }}" class="inline-flex h-8 items-center gap-1.5 rounded-full bg-chip px-3.5 text-sm font-medium text-zinc-700 transition-colors hover:bg-chip-hover">
                                    {{ $neighbours['next']['nav'] }}
                                    <flux:icon.arrow-right variant="micro" class="size-3.5" />
                                </a>
                            @endif
                        </div>
                        <p class="font-mono text-xs leading-8 text-muted-foreground">
                            <a href="{{ $editUrl }}" target="_blank" rel="noreferrer" class="underline decoration-border-strong underline-offset-2 transition-colors hover:text-zinc-900">Edit this page on GitHub</a>
                            · <a href="{{ $page['path'] }}.md" class="underline decoration-border-strong underline-offset-2 transition-colors hover:text-zinc-900">Markdown</a>
                        </p>
                    </div>
                </x-home-section>

                @if ($isIndex)
                    <x-link-list
                        heading="Every page"
                        :links="collect($pages)->reject($isCurrent)->map(fn (array $doc) => ['href' => $doc['path'], 'label' => $doc['title'], 'line' => $doc['description'], 'icon' => $doc['icon']])->values()->all()"
                    />
                @endif
            </div>
        </div>
    </x-site-shell>
</x-layouts.app>
