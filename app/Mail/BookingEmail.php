<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A plain-text email to a customer about their own booking: confirmation, reminder or cancellation. Sent from the platform address in the business's name. */
class BookingEmail extends Mailable
{
    public function __construct(public readonly string $subjectLine, public readonly string $text, private readonly string $workspaceName, private readonly ?string $replyAddress = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(\App\Services\Integrations\WorkspaceMail::fromAddress(), $this->workspaceName),
            replyTo: $this->replyAddress ? [new Address($this->replyAddress, $this->workspaceName)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.booking', with: ['body' => $this->text, 'workspaceName' => $this->workspaceName]);
    }
}
