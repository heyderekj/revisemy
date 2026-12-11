<x-layouts.app title="Join a workspace — ReviseMy" description="Accept an invite to review together on ReviseMy." robots="noindex, nofollow">
    <div class="rm-desk flex min-h-svh flex-col">
        <main class="rm-shell overflow-y-auto px-5 py-10 sm:px-8 sm:py-16">
            <div class="mx-auto w-full max-w-md">
                @if ($invite)
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ $inviter ? $inviter.' invited you' : 'You’re invited' }}</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">Join as {{ $invite->email }} to see the same reviews, marks and decisions. This browser signs in as you.</p>
                    <form method="POST" action="{{ route('team.accept', ['token' => $token]) }}" class="mt-6">
                        @csrf
                        <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Join</button>
                    </form>
                @else
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">This invite has expired</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">It was used already, or it’s more than {{ \App\Models\WorkspaceInvite::DAYS }} days old. Ask whoever invited you to send a new one.</p>
                @endif
            </div>
        </main>
    </div>
</x-layouts.app>
