{{-- /teams: what a workspace with people in it looks like. Illustrative, drawn with tokens. --}}
@php
    $people = [
        ['MR', 'maya@studio.com', 'Owner'],
        ['AM', 'ana@studio.com', 'Member'],
        ['JP', 'jordan@studio.com', 'Member'],
    ];
    $credits = (int) config('billing.plans.pro.credits', 150);
    $decisions = [
        ['Rule', 'Buttons stay fully round'],
        ['Kept', 'Header stays dark on the pricing page'],
        ['Answered', 'Use the client’s photos, not stock'],
        ['Fixed', 'Footer links wrap on phones'],
        ['Approved', 'Pass 3 of the homepage'],
    ];
@endphp

<div class="mt-10 grid gap-3 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]" aria-hidden="true">
    <div class="rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
        <div class="flex items-center justify-between">
            <p class="text-sm font-semibold text-zinc-900">People</p>
            <p class="text-xs text-zinc-500">{{ $credits }} credits a month, shared</p>
        </div>
        <ul class="mt-4 divide-y divide-border">
            @foreach ($people as [$initials, $email, $role])
                <li class="flex items-center gap-3 py-2.5">
                    <span @class([
                        'flex size-8 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold',
                        'bg-key text-ink' => $role === 'Owner',
                        'bg-chip text-zinc-700' => $role !== 'Owner',
                    ])>{{ $initials }}</span>
                    <span class="min-w-0 flex-1 truncate text-sm text-zinc-900">{{ $email }}</span>
                    <span class="rounded-md bg-chip px-2 py-0.5 text-xs text-zinc-600">{{ $role }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 flex gap-2">
            <span class="flex h-9 min-w-0 flex-1 items-center rounded-full bg-well px-3.5 text-sm text-zinc-400 ring-1 ring-border">sam@client.com</span>
            <span class="btn-lit inline-flex h-9 shrink-0 items-center rounded-full px-4 text-sm font-medium">Invite</span>
        </div>
    </div>

    <div class="flex flex-col rounded-3xl bg-surface p-5 ring-1 ring-border sm:p-6">
        <p class="text-sm font-semibold text-zinc-900">Decisions everyone works from</p>
        <ul class="mt-4 space-y-2.5">
            @foreach ($decisions as [$kind, $text])
                <li class="flex items-start gap-2.5">
                    <span class="mt-px w-[4.75rem] shrink-0 rounded-md bg-chip px-2 py-0.5 text-center text-xs text-zinc-600">{{ $kind }}</span>
                    <span class="text-sm leading-snug text-zinc-700">{{ $text }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-auto pt-5 text-xs text-zinc-500">Every agent in the workspace reads the same record, through <code class="font-mono text-[11px] text-zinc-900">get_project_context</code>.</p>
    </div>
</div>
