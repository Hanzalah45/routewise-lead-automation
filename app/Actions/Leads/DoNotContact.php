<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;
use Illuminate\Support\Facades\DB;

/**
 * "Do not contact": a person asked to be left alone. Their email and phone go on the workspace's do-not-contact list, every lead of theirs is marked as
 * not consenting (so nothing can be sent to them from the product), their planned follow-ups are cancelled, and a later enquiry from the same address or
 * number is kept but held. The lead and its history stay. "Allow contact again" takes them off the list.
 */
class DoNotContact
{
    /** @return int how many leads were marked */
    public function block(Lead $lead, User $actor, ?string $reason = null): int
    {
        if ($lead->erased_at !== null) {
            throw RuleViolation::because(__('Personal data was erased for this person, so there is nothing to block.'));
        }
        if (blank($lead->email_normalized) && blank($lead->phone_e164)) {
            throw RuleViolation::because(__('This lead has no email address or phone number to put on the do-not-contact list.'));
        }
        $reason = $reason !== null ? mb_substr(trim($reason), 0, 200) : null;

        return DB::transaction(function () use ($lead, $actor, $reason) {
            $this->add('email', $lead->email_normalized, $reason, $actor);
            $this->add('phone', $lead->phone_e164, $reason, $actor);

            $marked = 0;
            foreach ($this->leadsOf($lead) as $l) {
                $cancelled = FollowUp::where('lead_id', $l->id)->where('status', 'open')
                    ->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => 'The person asked not to be contacted']);
                $l->forceFill(['consent' => false])->save();
                $l->record('do_not_contact', ($reason
                    ? Say::t(':name put this person on the do-not-contact list: :reason', ['name' => $actor->name, 'reason' => $reason])
                    : Say::t(':name put this person on the do-not-contact list.', ['name' => $actor->name])
                )->and($cancelled ? ($cancelled === 1 ? Say::t('1 planned follow-up was cancelled.') : Say::t(':count planned follow-ups were cancelled.', ['count' => $cancelled])) : null), ['by' => $actor->name]);
                $marked++;
            }
            AuditLog::record('lead.do_not_contact', $actor, $lead, ['leads' => $marked]);

            return $marked;
        });
    }

    /** Adds an address or number typed by a person (no lead needed) and marks any leads that already carry it. @return int leads marked */
    public function blockValue(string $kind, string $value, ?string $reason, User $actor): int
    {
        $reason = $reason !== null ? mb_substr(trim($reason), 0, 200) : null;

        return DB::transaction(function () use ($kind, $value, $reason, $actor) {
            $this->add($kind, $value, $reason, $actor);
            $column = $kind === 'email' ? 'email_normalized' : 'phone_e164';
            $marked = 0;
            foreach (Lead::query()->whereNull('erased_at')->where($column, $value)->get() as $l) {
                FollowUp::where('lead_id', $l->id)->where('status', 'open')->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => 'The person asked not to be contacted']);
                $l->forceFill(['consent' => false])->save();
                $l->record('do_not_contact', ($reason
                    ? Say::t(":name added this person's :kind to the do-not-contact list: :reason", ['name' => $actor->name, 'kind' => $kind, 'reason' => $reason], words: ['kind'])
                    : Say::t(":name added this person's :kind to the do-not-contact list.", ['name' => $actor->name, 'kind' => $kind], words: ['kind'])
                ), ['by' => $actor->name]);
                $marked++;
            }
            AuditLog::record('contact_block.added', $actor, null, ['kind' => $kind, 'leads' => $marked]);

            return $marked;
        });
    }

    /** Takes the person off the list. Their leads go back to "consent not known" (never to "agreed"): a person has to ask or agree again. */
    public function allow(Lead $lead, User $actor): int
    {
        return DB::transaction(function () use ($lead, $actor) {
            ContactBlock::where(function ($q) use ($lead) {
                $q->orWhere(fn ($w) => $w->where('kind', 'email')->where('value', (string) $lead->email_normalized));
                $q->orWhere(fn ($w) => $w->where('kind', 'phone')->where('value', (string) $lead->phone_e164));
            })->delete();

            $changed = 0;
            foreach ($this->leadsOf($lead) as $l) {
                if ($l->consent === false) {
                    $l->forceFill(['consent' => null])->save();
                    $l->record('contact_allowed', Say::t(':name took this person off the do-not-contact list. Messages by email can be sent again; WhatsApp needs their agreement first.', ['name' => $actor->name]), ['by' => $actor->name]);
                    $changed++;
                }
            }
            AuditLog::record('lead.contact_allowed', $actor, $lead, ['leads' => $changed]);

            return $changed;
        });
    }

    /** Every lead of the same person (same email or phone). @return \Illuminate\Support\Collection<int,Lead> */
    private function leadsOf(Lead $lead): \Illuminate\Support\Collection
    {
        return Lead::query()->whereNull('erased_at')->where(function ($q) use ($lead) {
            $q->orWhere('id', $lead->id);
            if (filled($lead->email_normalized)) {
                $q->orWhere('email_normalized', $lead->email_normalized);
            }
            if (filled($lead->phone_e164)) {
                $q->orWhere('phone_e164', $lead->phone_e164);
            }
        })->get();
    }

    private function add(string $kind, ?string $value, ?string $reason, User $actor): void
    {
        if (blank($value)) {
            return;
        }
        ContactBlock::firstOrCreate(['kind' => $kind, 'value' => $value], ['reason' => $reason, 'created_by' => mb_substr($actor->name, 0, 100)]);
    }
}
