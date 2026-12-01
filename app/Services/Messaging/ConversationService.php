<?php

namespace App\Services\Messaging;

use App\Models\Lead;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Services\Ai\LeadQualifier;
use App\Services\Engage\EngageSettings;
use App\Services\Engage\SlaService;
use Illuminate\Support\Str;
use App\Support\Say;

/**
 * The lead's conversation: an instant first reply, replies from the lead, and messages from agents.
 *  - Only leads who gave consent and have a valid phone number are ever messaged.
 *  - An agent's message counts as the first contact for the response clock; the assistant's automatic reply does not.
 *  - When the lead replies, the answer is read again with the replies included, so team size, timeline and urgency can sharpen.
 */
class ConversationService
{
    public function __construct(
        private readonly EngageSettings $settings,
        private readonly LeadQualifier $qualifier,
        private readonly SlaService $sla,
    ) {}

    /** This workspace's channel: its own WhatsApp connection if it has one, else the simulated one. */
    public function channel(): MessageChannel
    {
        return app(MessageChannel::class);
    }

    public function canMessage(Lead $lead): bool
    {
        return $lead->consent === true && filled($lead->phone_e164) && $lead->tier !== 'spam'
            && ! in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true);
    }

    /** Sends the assistant's instant reply once per lead, if auto-reply is on and the lead may be messaged. */
    public function autoReply(Lead $lead): ?Message
    {
        if (! $this->settings->autoReplyEnabled() || ! $this->canMessage($lead) || $lead->messages()->where('kind', 'auto')->exists()) {
            return null;
        }
        // A public form can name any phone number, so the instant reply has a daily ceiling per workspace: it cannot be turned into a way to message strangers in bulk.
        if (Message::where('kind', 'auto')->where('created_at', '>=', now()->subDay())->count() >= self::AUTO_REPLY_PER_DAY) {
            $lead->record('autoreply_skipped', Say::t('The instant reply was not sent: this workspace reached its daily limit of :limit automatic replies.', ['limit' => self::AUTO_REPLY_PER_DAY]));

            return null;
        }

        $message = $this->deliver($lead, $this->firstMessage($lead), 'auto', 'HizFlow assistant');
        $lead->record('autoreply', $message->status === 'failed'
            ? Say::t('The instant reply could not be sent: :error', ['error' => (string) $message->error])
            : ($this->channel()->isSimulated() ? Say::t('Instant reply recorded (simulated, nothing was sent).') : Say::t('Instant reply sent on WhatsApp.')));

        return $message;
    }

    public const AUTO_REPLY_PER_DAY = 200;

    /** A reply that is only a stop word, in the common languages, with any punctuation around it. */
    public static function isOptOut(string $body): bool
    {
        $plain = mb_strtoupper(trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', '', $body)));

        return in_array($plain, ['STOP', 'STOP ALL', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'OPT OUT', 'OPTOUT', 'BAJA', 'ARRET', 'ARRÊT', 'STOPP'], true);
    }

    /** An agent writes to the lead. A message that went out counts as first contact. */
    public function sendManual(Lead $lead, string $body, string $by): Message
    {
        $message = $this->deliver($lead, trim($body), 'manual', $by);
        if ($message->status === 'failed') {
            $lead->record('message_failed', Say::t('Message from :name could not be sent: :error', ['name' => $by, 'error' => (string) $message->error]));
        } elseif (! in_array($message->status, ['sent', 'delivered', 'read'], true)) {
            // Honest state: a message that was only recorded (no WhatsApp connected, or a simulated channel) reached nobody, so it is not first contact.
            $lead->record('message_recorded', Say::t('Message from :name was recorded but not delivered: WhatsApp is not connected, so nothing was sent. It does not count as first contact.', ['name' => $by]));
        } else {
            $this->sla->markContacted($lead->refresh(), $by, 'whatsapp', 'sent a WhatsApp message');
            \App\Services\Engage\HandoverDetector::clear($lead->refresh(), $by);
        }

        return $message;
    }

    /** The lead wrote back (a real webhook from WhatsApp, or the demo's "simulate a reply"). */
    public function recordInbound(Lead $lead, string $body, ?string $externalId = null): Message
    {
        $body = Str::limit(trim($body), 2000, '');
        $message = Message::create([
            'lead_id' => $lead->id, 'direction' => 'in', 'channel' => 'whatsapp', 'kind' => 'inbound', 'body' => $body,
            'status' => 'received', 'sender' => $lead->fullName(), 'external_id' => $externalId,
        ]);
        if (self::isOptOut($body)) {   // a plain STOP is a withdrawal of consent: nothing more is sent, and the planned reminders are cancelled
            $lead->forceFill(['consent' => false])->save();
            $cancelled = \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')->update(['status' => 'cancelled', 'completed_at' => now(), 'outcome' => 'The person asked us to stop.']);
            $lead->record('opted_out', Say::t('The lead replied ":reply" on WhatsApp, which means stop. Consent is withdrawn: no more messages or emails will be sent to them.', ['reply' => Str::limit($body, 40)])
                ->and($cancelled ? ($cancelled === 1 ? Say::t('1 planned follow-up was cancelled.') : Say::t(':count planned follow-ups were cancelled.', ['count' => $cancelled])) : null));
            if ($lead->owner?->email) {
                OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $lead->owner->email, 'subject' => "{$lead->fullName()} asked to stop", 'body' => 'They replied STOP. Do not contact them again.']);
            }

            return $message;
        }
        $lead->record('customer_replied', Say::t('The lead replied on WhatsApp: :text', ['text' => Str::limit($body, 110)]));
        \App\Services\FollowUps\ChaseStopper::onReply($lead, 'WhatsApp');
        app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.replied', $lead->refresh(), "lead:{$lead->id}:replied:{$message->id}");

        $replies = $lead->messages()->where('direction', 'in')->pluck('body')->all();
        $this->qualifier->qualify($lead->refresh(), $replies);

        if (app(\App\Services\Engage\HandoverDetector::class)->check($lead->refresh(), $body)) {
            return $message;   // the owner was alerted with the reason, which replaces the plain "replied" note
        }

        if ($lead->owner) {
            OutboxMessage::create([
                'lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $lead->owner->email,
                'subject' => "{$lead->fullName()} replied on WhatsApp", 'body' => Str::limit($body, 200),
            ]);
        }

        return $message;
    }

    /** The lead replied by email (forwarded to the inbound address, or attached by a person from the review queue). */
    public function recordInboundEmail(Lead $lead, string $from, ?string $subject, string $body, ?string $externalId = null): Message
    {
        $message = Message::create([
            'lead_id' => $lead->id, 'direction' => 'in', 'channel' => 'email', 'kind' => 'inbound', 'subject' => $subject, 'body' => Str::limit(trim($body), 5000, ''),
            'status' => 'received', 'sender' => $lead->fullName(), 'reply_to' => $from, 'external_id' => $externalId,
        ]);
        $lead->record('customer_replied', $subject
            ? Say::t('The lead replied by email: :subject :text', ['subject' => $subject, 'text' => Str::limit(trim($body), 90)])
            : Say::t('The lead replied by email. :text', ['text' => Str::limit(trim($body), 90)]), ['channel' => 'email']);
        \App\Services\FollowUps\ChaseStopper::onReply($lead, 'email');
        app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.replied', $lead->refresh(), "lead:{$lead->id}:replied:{$message->id}");

        if (! app(\App\Services\Engage\HandoverDetector::class)->check($lead->refresh(), $body) && $lead->owner) {
            OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $lead->owner->email, 'subject' => "{$lead->fullName()} replied by email", 'body' => Str::limit(trim($body), 200)]);
        }

        return $message;
    }

    private function deliver(Lead $lead, string $body, string $kind, string $sender): Message
    {
        $result = $this->channel()->send($lead, $body, $kind);

        return Message::create([
            'lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'whatsapp', 'kind' => $kind, 'body' => $body,
            'status' => $result['status'], 'sender' => $sender, 'external_id' => $result['external_id'], 'error' => $result['error'],
        ]);
    }

    private function firstMessage(Lead $lead): string
    {
        $name = $lead->first_name ?: 'there';
        $brand = $this->settings->brand();
        $owner = $lead->owner ? explode(' ', trim($lead->owner->name))[0] : null;
        $intent = $lead->ai['intent'] ?? 'unclear';

        $question = match ($intent) {
            'buying' => 'Roughly how many people would use it, and when would you like to start?',
            'researching' => 'What are you hoping to solve?',
            default => 'Could you tell us a little more about what you need?',
        };

        return "Hi {$name}, thanks for contacting {$brand}! "
            .($owner ? "{$owner} will reach out to you shortly. " : 'Someone will reach out to you shortly. ')
            ."So we can help faster: {$question}";
    }
}
