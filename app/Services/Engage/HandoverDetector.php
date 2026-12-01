<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Models\OutboxMessage;
use Illuminate\Support\Str;
use App\Support\Say;

/**
 * Decides when a customer's reply needs a person. Wording rules only (no model decides this), so the outcome is predictable and testable.
 * A reply about price, a request for a human, a complaint or legal wording flags the lead and alerts its owner. A clear request to stop
 * contact withdraws consent, so nothing is sent to that lead again. A person sending a message, or pressing "Handled", clears the flag.
 */
class HandoverDetector
{
    public const STOP = 'Asked to stop contact. Consent was withdrawn.';

    /** @return array{reason:string, stop:bool}|null */
    public static function reasonFor(string $text): ?array
    {
        return match (true) {
            (bool) preg_match('/\b(unsubscribe|do not contact|don\'?t contact|stop (messaging|texting|emailing|contacting|calling) me|remove me from)\b/i', $text) => ['reason' => self::STOP, 'stop' => true],
            (bool) preg_match('/\b(complain|complaint|unacceptable|terrible|worst|scam|fraud|lawyer|lawsuit|sue you|refund|cancel my)\b/i', $text) => ['reason' => 'Complaint or legal wording in the reply', 'stop' => false],
            (bool) preg_match('/\b(call me|phone me|speak (to|with)|talk (to|with)|real person|human|representative|manager)\b/i', $text) => ['reason' => 'Asked to speak to a person', 'stop' => false],
            (bool) preg_match('/\b(price|pricing|quote|quotation|cost|how much|discount|invoice)\b/i', $text) => ['reason' => 'Asked about price', 'stop' => false],
            default => null,
        };
    }

    /** Applies the rule to a reply the lead sent. Returns the reason when the lead now needs a person. */
    public function check(Lead $lead, string $reply): ?string
    {
        $hit = self::reasonFor($reply);
        if (! $hit) {
            return null;
        }

        $lead->forceFill(['handover_reason' => $hit['reason'], 'handover_at' => now()] + ($hit['stop'] ? ['consent' => false] : []))->save();
        $lead->record('handover_needed', $hit['stop']
            ? Say::t('This lead needs a person: :reason', ['reason' => $hit['reason']], ['reason'])->and(Say::t('No more automatic or manual messages will be allowed.'))
            : Say::t('This lead needs a person: :reason.', ['reason' => $hit['reason']], ['reason']), ['reason' => $hit['reason'], 'stop' => $hit['stop']]);
        if ($lead->owner) {
            OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $lead->owner->email, 'subject' => "{$lead->fullName()} needs a person: {$hit['reason']}", 'body' => Str::limit($reply, 200)]);
        }

        return $hit['reason'];
    }

    public static function clear(Lead $lead, string $by): void
    {
        if ($lead->handover_at === null) {
            return;
        }
        $lead->forceFill(['handover_reason' => null, 'handover_at' => null])->save();
        $lead->record('handover_cleared', Say::t(':name took over: the lead no longer needs a person.', ['name' => $by]));
    }
}
