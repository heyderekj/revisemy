{{-- The sign for each kind of mark. --}}
@props(['kind'])
<svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" {{ $attributes->class('shrink-0') }}><path d="{{ [
    \App\Models\Annotation::SEVERITY_MUST_FIX => 'M8 3.2v5.6M8 12.2v.1',
    \App\Models\Annotation::SEVERITY_NIT => 'M3 8.6c1.4-2 3.2-2 5 0s3.6 2 5 0',
    \App\Models\Annotation::SEVERITY_QUESTION => 'M5.8 6.2a2.2 2.2 0 1 1 3.2 2c-.7.4-1 .8-1 1.5M8 12.3v.1',
    \App\Models\Annotation::SEVERITY_KEEP => 'M8 13S2.8 9.9 2.8 6.4A2.7 2.7 0 0 1 8 5.2a2.7 2.7 0 0 1 5.2 1.2C13.2 9.9 8 13 8 13z',
][$kind] }}" /></svg>
