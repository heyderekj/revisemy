<footer {{ $attributes->class('border-t border-border px-4 py-10 text-sm text-zinc-500 sm:px-6 lg:px-10') }}>
    <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
        <p class="flex flex-wrap gap-x-5 gap-y-2">
            <a href="/docs" class="transition-colors hover:text-zinc-900">Docs</a>
            <a href="/reviews" class="transition-colors hover:text-zinc-900">Your reviews</a>
            <a href="/changelog" class="transition-colors hover:text-zinc-900">Changelog</a>
            <a href="/privacy" class="transition-colors hover:text-zinc-900">Privacy</a>
            <a href="/terms" class="transition-colors hover:text-zinc-900">Terms</a>
            <a href="https://github.com/heyderekj/revisemy" target="_blank" rel="noreferrer" class="transition-colors hover:text-zinc-900">GitHub ↗</a>
        </p>
        <p class="shrink-0 text-zinc-400">
            © {{ date('Y') }} <a href="https://testamentmade.com" target="_blank" rel="noreferrer" class="transition-colors hover:text-zinc-900">Testament Made, LLC</a>
        </p>
    </div>
</footer>
