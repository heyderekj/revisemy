<x-layouts.app title="Sign in — ReviseMy" description="Sign in with your email to open your reviews in any browser." robots="noindex, nofollow">
    <div class="rm-desk flex min-h-svh flex-col">
        <main class="rm-shell overflow-y-auto px-5 py-10 sm:px-8 sm:py-16">
            <div class="mx-auto w-full max-w-md">
                @if ($sent)
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">Check your email</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">We sent a sign-in link to {{ $sent }}. It works once, for the next {{ \App\Models\SignInLink::MINUTES }} minutes.</p>
                    <a href="{{ route('account.sign-in') }}" class="link mt-6 inline-block text-sm">Use a different email</a>
                @else
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">Sign in</h1>
                    <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">
                        @if ($hasWorkspace)
                            Your reviews in this browser come with you, and open anywhere you sign in.
                        @else
                            Open your reviews in any browser. You don’t need an account to review. Try tokens and connected assistants keep working.
                        @endif
                    </p>

                    <form method="POST" action="{{ route('account.send') }}" class="mt-6 space-y-3">
                        @csrf
                        <label for="email" class="sr-only">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            autocomplete="email"
                            required
                            placeholder="you@studio.com"
                            class="w-full rounded-xl bg-well px-3 py-2.5 text-sm text-foreground outline-none ring-1 ring-transparent placeholder:text-zinc-400 focus:ring-zinc-400"
                        >
                        @error('email')
                            <p class="text-sm text-problem-ink" role="alert">{{ $message }}</p>
                        @enderror
                        <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Email me a sign-in link</button>
                    </form>
                    <p class="mt-4 text-xs text-muted-foreground">No password. We only use your email to sign you in.</p>
                @endif
            </div>
        </main>
    </div>
</x-layouts.app>
