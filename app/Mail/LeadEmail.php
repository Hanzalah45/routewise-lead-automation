<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A plain-text email from a person at the workspace to a lead. It is sent from the platform's address with the person's name, and replies go
 * to the person's own address: HizFlow does not read mailboxes, so a reply arrives in their ordinary inbox and not in this app.
 */
class LeadEmail extends Mailable
{
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $text,
        private readonly string $senderName,
        private readonly string $senderEmail,
        private readonly string $workspaceName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(\App\Services\Integrations\WorkspaceMail::fromAddress(), "{$this->senderName} ({$this->workspaceName})"),
            replyTo: [new Address($this->senderEmail, $this->senderName)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.lead', with: ['body' => $this->text, 'senderName' => $this->senderName, 'workspaceName' => $this->workspaceName]);
    }
}
