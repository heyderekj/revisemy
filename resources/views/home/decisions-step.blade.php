{{-- The fifth card in the homepage loop: the agent keeps what you decided. Links to #decisions. --}}
<li class="flex flex-col gap-3">
    <div class="flex h-52 flex-col gap-1.5 rounded-2xl bg-raised p-4 shadow-sm ring-1 ring-border" aria-hidden="true">
        <p class="text-[11px] text-zinc-500">Decisions · studio.com</p>
        @foreach ([['Rule', 'Buttons stay round'], ['Kept', 'Dark header on pricing'], ['Answered', 'Client photos, not stock'], ['Approved', 'Homepage, pass 3']] as [$k, $t])
            <p class="flex items-center gap-2 text-xs"><span @class(['w-16 shrink-0 rounded px-1.5 py-0.5 text-center text-[10px]', 'bg-key text-ink' => $k === 'Rule', 'bg-chip text-zinc-600' => $k !== 'Rule'])>{{ $k }}</span><span class="truncate text-zinc-900">{{ $t }}</span></p>
        @endforeach
        <p class="mt-auto rounded-lg bg-zinc-900 px-2.5 py-2 text-xs text-zinc-50">Checked 4 decisions before pass 4</p>
    </div>
    <p class="flex items-center gap-2 text-[15px] font-medium text-zinc-900"><code class="rounded-full bg-raised px-2.5 py-0.5 font-mono text-[13px] font-normal ring-1 ring-border">remember</code> It keeps what you decided</p>
</li>
