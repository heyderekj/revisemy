@component('emails.layout', [
    'preheader' => "Your link works once, for the next {$minutes} minutes.",
    'heading' => 'Sign in to ReviseMy',
    'actionUrl' => $url,
    'actionLabel' => 'Sign in',
])
    Press the button to open your reviews in this browser. The link works once, for the next {{ $minutes }} minutes.

    @slot('note')
        If you didn’t ask for this, you can ignore it. Nothing changes until the link is opened.
    @endslot
@endcomponent
