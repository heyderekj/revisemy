{{-- What kind of mark this is, one press each. The picked one says its name.
     Shared by the note on the review page and in the inline review, so each
     brings its own x-model. --}}
@php($icons = [
    \App\Models\Annotation::SEVERITY_MUST_FIX => 'M8 3.2v5.6M8 12.2v.1',
    \App\Models\Annotation::SEVERITY_NIT => 'M3 8.6c1.4-2 3.2-2 5 0s3.6 2 5 0',
    \App\Models\Annotation::SEVERITY_QUESTION => 'M5.8 6.2a2.2 2.2 0 1 1 3.2 2c-.7.4-1 .8-1 1.5M8 12.3v.1',
    \App\Models\Annotation::SEVERITY_KEEP => 'M8 13S2.8 9.9 2.8 6.4A2.7 2.7 0 0 1 8 5.2a2.7 2.7 0 0 1 5.2 1.2C13.2 9.9 8 13 8 13z',
])
<div role="radiogroup" aria-label="Kind of mark" class="flex items-center gap-0.5" data-mark-type>
    @foreach (\App\Models\Annotation::severityLabels() as $value => $label)
        <label title="{{ $label }}"
            class="group/type flex h-10 min-w-10 cursor-pointer items-center justify-center gap-1 rounded-full text-sm font-medium text-muted-foreground transition-colors hover:bg-chip has-checked:bg-foreground has-checked:pr-3 has-checked:pl-2 has-checked:text-background has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-key md:h-8 md:min-w-8 md:text-xs">
            <input type="radio" name="mark-type" value="{{ $value }}" {{ $attributes->class('sr-only') }}>
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0"><path d="{{ $icons[$value] }}" /></svg>
            <span class="sr-only whitespace-nowrap group-has-checked/type:not-sr-only">{{ $label }}</span>
        </label>
    @endforeach
</div>
