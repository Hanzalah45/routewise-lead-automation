<?php

namespace App\Notifications;

use App\Models\Workspace;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The emailed invitation. The link carries the one-time token; only its hash is stored in the database. */
class WorkspaceInvitation extends Notification
{
    public function __construct(private readonly Workspace $workspace, private readonly string $role, private readonly string $token, private readonly string $inviterName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You are invited to {$this->workspace->name} on ".config('app.name'))
            ->greeting('Hello,')
            ->line("{$this->inviterName} invited you to join {$this->workspace->name} as ".\App\Support\Roles::label($this->role).'.')
            ->action('Review the invitation', route('invitations.show', $this->token))
            ->line('The link works for '.\App\Models\Invitation::VALID_DAYS.' days and only for this email address. If you did not expect this, ignore the message.');
    }
}
