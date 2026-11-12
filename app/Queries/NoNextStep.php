<?php

namespace App\Queries;

use Illuminate\Database\Eloquent\Builder;

/**
 * "Contacted, then nothing": somebody made first contact, the lead is not closed, and there is no open follow-up, no meeting coming up, nothing
 * recorded for a few days, and the lead's deal (if any) is not already won or lost. One definition, used by the Monday report and by the
 * daily reminder to owners, so the two can never disagree.
 */
class NoNextStep
{
    public const QUIET_DAYS = 3;

    public static function apply(Builder $leads, int $quietDays = self::QUIET_DAYS): Builder
    {
        $cut = now()->subDays($quietDays);

        return $leads->whereNull('closed_at')->whereNotNull('first_response_at')
            ->whereNotExists(fn ($s) => $s->from('follow_ups')->whereColumn('follow_ups.lead_id', 'leads.id')->where('follow_ups.status', 'open'))
            ->whereNotExists(fn ($s) => $s->from('meetings')->whereColumn('meetings.lead_id', 'leads.id')->where('meetings.status', 'scheduled')->where('meetings.starts_at', '>=', now()))
            ->whereNotExists(fn ($s) => $s->from('lead_events')->whereColumn('lead_events.lead_id', 'leads.id')->where('lead_events.created_at', '>=', $cut))
            ->whereNotExists(fn ($s) => $s->from('deals')->whereColumn('deals.uuid', 'leads.crm_deal_id')->whereIn('deals.status', ['won', 'lost']));
    }
}
