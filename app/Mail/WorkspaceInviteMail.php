<?php

namespace App\Mail;

use App\Models\WorkspaceInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $url, public string $inviter) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->inviter} invited you to review with them on ReviseMy");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.workspace-invite',
            text: 'emails.workspace-invite-text',
            with: ['url' => $this->url, 'inviter' => $this->inviter, 'days' => WorkspaceInvite::DAYS],
        );
    }
}
