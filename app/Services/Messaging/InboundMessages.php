<?php

namespace App\Services\Messaging;

use App\Models\Lead;
use App\Models\Message;
use App\Models\UnmatchedMessage;
use App\Models\User;
use App\Services\Email\InboundEmailConnection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use App\Support\Say;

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
        // No message id (some forwarding setups strip it): the same words from the same sender on the same day are the same delivery sent twice.
        // The id is made from the content plus the date, so a person who sends the same words again on another day is still heard.
        if (! $id) {
            $id = 'h-'.sha1($from."\n".trim((string) ($payload['subject'] ?? ''))."\n".$body).'-'.now()->format('Ymd');
        }
        if (Message::where('channel', 'email')->where('external_id', $id)->exists() || UnmatchedMessage::where('channel', 'email')->where('external_id', $id)->exists()) {
            return 'duplicate';
        }
        $subject = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($payload['subject'] ?? '')))), 0, 190) ?: null;

        // Written BY one of the team (copied to the HizFlow address from their own mailbox): it is a message TO a customer, not from one.
        if ($staff = $this->staffNamed($from)) {
            return $this->staffEmail($staff, $from, $payload, $subject, $body, $id);
        }

        $leads = Lead::where('email_normalized', $from)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->limit(2)->get();
        if ($leads->count() === 1) {
            $this->conversations->recordInboundEmail($leads->first(), $from, $subject, $body, $id);

            return 'stored';
        }

        return $this->park('email', $from, $subject, $body, $id, $leads->isEmpty() ? 'none' : 'ambiguous');
    }

    /** The name of the team member (or lead owner) whose email address this is in the current workspace, or null for anyone else. */
    private function staffNamed(string $address): ?string
    {
        $user = app(\App\Support\CurrentWorkspace::class)->get()?->users()->whereRaw('lower(users.email) = ?', [$address])->first();
        if ($user) {
            return $user->name;
        }

        return \App\Models\Owner::whereRaw('lower(email) = ?', [$address])->value('name');
    }

    /**
     * A team member's own email to a customer, copied to the HizFlow address (BCC). Each recipient who is exactly one open lead gets it on their
     * timeline as an email from that person, and the first one counts as first contact. Recipients who are not leads are ignored. Nothing is guessed:
     * a recipient that matches two leads is left alone.
     */
    private function staffEmail(string $staff, string $from, array $payload, ?string $subject, string $body, ?string $id): string
    {
        $recipients = collect([...$this->addresses($payload['to'] ?? null), ...$this->addresses($payload['cc'] ?? null)])->unique()->reject(fn ($a) => $a === $from || $this->staffNamed($a))->take(20);
        $normalizer = app(\App\Services\Leads\LeadNormalizer::class);
        $stored = 0;

        foreach ($recipients as $address) {
            $leads = Lead::where('email_normalized', $normalizer->canonicalEmail($address))->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->limit(2)->get();
            if ($leads->count() !== 1) {
                continue;
            }
            $lead = $leads->first();
            $messageId = $id ? mb_substr($id, 0, 170).'#'.$lead->id : null;
            if ($messageId && Message::where('channel', 'email')->where('external_id', $messageId)->exists()) {
                continue;
            }

            try {
                \Illuminate\Support\Facades\DB::transaction(fn () => Message::create([
                    'lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'email', 'kind' => 'manual', 'subject' => $subject, 'reply_to' => $from,
                    'body' => Str::limit(trim($body), 5000, ''), 'status' => 'sent', 'sender' => $staff, 'external_id' => $messageId,
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            $lead->record('email_sent', $subject
                ? Say::t(':name emailed :address: :subject (copied from their own mailbox)', ['name' => $staff, 'address' => $address, 'subject' => $subject])
                : Say::t(':name emailed :address. (copied from their own mailbox)', ['name' => $staff, 'address' => $address]), ['channel' => 'email', 'copied' => true]);
            app(\App\Services\Engage\SlaService::class)->markContacted($lead->refresh(), $staff, 'email', 'sent an email from their own mailbox');
            \App\Services\Engage\HandoverDetector::clear($lead->refresh(), $staff);
            $stored++;
        }

        return $stored > 0 ? 'logged' : 'ignored';
    }

    /** @return list<string> every valid address in a "to" or "cc" value: a string, or a list of strings */
    private function addresses(mixed $value): array
    {
        $parts = is_array($value) ? $value : preg_split('/[;,]\s*(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $value);
        $found = [];
        foreach ($parts as $part) {
            if (is_string($part) && ($a = InboundEmailConnection::address($part)) !== null) {
                $found[] = $a;
            }
        }

        return $found;
    }

    public function park(string $channel, string $from, ?string $subject, string $body, ?string $externalId, string $matchState): string
    {
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => UnmatchedMessage::create(['channel' => $channel, 'from_address' => mb_substr($from, 0, 190), 'subject' => $subject, 'body' => Str::limit($body, 5000, ''), 'external_id' => $externalId, 'match_state' => $matchState, 'received_at' => now()]));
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
        $lead->record('message_attached', Say::t(':name attached a :channel message from :from to this lead.', ['name' => $by->name, 'channel' => $message->channel, 'from' => $message->from_address], ['channel']), ['unmatched' => $message->uuid]);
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
