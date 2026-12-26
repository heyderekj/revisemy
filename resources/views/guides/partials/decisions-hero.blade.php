{{-- /decisions: a project's record, and the same record as the agent reads it. Illustrative, drawn with tokens. --}}
@php
    $record = [
        ['Rule', 'Buttons stay fully round', 'Every page'],
        ['Kept', 'The dark header on pricing', '/pricing'],
        ['Answered', 'Use the client’s photos, not stock', '/'],
        ['Fixed', 'Footer links wrap on phones', 'Every page'],
        ['Approved', 'Pass 3 of the homepage', '/'],
    ];
@endphp

<div class="mt-10 grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]" aria-hidden="true">
    <div class="rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm font-semibold text-zinc-900">Decisions</p>
            <p class="truncate text-xs text-zinc-500">studio.com · 5 settled</p>
        </div>
        <ul class="mt-4 divide-y divide-border">
            @foreach ($record as [$kind, $text, $where])
                <li class="flex items-center gap-3 py-2.5">
                    <span @class([
                        'w-[4.75rem] shrink-0 rounded-md px-2 py-0.5 text-center text-xs',
                        'bg-key text-ink' => $kind === 'Rule',
                        'bg-chip text-zinc-600' => $kind !== 'Rule',
                    ])>{{ $kind }}</span>
                    <span class="min-w-0 flex-1 truncate text-sm text-zinc-900">{{ $text }}</span>
                    <span class="hidden shrink-0 text-xs text-zinc-500 sm:inline">{{ $where }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 flex gap-2">
            <span class="flex h-9 min-w-0 flex-1 items-center rounded-full bg-well px-3.5 text-sm text-zinc-400 ring-1 ring-border">Add a rule for this project</span>
            <span class="btn-lit inline-flex h-9 shrink-0 items-center rounded-full px-4 text-sm font-medium">Add</span>
        </div>
    </div>

    <div class="flex flex-col rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
        <p class="text-sm font-semibold text-zinc-900">What your agent reads</p>
        <pre class="mt-4 flex-1 overflow-x-auto rounded-2xl bg-well p-4 font-mono text-[12px] leading-relaxed text-zinc-600"><span class="text-zinc-900">get_project_context</span>({ project: "studio.com" })

{
  decisions: [
    { kind: "rule", text: "Buttons stay fully round" },
    { kind: "keep", text: "The dark header on pricing" },
    { kind: "answer", text: "Use the client’s photos…" },
    …
  ]
}</pre>
        <p class="pt-4 text-xs text-zinc-500">It also arrives with every review, so the agent checks before it changes anything.</p>
    </div>
</div>
