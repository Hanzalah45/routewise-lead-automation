<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use Illuminate\Support\Collection;

/**
 * "Connection watch": is each place leads come from still working? A broken form or a Facebook token that expired is silent, and the Monday
 * report would then say "no missed leads" while customers wait. So every source gets one of five states, in words an owner understands:
 *   ok       a lead arrived recently, or nothing is wrong
 *   waiting  set up but no lead yet (information, not a problem)
 *   quiet    it normally brings leads and none came for a few days
 *   broken   its latest attempts were refused (wrong secret, expired token, plan limit...)
 *   paused   the owner paused it on purpose
 */
class SourceHealth
{
    public const QUIET_HOURS = 72;

    /** A source must have brought at least this many leads in the 4 weeks before the quiet spell to count as "normally busy". */
    public const BUSY_LEADS = 6;

    /** @return Collection<int,array{source:LeadSource,state:string,text:string,problem:bool}> */
    public function all(): Collection
    {
        return LeadSource::where('kind', 'webhook')->orderBy('name')->get()->map(fn (LeadSource $s) => ['source' => $s] + $this->status($s));
    }

    /** @return Collection<int,array{source:LeadSource,state:string,text:string,problem:bool}> */
    public function problems(): Collection
    {
        return $this->all()->where('problem', true)->values();
    }

    /** @return array{state:string,text:string,problem:bool} */
    public function status(LeadSource $s): array
    {
        if (! $s->active) {
            return ['state' => 'paused', 'text' => 'Paused. New leads are refused.', 'problem' => false];
        }

        $lastLead = Lead::where('lead_source_id', $s->id)->max('received_at');
        $lastLead = $lastLead ? \Illuminate\Support\Carbon::parse($lastLead) : null;

        if ($s->last_failed_at && $s->last_failed_at->gt(now()->subDays(7)) && (! $s->last_used_at || $s->last_failed_at->gt($s->last_used_at))) {
            return ['state' => 'broken', 'text' => $this->failureText($s), 'problem' => true];
        }

        // Refused by the sender's own mistake or by a stranger (wrong key, wrong website): shown as a notice, never as an alarm, because anyone can cause it.
        $refused = WebhookDelivery::where('lead_source_id', $s->id)->where('created_at', '>=', now()->subDay())->where(fn ($q) => $q->where('outcome', 'like', '%wrong_key')->orWhere('outcome', 'like', '%wrong_site'))->count();
        if ($refused > 0) {
            return ['state' => 'notice', 'text' => $refused.' '.($refused === 1 ? 'request was' : 'requests were').' refused in the last day because of a wrong key or a website that is not on the list.'.($lastLead ? ' Last lead '.$lastLead->diffForHumans().'.' : '').' If a real sender should be getting through, copy the key or the website again.', 'problem' => false];
        }

        if (! $lastLead) {
            return $s->created_at && $s->created_at->lt(now()->subDay())
                ? ['state' => 'waiting', 'text' => 'No lead has arrived yet.', 'problem' => false]
                : ['state' => 'waiting', 'text' => 'Ready. Waiting for the first lead.', 'problem' => false];
        }

        $quietFrom = now()->subHours(self::QUIET_HOURS);
        if ($lastLead->lt($quietFrom)) {
            $before = Lead::where('lead_source_id', $s->id)->where('received_at', '>=', $quietFrom->copy()->subDays(28))->where('received_at', '<', $quietFrom)->count();
            if ($before >= self::BUSY_LEADS) {
                $perWeek = max(1, (int) round($before / 4));

                return ['state' => 'quiet', 'text' => 'No lead for '.$this->days($lastLead).'. It usually brings about '.$perWeek.' a week.', 'problem' => true];
            }
        }

        return ['state' => 'ok', 'text' => 'Last lead '.$lastLead->diffForHumans().'.', 'problem' => false];
    }

    private function days($since): string
    {
        $d = (int) floor($since->diffInHours(now()) / 24);

        return $d >= 2 ? $d.' days' : $since->diffInHours(now()).' hours';
    }

    /** What went wrong, from the latest refused attempt, in plain words. */
    private function failureText(LeadSource $s): string
    {
        $d = WebhookDelivery::where('lead_source_id', $s->id)->where('outcome', 'not like', '%accepted')->where('outcome', 'not like', '%duplicate%')->latest('id')->first();
        $why = match (true) {
            ! $d => 'Its latest attempts were refused.',
            str_contains($d->outcome, 'wrong_key') => 'Google Ads is sending the wrong key. Copy the key from this source into Google Ads again.',
            str_contains($d->outcome, 'invalid_signature') || str_contains($d->outcome, 'expired') => 'The sender is signing its requests wrongly. Check the secret it uses.',
            str_contains($d->outcome, 'wrong_site') => 'A website that is not on the allowed list tried to use the form.',
            str_contains($d->outcome, 'needs_connection'), str_contains($d->outcome, 'fetch_failed') => $d->error ?: 'The Facebook connection needs attention. Paste a new access token.',
            str_contains($d->outcome, 'plan_limit') => 'The monthly lead limit of your plan is reached, so new leads are refused.',
            str_contains($d->outcome, 'read_only') || str_contains($d->outcome, 'trial_ended') => 'Your trial or plan has ended, so new leads are refused.',
            str_contains($d->outcome, 'invalid') || str_contains($d->outcome, 'validation') => 'Leads are arriving without an email address or phone number.',
            default => 'Its latest attempts were refused.',
        };

        return 'Not working: '.$why.' '.$s->last_failed_at->diffForHumans().'.';
    }
}
