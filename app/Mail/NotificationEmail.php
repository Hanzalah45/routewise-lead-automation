<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An internal alert (a hot lead, a reply, an overdue follow-up) sent to a team member. Plain text, from the platform address. */
class NotificationEmail extends Mailable
{
    public function __construct(public readonly string $subjectLine, public readonly string $text) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: str_replace(["\r", "\n"], ' ', $this->subjectLine));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.notification', with: ['body' => $this->text]);
    }
}
