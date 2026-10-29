<?php

namespace App\Notifications;

use App\Models\ContactRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the team's own inbox only. Nothing is ever sent to the person who filled in the form. */
class ContactRequestReceived extends Notification
{
    public function __construct(private readonly ContactRequest $request) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $r = $this->request;

        return (new MailMessage)
            ->replyTo($r->email, $r->name)
            ->subject('['.config('app.name').'] '.(ContactRequest::INTERESTS[$r->interest] ?? 'Contact').': '.$r->name)
            ->line("From: {$r->name} <{$r->email}>".($r->company ? " ({$r->company})" : ''))
            ->line('Team size: '.($r->team_size ?? 'not given'))
            ->line($r->message);
    }
}
