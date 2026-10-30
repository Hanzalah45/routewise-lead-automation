<?php

namespace App\Services\Messaging;

use App\Models\Lead;
use App\Models\Message;
use App\Models\UnmatchedMessage;
use App\Models\User;
use App\Services\Email\InboundEmailConnection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Files a message a customer sent: onto the lead when exactly one open lead has the sender's address, otherwise into a review queue where a
 * person attaches it or dismisses it. Nothing is attached by guessing. The same message id twice is stored once.
 */
class InboundMessages
{
    public function __construct(private readonly ConversationService $conversations) {}

    /**
     * @param  array<string,mixed>  $payload  from, subject, text (or html), message_id
     * @return string stored|unmatched|duplicate|ignored
     */
    public function email(array $payload): string
    {
        $from = InboundEmailConnection::address($payload['from'] ?? null);
        $body = $this->bodyOf($payload);
        $id = filled($payload['message_id'] ?? null) ? mb_substr((string) $payload['message_id'], 0, 190) : null;
        if ($from === null || $body === '') {
            return 'ignored';
        }
        if ($id && (Message::where('channel', 'email')->where('external_id', $id)->exists() || UnmatchedMessage::where('channel', 'email')->where('external_id', $id)->exists())) {
            return 'duplicate';
        }

        $subject = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($payload['subject'] ?? '')))), 0, 190) ?: null;
        $leads = Lead::where('email_normalized', $from)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->limit(2)->get();
        if ($leads->count() === 1) {
            $this->conversations->recordInboundEmail($leads->first(), $from, $subject, $body, $id);

            return 'stored';
        }

        return $this->park('email', $from, $subject, $body, $id, $leads->isEmpty() ? 'none' : 'ambiguous');
    }

    public function park(string $channel, string $from, ?string $subject, string $body, ?string $externalId, string $matchState): string
    {
        try {
            UnmatchedMessage::create(['channel' => $channel, 'from_address' => mb_substr($from, 0, 190), 'subject' => $subject, 'body' => Str::limit($body, 5000, ''), 'external_id' => $externalId, 'match_state' => $matchState, 'received_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        return 'unmatched';
    }

    /** A person decides which lead an unmatched message belongs to. It then reads exactly as if it had matched. */
    public function attach(UnmatchedMessage $message, Lead $lead, User $by): void
    {
        $message->channel === 'email'
            ? $this->conversations->recordInboundEmail($lead, $message->from_address, $message->subject, $message->body, $message->external_id)
            : $this->conversations->recordInbound($lead, $message->body, $message->external_id);

        $message->forceFill(['state' => 'attached', 'lead_id' => $lead->id, 'resolved_by' => $by->id, 'resolved_at' => now()])->save();
        $lead->record('message_attached', "{$by->name} attached a {$message->channel} message from {$message->from_address} to this lead.", ['unmatched' => $message->uuid]);
    }

    /** Text only. HTML is stripped; quoted earlier mail (lines starting with ">" and everything after "On ... wrote:") is cut. */
    private function bodyOf(array $p): string
    {
        $text = (string) ($p['text'] ?? '');
        if ($text === '' && filled($p['html'] ?? null)) {
            $text = html_entity_decode(strip_tags(preg_replace('~<(br|/p|/div)\s*/?>~i', "\n", (string) $p['html'])));
        }
        $text = preg_split('/^\s*On .{5,200} wrote:\s*$/mi', str_replace("\r", '', $text))[0];
        $lines = array_filter(explode("\n", $text), fn ($l) => ! str_starts_with(ltrim($l), '>'));

        return Str::limit(trim(implode("\n", $lines)), 5000, '');
    }
}
