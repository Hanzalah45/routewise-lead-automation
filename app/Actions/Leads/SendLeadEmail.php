<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Mail\LeadEmail;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\Engage\SlaService;
use App\Support\CurrentWorkspace;
use App\Support\Say;
use Illuminate\Support\Facades\Mail;

/**
 * A person writes an email to a lead from the lead page. What the record says is exactly what happened:
 *  - "sent"     the configured mail service accepted the message (that is not proof it reached the inbox);
 *  - "recorded" the mail service in use does not deliver (log, array or null), so nothing left this app;
 *  - "failed"   the mail service refused it, with its reason.
 * Only a message that was really handed to a mail service counts as first contact. The email never switches to another channel.
 */
class SendLeadEmail
{
    public const DAILY_LIMIT = 300;

    public const NEW_WORKSPACE_LIMIT = 20;

    public function __construct(private readonly SlaService $sla, private readonly CurrentWorkspace $workspace) {}

    public static function canEmail(Lead $lead): bool
    {
        return filled($lead->email_normalized) && $lead->consent !== false
            && ! in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true);
    }

    public static function delivers(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array', 'null'], true);
    }

    public function handle(Lead $lead, string $subject, string $body, User $actor): Message
    {
        if (! self::canEmail($lead)) {
            throw RuleViolation::because($lead->consent === false ? __('This lead did not agree to be contacted.') : __('This lead has no usable email address, or is spam, held or a duplicate.'));
        }

        // A daily ceiling per workspace on mail that really leaves, so one account (or a stolen session) cannot use the platform's address to send bulk mail.
        $limitKey = 'lead-email:'.($this->workspace->id() ?? 0);
        if (self::delivers()) {
            // A workspace in its first day is held to a small number, so a throw-away sign-up cannot be used to send bulk mail.
            $limit = $this->workspace->get()?->created_at?->gt(now()->subDay()) ? self::NEW_WORKSPACE_LIMIT : self::DAILY_LIMIT;
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limitKey, $limit)) {
                throw RuleViolation::because(($limit === self::NEW_WORKSPACE_LIMIT ? __('This workspace reached its limit of :limit emails a day (new workspaces start with a lower limit). Try again tomorrow.', ['limit' => $limit]) : __('This workspace reached its limit of :limit emails a day. Try again tomorrow.', ['limit' => $limit])));
            }
            \Illuminate\Support\Facades\RateLimiter::hit($limitKey, 86400);
        }

        $status = self::delivers() ? 'sent' : 'recorded';
        $error = null;
        try {
            Mail::to($lead->email)->send(new LeadEmail($subject, $body, $actor->name, $actor->email, $this->workspace->require()->name));
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
            $error = mb_substr($e->getMessage(), 0, 180);
        }

        $message = Message::create([
            'lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'email', 'kind' => 'manual', 'subject' => $subject, 'reply_to' => $actor->email, 'body' => $body,
            'status' => $status, 'sender' => $actor->name, 'external_id' => null, 'error' => $error,
        ]);

        if ($status === 'failed') {
            $lead->record('message_failed', Say::t('Email from :name could not be sent: :error', ['name' => $actor->name, 'error' => (string) $error]));
        } elseif ($status === 'recorded') {
            $lead->record('email_recorded', Say::t('Email from :name was recorded but not delivered: email sending is switched off, so nothing left HizFlow.', ['name' => $actor->name]));
        } else {
            $lead->record('email_sent', Say::t(':name emailed :email: :subject', ['name' => $actor->name, 'email' => (string) $lead->email, 'subject' => $subject]), ['message' => $message->id]);
            $this->sla->markContacted($lead->refresh(), $actor->name, 'email', 'sent an email');
            \App\Services\Engage\HandoverDetector::clear($lead->refresh(), $actor->name);
        }

        return $message;
    }
}
