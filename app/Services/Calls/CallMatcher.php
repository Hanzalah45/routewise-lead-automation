<?php

namespace App\Services\Calls;

use App\Models\CallRecord;
use App\Models\Lead;

/**
 * Finds the lead a call belongs to by the other party's phone number. It attaches a call only when exactly one lead has that number.
 * Two or more leads with the same number (a family, a switchboard) is "ambiguous" and no number is "none"; both go to the review queue,
 * where a manager attaches the call by hand. A wrong attachment would put someone else's conversation on a lead, so doubt means no match.
 */
class CallMatcher
{
    /** @return array{0:string,1:?Lead} match state and the lead when matched */
    public function find(CallRecord $call): array
    {
        $numbers = collect($call->counterpartNumbers())->map(fn ($n) => $this->e164($n))->filter()->unique()->values();
        if ($numbers->isEmpty()) {
            return ['none', null];
        }

        $leads = Lead::whereIn('phone_e164', $numbers->all())->where('status', '!=', Lead::STATUS_DUPLICATE)->get();
        if ($leads->count() === 1) {
            return ['matched', $leads->first()];
        }

        return [$leads->isEmpty() ? 'none' : 'ambiguous', null];
    }

    /** Only a full international number can be compared: an extension such as "1001" must never match a lead. */
    public function e164(?string $number): ?string
    {
        $clean = preg_replace('/[^\d+]/', '', (string) $number);

        return preg_match('/^\+\d{7,15}$/', (string) $clean) ? $clean : null;
    }
}
