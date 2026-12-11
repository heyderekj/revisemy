<x-layouts.app title="Sign in — ReviseMy" description="Sign in with your email to open your reviews in any browser." robots="noindex, nofollow">
    @if ($sent)
        <x-account-card icon="envelope">
            <h1 class="text-2xl font-semibold tracking-tight text-foreground">Check your email</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">
                We sent a sign-in link to <span class="font-medium text-foreground">{{ $sent }}</span>. Open it in the browser you want to use. It works once, for the next {{ \App\Models\SignInLink::MINUTES }} minutes.
            </p>

            <div class="mt-6 flex flex-col gap-2.5">
                <form method="POST" action="{{ route('account.send') }}">
                    @csrf
                    <input type="hidden" name="email" value="{{ $sent }}">
                    <button type="submit" class="btn-quiet inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Send it again</button>
                </form>
                <a href="{{ route('account.sign-in') }}" class="inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium text-muted-foreground transition-colors hover:text-foreground">Use a different email</a>
            </div>

            <x-slot:footer>Nothing there? It comes from ReviseMy, so check your spam folder too.</x-slot:footer>
        </x-account-card>
    @else
        <x-account-card>
            <h1 class="text-2xl font-semibold tracking-tight text-foreground">Sign in</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">
                @if ($hasWorkspace)
                    The reviews in this browser come with you, and open anywhere you sign in.
                @else
                    Open your reviews in any browser and invite your team.
                @endif
            </p>

            <form method="POST" action="{{ route('account.send') }}" class="mt-6">
                @csrf
                <label for="email" class="text-xs font-medium text-muted-foreground">Email</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    autocomplete="email"
                    autofocus
                    required
                    placeholder="you@studio.com"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                    class="mt-1.5 h-11 w-full rounded-xl bg-well px-3.5 text-sm text-foreground outline-none ring-1 ring-transparent transition-shadow placeholder:text-zinc-400 focus:ring-2 focus:ring-key aria-invalid:ring-2 aria-invalid:ring-problem-ink/60"
                >
                @error('email')
                    <p id="email-error" class="mt-2 text-sm text-problem-ink" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-lit mt-4 inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Email me a sign-in link</button>
            </form>

            <p class="mt-4 text-xs leading-relaxed text-muted-foreground">No password. We only use your email to sign you in.</p>

            <x-slot:footer>
                You don’t need an account to review. <a href="{{ route('reviews.new') }}" class="link">Start a review</a> without one.
            </x-slot:footer>
        </x-account-card>
    @endif
</x-layouts.app>
