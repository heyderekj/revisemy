<x-mail.layout title="Sign in to ReviseMy" action="Sign in" :url="$url" :preheader="'Your sign-in link works once, for the next '.$minutes.' minutes.'">
    Press the button to open your reviews in this browser. The link works once, for the next {{ $minutes }} minutes.
    <x-slot:note>If you didn’t ask for this, you can ignore it. Nothing changes until the link is opened.</x-slot:note>
</x-mail.layout>
