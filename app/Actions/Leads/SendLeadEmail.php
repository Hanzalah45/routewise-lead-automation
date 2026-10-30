<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Mail\LeadEmail;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\Engage\SlaService;
use App\Support\CurrentWorkspace;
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
            throw RuleViolation::because($lead->consent === false ? 'This lead did not agree to be contacted.' : 'This lead has no usable email address, or is spam, held or a duplicate.');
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
            $lead->record('message_failed', "Email from {$actor->name} could not be sent: {$error}");
        } elseif ($status === 'recorded') {
            $lead->record('email_recorded', "Email from {$actor->name} was recorded but not delivered: the mail service in use ('".config('mail.default')."') does not send anything.");
        } else {
            $lead->record('email_sent', "{$actor->name} emailed {$lead->email}: {$subject}", ['message' => $message->id]);
            $this->sla->markContacted($lead->refresh(), $actor->name, 'email', 'sent an email');
            \App\Services\Engage\HandoverDetector::clear($lead->refresh(), $actor->name);
        }

        return $message;
    }
}
