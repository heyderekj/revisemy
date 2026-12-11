<x-layouts.app title="Join a workspace — ReviseMy" description="Accept an invite to review together on ReviseMy." robots="noindex, nofollow">
    @if ($invite)
        <x-account.panel icon="user-plus">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">{{ $inviter ? $inviter.' invited you' : 'You’re invited' }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">Join as <span class="font-medium text-foreground">{{ $invite->email }}</span> to see the same reviews, marks and decisions. This browser signs in as you.</p>
            <form method="POST" action="{{ route('team.accept', ['token' => $token]) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Join</button>
            </form>
        </x-account.panel>
    @else
        <x-account.panel icon="clock">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">This invite has expired</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">It was used already, or it’s more than {{ \App\Models\WorkspaceInvite::DAYS }} days old. Ask whoever invited you to send a new one.</p>
            <x-slot:below>
                <a href="{{ url('/') }}" class="link">Back to ReviseMy</a>
            </x-slot:below>
        </x-account.panel>
    @endif
</x-layouts.app>
