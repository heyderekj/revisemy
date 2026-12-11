{{-- loop_steps as a row of numbered cards, for pages that don't need a "The problem" column. --}}
<x-home-section>
    @if (! empty($page['steps_heading']))
        <h2 class="text-xl font-semibold tracking-tight text-zinc-900 sm:text-2xl">{{ $page['steps_heading'] }}</h2>
    @endif
    <ol @class(['grid gap-3 sm:grid-cols-3', 'mt-8' => ! empty($page['steps_heading'])])>
        @foreach ($page['loop_steps'] as $index => $step)
            <li class="rounded-2xl bg-surface p-5 ring-1 ring-border">
                <span class="flex size-7 items-center justify-center rounded-full bg-key text-[13px] font-semibold tabular-nums text-ink">{{ $index + 1 }}</span>
                @if (! empty($step['title']))
                    <h3 class="mt-4 text-[15px] font-semibold text-zinc-900">{{ $step['title'] }}</h3>
                @endif
                <p @class(['text-sm leading-relaxed text-zinc-600', 'mt-1.5' => ! empty($step['title']), 'mt-4' => empty($step['title'])])>
                    @if (! empty($step['command']))
                        <code class="font-mono text-[13px] text-zinc-900">{{ $step['command'] }}</code>
                    @endif
                    {{ $step['text'] ?? '' }}
                </p>
            </li>
        @endforeach
    </ol>
</x-home-section>
