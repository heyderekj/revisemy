<x-layouts.app title="Sign in — ReviseMy" description="Finish signing in to ReviseMy." robots="noindex, nofollow">
    @if ($email)
        <x-account.panel icon="key">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">Sign in as {{ $email }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">This browser opens your reviews from now on.</p>
            <form method="POST" action="{{ route('account.enter', ['token' => $token]) }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-lit inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Sign in</button>
            </form>
            <x-slot:below>
                Not you? <a href="{{ route('account.sign-in') }}" class="link">Use a different email</a>
            </x-slot:below>
        </x-account.panel>
    @else
        <x-account.panel icon="clock">
            <h1 class="text-xl font-semibold tracking-tight text-foreground">This link has expired</h1>
            <p class="mt-2 text-sm leading-relaxed text-pretty text-muted-foreground">Sign-in links work once, for {{ \App\Models\SignInLink::MINUTES }} minutes. Ask for a new one and it’ll be in your inbox in a moment.</p>
            <a href="{{ route('account.sign-in') }}" class="btn-lit mt-6 inline-flex h-11 w-full items-center justify-center rounded-full text-sm font-medium">Get a new link</a>
        </x-account.panel>
    @endif
</x-layouts.app>
