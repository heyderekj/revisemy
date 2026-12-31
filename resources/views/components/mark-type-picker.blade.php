{{-- What kind of mark this is, by name, behind the first button of
     components/mark-options. Shared by the note on the review page and in the
     inline review, so each brings its own x-model. --}}
<div role="radiogroup" aria-label="Kind of mark" class="flex flex-wrap items-center gap-1" data-mark-type>
    @foreach (\App\Models\Annotation::severityLabels() as $value => $label)
        <label class="flex h-9 cursor-pointer items-center rounded-full bg-chip px-2.5 text-sm font-medium whitespace-nowrap text-zinc-700 transition-colors hover:bg-chip-hover has-checked:bg-foreground has-checked:text-background has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-key md:h-7 md:text-xs">
            <input type="radio" name="mark-type" value="{{ $value }}" {{ $attributes->class('sr-only') }}>
            {{ $label }}
        </label>
    @endforeach
</div>
