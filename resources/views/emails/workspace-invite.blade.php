<x-mail.layout :title="$inviter.' invited you to ReviseMy'" action="Join" :url="$url" :preheader="'See the same reviews, marks and decisions as '.$inviter.'.'">
    You’ll see the same reviews, marks and decisions, and your agent can work on them too. No password needed. The invite lasts {{ $days }} days.
    <x-slot:note>If you weren’t expecting this, you can ignore it.</x-slot:note>
</x-mail.layout>
