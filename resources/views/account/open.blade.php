<x-layouts.app title="Sign in — ReviseMy" description="Finish signing in to ReviseMy." robots="noindex, nofollow">
    <div class="rm-desk flex min-h-svh flex-col">
        <main class="rm-shell overflow-y-auto px-5 py-10 sm:px-8 sm:py-16">
            <div class="mx-auto w-full max-w-md">
                @if ($email)
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">Sign in as {{ $email }}</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">This browser opens your reviews from now on.</p>
                    <form method="POST" action="{{ route('account.enter', ['token' => $token]) }}" class="mt-6">
                        @csrf
                        <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Sign in</button>
                    </form>
                @else
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">This link has expired</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">Sign-in links work once, for {{ \App\Models\SignInLink::MINUTES }} minutes.</p>
                    <a href="{{ route('account.sign-in') }}" class="btn-lit mt-6 inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Get a new link</a>
                @endif
            </div>
        </main>
    </div>
</x-layouts.app>
