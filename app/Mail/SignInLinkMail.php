<?php

namespace App\Mail;

use App\Models\SignInLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SignInLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your ReviseMy sign-in link');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.sign-in-link',
            text: 'emails.sign-in-link-text',
            with: ['url' => $this->url, 'minutes' => SignInLink::MINUTES],
        );
    }
}
