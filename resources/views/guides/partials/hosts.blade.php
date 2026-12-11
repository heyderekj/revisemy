@php($first = ! empty($page['hosts_first']))
<x-home-section id="hosts" :joined="$first">
    @unless ($first)
        <h2 class="text-xl font-semibold tracking-tight text-zinc-900 sm:text-2xl">Connect your assistant</h2>
        <p class="mt-3 max-w-2xl text-[15px] leading-relaxed text-pretty text-zinc-600">
            One address for every assistant. Most connect by pasting it and clicking Connect; the rest take a try token.
        </p>
    @endunless
    <div @class(['mt-8' => ! $first])>
        <livewire:connect-hub />
    </div>
</x-home-section>
