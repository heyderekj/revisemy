@component('emails.layout', [
    'preheader' => "Join to see the same reviews, marks and decisions.",
    'heading' => "{$inviter} invited you to ReviseMy",
    'actionUrl' => $url,
    'actionLabel' => 'Join',
])
    You’ll see the same reviews, marks and decisions, and your agent can work on them too. The invite lasts {{ $days }} days.

    @slot('note')
        If you weren’t expecting this, you can ignore it.
    @endslot
@endcomponent
