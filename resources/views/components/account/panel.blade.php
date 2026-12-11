@props([
    // envelope | key | user-plus | clock: the glyph in the yellow badge.
    'icon' => 'key',
])

{{-- Sign-in, check-your-email, open-the-link and invite screens share this: the mark, one card, a way home. --}}
<div class="rm-desk flex min-h-svh flex-col">
    <main class="rm-shell overflow-y-auto">
        <div class="flex min-h-full flex-1 flex-col px-5 py-6 sm:px-8 sm:py-8">
            <a href="{{ url('/') }}" class="inline-flex w-fit items-center rounded-full outline-offset-4" aria-label="ReviseMy home">
                <x-revisemy-logo variant="wordmark" size="sm" class="[&>span:last-child]:text-foreground" />
            </a>

            <div class="flex flex-1 items-center justify-center py-12">
                <div class="w-full max-w-sm">
                    <div class="rounded-3xl bg-surface p-7 ring-1 ring-border sm:p-8">
                        <span class="flex size-11 items-center justify-center rounded-2xl bg-key text-ink" aria-hidden="true">
                            @switch($icon)
                                @case('envelope') <flux:icon.envelope variant="outline" class="size-5" /> @break
                                @case('user-plus') <flux:icon.user-plus variant="outline" class="size-5" /> @break
                                @case('clock') <flux:icon.clock variant="outline" class="size-5" /> @break
                                @default <flux:icon.key variant="outline" class="size-5" />
                            @endswitch
                        </span>
                        <div class="mt-6">
                            {{ $slot }}
                        </div>
                    </div>
                    @isset($below)
                        <div class="mt-5 text-center text-xs leading-relaxed text-muted-foreground">{{ $below }}</div>
                    @endisset
                </div>
            </div>
        </div>
    </main>
</div>
