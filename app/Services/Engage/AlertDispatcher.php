<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Services\Messaging\WhatsAppConnection;
use App\Support\CurrentWorkspace;
use App\Support\Say;
use Illuminate\Support\Str;

/**
 * Turns one of the three alert moments into outbox messages, following the workspace's AlertPlan. The outbox is what the delivery job
 * turns into real email and Slack posts, so everything here is "queued", never "delivered".
 *
 *  - A person who is on the list twice (for example the manager is also the assigned owner) gets one email per moment, never two.
 *  - The same alert is never queued twice for a lead (an escalation that runs twice cannot double the alerts).
 *  - A missed deadline must never pass in silence: if the chosen recipients leave nobody to tell, the manager address is told.
 *  - An address that is not a valid email is skipped and reported, not queued.
 * Every method answers what was queued and what was skipped, so the lead's history can say so truthfully.
 *
 * @phpstan-type Result array{told:list<string>, skipped:list<string>}
 */
class AlertDispatcher
{
    public function __construct(private readonly AlertPlan $plan, private readonly EngageSettings $settings) {}

    /** A new lead was just assigned (or found no owner). @return Result */
    public function arrived(Lead $lead): array
    {
        $p = $this->plan->get('arrived');
        $lead->loadMissing('owner');
        $owner = $lead->owner;
        $company = $lead->company ? " ({$lead->company})" : '';
        $r = $this->blank();
        $name = fn () => $lead->fullName();

        if ($p['slack'] === 'all' || ($p['slack'] === 'hot' && $lead->tier === 'hot')) {
            $this->slack($lead, $lead->tier === 'hot' ? '#sales-hot-leads' : '#sales-new-leads',
                fn () => $lead->tier === 'hot' ? __('Hot lead: :name', ['name' => $name().$company]) : __('New :tier lead: :name', ['tier' => __((string) $lead->tier), 'name' => $name().$company]),
                fn () => __('Score :score.', ['score' => $lead->score]).' '.($owner ? __('Routed to :name.', ['name' => $owner->name]) : __('Unassigned.')).' '.Str::limit((string) $lead->message, 160), $r);
        }

        $subject = fn () => __('New :tier lead assigned: :name', ['tier' => __((string) $lead->tier), 'name' => $name()]);
        $toYou = fn () => $this->withCompany($lead, ':name from :company was assigned to you (score :score).', ':name was assigned to you (score :score).');
        if ($p['assignee'] && $owner) {
            $this->email($lead, $owner->email, $subject, $toYou, $r, $owner->name, 'arrived');
        }
        $others = fn () => $owner
            ? $this->withCompany($lead, ':name from :company was assigned to :owner (score :score).', ':name was assigned to :owner (score :score).', ['owner' => $owner->name])
            : $this->withCompany($lead, ':name from :company is waiting for an owner (score :score).', ':name is waiting for an owner (score :score).');
        foreach ($this->extra($p) as $label => $to) {
            $this->email($lead, $to, $subject, $others, $r, $label, 'arrived');
        }
        if ($p['whatsapp']) {
            if ($p['assignee'] && $owner) {
                $this->whatsapp($lead, $owner, $toYou, $r);
            }
            $this->whatsappNamed($lead, $p, $others, $r);
        }

        // A lead nobody could take must not wait in silence, whatever was ticked: the manager address is always told.
        if (! $owner) {
            $this->email($lead, $this->settings->managerEmail(), fn () => __('New lead waiting for an owner: :name', ['name' => $name()]),
                fn () => $this->withCompany($lead, ':name from :company arrived and nobody was available to take it (score :score). Open HizFlow and give it to someone.', ':name arrived and nobody was available to take it (score :score). Open HizFlow and give it to someone.'), $r, 'the manager address (nobody was available)');
        }

        return $r;
    }

    /**
     * The first deadline passed. $newOwner is the owner the lead moved to, or null when nobody else was free or reassigning is switched off.
     *
     * @return Result
     */
    public function missedFirst(Lead $lead, ?Owner $previous, ?Owner $newOwner, int $minutes, int $window, bool $reassignOn): array
    {
        $p = $this->plan->get('missed_first');
        $prev = fn () => $previous?->name ?? __('The owner');
        $didNot = fn () => $previous ? __(':name did not respond in time.', ['name' => $prev()]) : __('Nobody had this lead, so nobody could respond.');   // a lead nobody could take has no one to blame
        $name = fn () => $lead->fullName();
        $r = $this->blank();

        if ($p['slack'] === 'all') {
            if ($newOwner) {
                $this->slack($lead, '#sales-escalations', fn () => $previous ? __('Deadline missed: :name reassigned to :owner', ['name' => $name(), 'owner' => $newOwner->name]) : __('Deadline missed: :name given to :owner', ['name' => $name(), 'owner' => $newOwner->name]),
                    fn () => $didNot().' '.__(':owner now owns the lead and has :window minutes.', ['owner' => $newOwner->name, 'window' => $window]), $r);
            } elseif (! $previous) {
                $this->slack($lead, '#sales-escalations', fn () => __('Deadline missed, still nobody to take it: :name', ['name' => $name()]), fn () => $didNot().' '.__('Nobody is available yet.'), $r);
            } elseif (! $reassignOn) {
                $this->slack($lead, '#sales-escalations', fn () => __('Deadline missed: :name (not reassigned)', ['name' => $name()]),
                    fn () => $didNot().' '.__('Reassigning is switched off, so the lead stays with :name, who has :window more minutes.', ['name' => $prev(), 'window' => $window]), $r);
            } else {
                $this->slack($lead, '#sales-escalations', fn () => __('Deadline missed, nobody to reassign to: :name', ['name' => $name()]), fn () => $didNot().' '.__('No other owner is available.'), $r);
            }
        }

        $reassignedToYou = fn () => __(':name was waiting for first contact and has been reassigned to you. Please respond within :window minutes.', ['name' => $name(), 'window' => $window]);
        $noContactYet = fn () => __(':name has had no first contact within :minutes minutes. Please respond within :window minutes.', ['name' => $name(), 'minutes' => $minutes, 'window' => $window]);
        if ($p['assignee']) {
            if ($newOwner) {
                $this->email($lead, $newOwner->email, fn () => __('Escalated lead for you: :name', ['name' => $name()]), $reassignedToYou, $r, $newOwner->name);
            } elseif ($previous) {
                // Nobody else took the lead (switched off, or nobody was free): the person who still has it is told, because their next deadline just started.
                $this->email($lead, $previous->email, fn () => __('No first contact yet: :name', ['name' => $name()]), $noContactYet, $r, $previous->name);
            }
        }
        $movedAway = fn () => __(':name had no first contact within :minutes minutes and was moved to :owner.', ['name' => $name(), 'minutes' => $minutes, 'owner' => $newOwner?->name ?? '']);
        if ($p['previous'] && $newOwner && $previous) {
            $this->email($lead, $previous->email, fn () => __('Lead moved away from you: :name', ['name' => $name()]), $movedAway, $r, $previous->name);
        }

        $outcome = fn () => $newOwner
            ? ($previous ? __('Reassigned to :name.', ['name' => $newOwner->name]) : __('Given to :name.', ['name' => $newOwner->name]))
            : (! $previous ? __('Nobody is available yet, so it is still unassigned.') : ($reassignOn ? __('Nobody else was available.') : __('Reassigning is switched off, so it stays with :name.', ['name' => $prev()])));
        $subject = fn () => __('Deadline missed: :name', ['name' => $name()]);
        $body = fn () => __(':name (:tier) had no first contact within :minutes minutes.', ['name' => $name(), 'tier' => __((string) $lead->tier), 'minutes' => $minutes]).' '.$outcome();
        foreach ($this->extra($p) as $label => $to) {
            $this->email($lead, $to, $subject, $body, $r, $label);
        }
        if ($p['whatsapp']) {
            $holder = $newOwner ?? $previous;
            if ($p['assignee'] && $holder) {
                $this->whatsapp($lead, $holder, $newOwner ? $reassignedToYou : $noContactYet, $r);
            }
            if ($p['previous'] && $newOwner && $previous) {
                $this->whatsapp($lead, $previous, $movedAway, $r);
            }
            $this->whatsappNamed($lead, $p, $body, $r);
        }

        return $this->safetyNet($lead, $r, $subject, $body);
    }

    /** The second deadline passed too. The lead stays where it is. @return Result */
    public function missedSecond(Lead $lead): array
    {
        $p = $this->plan->get('missed_second');
        $lead->loadMissing('owner');
        $r = $this->blank();
        $name = fn () => $lead->fullName();

        $subject = fn () => __('Still unanswered: :name', ['name' => $name()]);
        if ($p['slack'] === 'all') {
            $this->slack($lead, '#sales-escalations', $subject, fn () => __('No first contact after two deadlines. Owner: :owner.', ['owner' => $lead->owner?->name ?? __('nobody, the lead is unassigned')]), $r);
        }

        $respondNow = fn () => __(':name has had no first contact after two deadlines. Please respond now.', ['name' => $name()]);
        if ($p['assignee'] && $lead->owner) {
            $this->email($lead, $lead->owner->email, $subject, $respondNow, $r, $lead->owner->name);
        }
        $body = fn () => __(':name has had no first contact after two deadlines. Please step in.', ['name' => $name()]);
        foreach ($this->extra($p) as $label => $to) {
            $this->email($lead, $to, $subject, $body, $r, $label);
        }
        if ($p['whatsapp']) {
            if ($p['assignee'] && $lead->owner) {
                $this->whatsapp($lead, $lead->owner, $respondNow, $r);
            }
            $this->whatsappNamed($lead, $p, $body, $r);
        }

        return $this->safetyNet($lead, $r, $subject, $body);
    }

    /** One sentence for the lead's history. Says "queued": delivery is a separate job and its outcome is on the Outbox page. */
    public static function describe(array $result): string
    {
        $text = $result['told'] === [] ? 'No alert was queued.' : 'Alerts queued (delivery is shown on the Outbox page): '.implode(', ', $result['told']).'.';
        if ($result['skipped'] !== []) {
            $text .= ' Skipped: '.implode('; ', $result['skipped']).'.';
        }

        return $text;
    }

    /** @return array{told:list<string>, skipped:list<string>} */
    private function blank(): array
    {
        return ['told' => [], 'skipped' => []];
    }

    /** A missed deadline with nobody left to tell would pass in silence, so the manager address is told. */
    private function safetyNet(Lead $lead, array $r, \Closure $subject, \Closure $body): array
    {
        if ($r['told'] !== []) {
            return $r;
        }
        $r['skipped'][] = 'nobody was left to tell at this step';
        $this->email($lead, $this->settings->managerEmail(), $subject, fn () => $body().' '.__('Nobody else was set to be told, so the manager address was told.'), $r, 'the manager address (safety net)');

        return $r;
    }

    /** @return array<string,string> label => email: the manager address (when ticked) followed by the named people */
    private function extra(array $plan): array
    {
        $out = [];
        if ($plan['manager']) {
            $out['the manager address'] = $this->settings->managerEmail();
        }

        return $out + $this->people($plan);
    }

    /** @return array<string,string> name => email of the named people: logins that are still active members of this workspace, and active owners (who may have no login) */
    private function people(array $plan): array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $out = [];
        if ($plan['users'] !== [] && $workspace) {
            foreach ($workspace->users()->whereIn('users.id', $plan['users'])->orderBy('users.id')->get(['users.name', 'users.email']) as $u) {
                $out[$u->name] = $u->email;
            }
        }
        if (($plan['owners'] ?? []) !== []) {
            foreach (Owner::where('active', true)->whereIn('id', $plan['owners'])->orderBy('id')->get(['name', 'email']) as $o) {
                $out[$o->name] = $o->email;
            }
        }

        return $out;
    }

    /**
     * Queues a WhatsApp alert for one person, only if WhatsApp alerts are really set up and this person allowed them. The sending job
     * checks all of it again, so a person who wrote STOP in between still gets nothing. Once per person per moment.
     */
    private function whatsapp(Lead $lead, Owner $owner, \Closure $compose, array &$r): void
    {
        if (isset($r['waSeen'][$owner->id])) {
            return;
        }
        $r['waSeen'][$owner->id] = true;
        if (! WhatsAppConnection::alertsReady()) {
            $this->skip($r, 'WhatsApp alerts are not set up (connect WhatsApp and name the alert template)');

            return;
        }
        if (! $owner->canGetWhatsAppAlerts()) {
            $this->skip($r, "{$owner->name} has not allowed WhatsApp alerts");

            return;
        }
        $locale = Say::localeForEmail((string) $owner->email);   // written in the language of the person addressed
        $text = Say::inLocale($locale, $compose);
        $subject = Say::inLocale($locale, fn () => __('WhatsApp alert for :name: :text', ['name' => $owner->name, 'text' => Str::limit($text, 80)]));
        if ($this->already($lead, 'whatsapp', (string) $owner->whatsapp_e164, $subject)) {
            return;
        }
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'whatsapp', 'recipient' => $owner->whatsapp_e164, 'subject' => $subject, 'body' => $text]);
        $r['told'][] = "{$owner->name} (WhatsApp)";
    }

    /** The named owners, and the owners behind the named logins, each once. */
    private function whatsappNamed(Lead $lead, array $plan, \Closure $text, array &$r): void
    {
        $owners = collect();
        if ($plan['owners'] !== []) {
            $owners = $owners->merge(Owner::where('active', true)->whereIn('id', $plan['owners'])->get());
        }
        if ($plan['users'] !== []) {
            $owners = $owners->merge(Owner::where('active', true)->whereIn('user_id', $plan['users'])->get());
        }
        foreach ($owners->unique('id') as $o) {
            $this->whatsapp($lead, $o, $text, $r);
        }
    }

    private function skip(array &$r, string $why): void
    {
        if (! in_array($why, $r['skipped'], true)) {
            $r['skipped'][] = $why;
        }
    }

    private function slack(Lead $lead, string $channel, \Closure $composeSubject, \Closure $composeBody, array &$r): void
    {
        // A channel has no language of its own: it reads in the language of the workspace's first account owner.
        $locale = $this->channelLocale();
        $subject = Say::inLocale($locale, $composeSubject);
        $body = Say::inLocale($locale, $composeBody);
        if ($this->already($lead, 'slack', $channel, $subject)) {
            return;
        }
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'slack', 'recipient' => $channel, 'subject' => $subject, 'body' => $body]);
        $r['told'][] = 'Slack';
    }

    /** @param array{told:list<string>, skipped:list<string>} $r */
    private function email(Lead $lead, ?string $to, \Closure $composeSubject, \Closure $composeBody, array &$r, string $label, ?string $kind = null): void
    {
        $to = trim((string) $to);
        $key = strtolower($to);
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $r['skipped'][] = "{$label} has no valid email address";

            return;
        }
        // Written once, in the language of the person it goes to.
        $locale = Say::localeForEmail($to);
        $subject = Say::inLocale($locale, $composeSubject);
        $body = Say::inLocale($locale, $composeBody);
        if (isset($r['seen'][$key]) || $this->already($lead, 'email', $to, $subject)) {
            return;
        }
        $r['seen'][$key] = true;
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'kind' => $kind, 'recipient' => $to, 'subject' => $subject, 'body' => $body]);
        $r['told'][] = $label;
    }

    /** One of two sentences, depending on whether the lead has a company: ":name from :company ..." or ":name ...". */
    private function withCompany(Lead $lead, string $with, string $without, array $extra = []): string
    {
        return __($lead->company ? $with : $without, $extra + ['name' => $lead->fullName(), 'company' => (string) $lead->company, 'score' => $lead->score]);
    }

    /** The language a shared channel (Slack) is written in: the first account owner of this workspace. */
    private function channelLocale(): string
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $owner = $workspace?->users()->wherePivot('role', 'owner')->orderBy('users.id')->first(['users.locale']);

        return \App\Support\Locales::isSupported($owner?->locale) ? $owner->locale : (string) config('app.locale');
    }

    /** The same alert for the same lead is queued once, even if the step that creates it runs twice. */
    private function already(Lead $lead, string $channel, string $recipient, string $subject): bool
    {
        return OutboxMessage::where('lead_id', $lead->id)->where('channel', $channel)->where('recipient', $recipient)->where('subject', $subject)->exists();
    }
}
