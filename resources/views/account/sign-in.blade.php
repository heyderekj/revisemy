<x-layouts.app title="Sign in — ReviseMy" description="Sign in with your email to open your reviews in any browser." robots="noindex, nofollow">
    @if ($sent)
        <x-account.panel icon="envelope">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">Check your email</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">We sent a sign-in link to <span class="font-medium text-foreground">{{ $sent }}</span>. It works once, for the next {{ \App\Models\SignInLink::MINUTES }} minutes.</p>
            <p class="mt-4 text-sm leading-relaxed text-pretty text-muted-foreground">It comes from {{ config('mail.from.address') }}. If it isn’t there in a minute, look in spam.</p>
            <x-slot:below>
                <a href="{{ route('account.sign-in') }}" class="link">Use a different email</a>
            </x-slot:below>
        </x-account.panel>
    @else
        <x-account.panel icon="key">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">Sign in</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">
                @if ($hasWorkspace)
                    Your reviews in this browser come with you, and open anywhere you sign in.
                @else
                    Open your reviews in any browser. You don’t need an account to review.
                @endif
            </p>

            <form method="POST" action="{{ route('account.send') }}" class="mt-6 space-y-3">
                @csrf
                <label for="email" class="text-sm font-medium text-foreground">Email</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    autocomplete="email"
                    autofocus
                    required
                    placeholder="you@studio.com"
                    class="w-full rounded-xl bg-well px-3.5 py-3 text-sm text-foreground outline-none ring-1 ring-border placeholder:text-zinc-400 focus:ring-2 focus:ring-key"
                >
                @error('email')
                    <p class="text-sm text-problem-ink" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Email me a sign-in link</button>
            </form>
            <p class="mt-4 text-xs leading-relaxed text-muted-foreground">No password. Try tokens and connected assistants keep working either way.</p>
            <x-slot:below>
                <a href="{{ url('/') }}" class="link">Back to ReviseMy</a>
                <span aria-hidden="true">·</span>
                <a href="{{ url('/privacy') }}" class="link">Privacy</a>
            </x-slot:below>
        </x-account.panel>
    @endif
</x-layouts.app>
