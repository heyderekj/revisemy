<x-layouts.app title="Join a workspace — ReviseMy" description="Accept an invite to review together on ReviseMy." robots="noindex, nofollow">
    @if ($invite)
        <x-account-card icon="user-group">
            <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ $inviter ? $inviter.' invited you' : 'You’re invited' }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">
                Join as <span class="font-medium text-foreground">{{ $invite->email }}</span> to review together.
            </p>

            <ul class="mt-5 space-y-2.5 text-sm text-foreground">
                @foreach ([
                    'The same reviews, marks and decisions',
                    'Your agent can work on them too',
                    'One set of credits for everyone',
                ] as $line)
                    <li class="flex items-start gap-2.5">
                        <span class="mt-0.5 inline-flex size-4 shrink-0 items-center justify-center rounded-full bg-key text-ink">
                            <flux:icon.check variant="micro" class="size-3" />
                        </span>
                        {{ $line }}
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('team.accept', ['token' => $token]) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Join</button>
            </form>

            <x-slot:footer>This browser signs in as you when you join.</x-slot:footer>
        </x-account-card>
    @else
        <x-account-card icon="clock">
            <h1 class="text-2xl font-semibold tracking-tight text-foreground">This invite has expired</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">It was used already, or it’s more than {{ \App\Models\WorkspaceInvite::DAYS }} days old. Ask whoever invited you to send a new one.</p>
        </x-account-card>
    @endif
</x-layouts.app>
