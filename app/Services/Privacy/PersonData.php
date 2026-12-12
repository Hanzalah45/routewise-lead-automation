<?php

namespace App\Services\Privacy;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\MockCrmContact;
use App\Models\Owner;
use App\Models\TrashItem;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything the workspace holds about one person, found by their email address or phone number: to show it, hand it over, or erase it
 * (a privacy request under GDPR, UK GDPR or CCPA).
 *
 * Erasing never deletes a lead row, because that would quietly change the counts and reply times in the owner's reports. It removes everything that
 * identifies the person (name, contact details, what they wrote, the text of messages and calls, their click ids) and marks the lead "erased".
 * Contacts, their notes and the matching trash copies are deleted outright. The audit log keeps only a fingerprint of the identifier, never the identifier.
 * Copies in encrypted backups and in systems outside this app (a connected CRM, a phone provider, a WhatsApp or email provider) are not touched.
 */
class PersonData
{
    /** What is kept from a lead's ad data: campaign level only. Click ids and page addresses can identify a device or a person. */
    private const KEEP_ATTRIBUTION = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'campaign_id', 'ad_id', 'form_id'];

    /**
     * @return array{email:?string, phones:list<string>, key:string, shown:string}
     *
     * @throws RuleViolation when it is neither a usable email address nor a phone number
     */
    public function parse(string $input): array
    {
        $input = trim($input);
        if (str_contains($input, '@')) {
            $email = mb_strtolower($input);
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
                throw RuleViolation::because(__('That does not look like an email address.'));
            }

            return ['email' => $email, 'phones' => [], 'key' => 'email:'.$email, 'shown' => $email];
        }
        $digits = preg_replace('/\D+/', '', $input);
        if ($digits === '' || strlen($digits) < 7 || strlen($digits) > 15 || preg_match('/[^\d\s().+\-]/', $input)) {
            throw RuleViolation::because(__('Type an email address, or a phone number with its country code (7 to 15 digits).'));
        }

        return ['email' => null, 'phones' => ['+'.$digits, $digits], 'key' => 'phone:'.$digits, 'shown' => '+'.$digits];
    }

    /** @return array<string,mixed> */
    public function find(array $id): array
    {
        $leads = Lead::query()->where(function ($q) use ($id) {
            if ($id['email']) {
                $q->where('email_normalized', $id['email']);
            } else {
                $q->whereIn('phone_e164', $id['phones']);
            }
        })->whereNull('erased_at')->orderBy('id')->get();
        $leadIds = $leads->pluck('id')->all();

        $contacts = Contact::query()->where(fn ($q) => $this->matchColumns($q, 'contacts.email', 'contacts.phone', $id))->orderBy('id')->get();
        $contactIds = $contacts->pluck('id')->all();
        $mock = MockCrmContact::query()->where(fn ($q) => $this->matchColumns($q, 'mock_crm_contacts.email', 'mock_crm_contacts.phone', $id))->get();
        $unmatched = DB::table('unmatched_messages')->where('workspace_id', $this->workspaceId())->where(function ($q) use ($id) {
            $id['email'] ? $q->whereRaw('lower(from_address) = ?', [$id['email']]) : $q->whereIn('from_address', $id['phones']);
        })->get();
        $trash = $this->trashFor($id, $contacts);
        // The saved copies that let a lead merge be undone: of a lead merged away that was this person, or of a merge into one of their leads.
        $merges = \App\Models\LeadMerge::query()->where(function ($q) use ($id, $leadIds) {
            $id['email'] ? $q->where('email_normalized', $id['email']) : $q->whereIn('phone_e164', $id['phones'] ?: ['-']);
            if ($leadIds) {
                $q->orWhereIn('survivor_id', $leadIds);
            }
        })->get();
        $dealIds = $contactIds ? DB::table('deals')->whereIn('contact_id', $contactIds)->pluck('id')->all() : [];

        $count = fn (string $table, string $col, array $ids) => $ids ? DB::table($table)->whereIn($col, $ids)->count() : 0;

        return [
            'leads' => $leads, 'contacts' => $contacts, 'mock_contacts' => $mock, 'unmatched' => $unmatched, 'trash' => $trash, 'merges' => $merges, 'deal_ids' => $dealIds,
            'counts' => [
                'leads' => $leads->count(), 'contacts' => $contacts->count(),
                'messages' => $count('messages', 'lead_id', $leadIds), 'files' => $count('lead_attachments', 'lead_id', $leadIds), 'events' => $count('lead_events', 'lead_id', $leadIds),
                'follow_ups' => $count('follow_ups', 'lead_id', $leadIds), 'meetings' => $count('meetings', 'lead_id', $leadIds),
                'calls' => $count('call_records', 'lead_id', $leadIds), 'notes' => $count('activities', 'contact_id', $contactIds),
                'deals' => count($dealIds), 'unmatched' => $unmatched->count(), 'in_trash' => $trash->count(), 'merge_copies' => $merges->count(), 'demo_crm' => $mock->count(),
            ],
            'team_member' => $this->isTeamMember($id),
            'sent_to_crm' => $leads->whereNotNull('crm_contact_id')->count(),
        ];
    }

    /** A plain, complete copy of what is held, as data a person can read. @return array<string,mixed> */
    public function export(array $id, array $found): array
    {
        $leadIds = $found['leads']->pluck('id')->all();
        $fields = \App\Models\CustomField::orderBy('position')->orderBy('id')->get();
        $rows = fn (string $table, string $col, array $ids, array $cols) => $ids ? DB::table($table)->whereIn($col, $ids)->orderBy('id')->get($cols)->map(fn ($r) => (array) $r)->all() : [];

        return [
            'about_this_file' => 'Everything this workspace holds about the person who uses '.$id['shown'].', produced on '.now()->toIso8601String().'. Internal ids are left out.',
            'leads' => $found['leads']->map(fn (Lead $l) => [
                'name' => $l->fullName(), 'email' => $l->email, 'phone' => $l->phone, 'company' => $l->company, 'job_title' => $l->job_title, 'country' => $l->country,
                'what_they_wrote' => $l->message, 'consent_to_be_contacted' => $l->consent, 'received_at' => optional($l->received_at)->toIso8601String(), 'attribution' => $l->attribution,
                'first_reply_at' => optional($l->first_response_at)->toIso8601String(), 'first_reply_by' => $l->first_response_by,
                'details' => $fields->mapWithKeys(fn ($f) => [$f->name => $f->show(($l->custom ?? [])[(string) $f->id] ?? null)])->filter(fn ($v) => $v !== '')->all(),
            ])->all(),
            'history' => $rows('lead_events', 'lead_id', $leadIds, ['type', 'message', 'created_at']),
            'messages' => $rows('messages', 'lead_id', $leadIds, ['direction', 'channel', 'subject', 'body', 'status', 'sender', 'created_at']),
            'follow_ups' => $rows('follow_ups', 'lead_id', $leadIds, ['kind', 'due_at', 'note', 'status', 'completed_at']),
            'meetings' => $rows('meetings', 'lead_id', $leadIds, ['title', 'starts_at', 'ends_at', 'location', 'notes', 'status']),
            'calls' => $rows('call_records', 'lead_id', $leadIds, ['direction', 'from_number', 'to_number', 'started_at', 'talk_seconds', 'transcript', 'summary']),
            'contacts' => $found['contacts']->map(fn (Contact $c) => ['name' => $c->fullName(), 'email' => $c->email, 'phone' => $c->phone, 'job_title' => $c->job_title, 'country' => $c->country, 'details' => $fields->mapWithKeys(fn ($f) => [$f->name => $f->show(($c->custom ?? [])[(string) $f->id] ?? null)])->filter(fn ($v) => $v !== '')->all(), 'created_at' => optional($c->created_at)->toIso8601String()])->all(),
            'notes_on_contacts' => $rows('activities', 'contact_id', $found['contacts']->pluck('id')->all(), ['kind', 'body', 'due_at', 'completed_at', 'created_at']),
            'deals' => $rows('deals', 'id', $found['deal_ids'], ['name', 'amount_cents', 'currency', 'status', 'created_at']),
            'consent_history' => app(ConsentLedger::class)->historyFor($id['key']),
            'unmatched_messages' => $found['unmatched']->map(fn ($u) => ['channel' => $u->channel, 'subject' => $u->subject, 'body' => $u->body, 'received_at' => $u->received_at])->all(),
        ];
    }

    /**
     * Erases what identifies the person. Everything happens in one transaction: either all of it or none.
     *
     * @return array<string,int>  what was changed, by kind
     */
    public function erase(array $id, array $found, ?User $actor, ?string $reference = null): array
    {
        $leadIds = $found['leads']->pluck('id')->all();
        $contactIds = $found['contacts']->pluck('id')->all();
        $names = $found['leads']->toBase()->map(fn (Lead $l) => $l->fullName())->merge($found['contacts']->toBase()->map(fn (Contact $c) => $c->fullName()))->filter()->unique()->values()->all();
        $identifiers = array_values(array_filter([$id['email'], ...$id['phones']]));
        $done = [];

        DB::transaction(function () use ($id, $found, $leadIds, $contactIds, $names, $identifiers, &$done) {
            $now = now();

            // Files kept on their leads (the file and its row) go with the person.
            if ($leadIds) {
                foreach (\App\Models\LeadAttachment::whereIn('lead_id', $leadIds)->get() as $file) {
                    $file->destroyWithFile();
                }
            }

            // Leads: the row stays, the person goes.
            foreach ($found['leads'] as $lead) {
                $keep = is_array($lead->attribution) ? array_intersect_key($lead->attribution, array_flip(self::KEEP_ATTRIBUTION)) : null;
                DB::table('leads')->where('id', $lead->id)->update([
                    'first_name' => 'Erased', 'last_name' => 'person', 'email' => null, 'phone' => null, 'company' => null, 'job_title' => null, 'message' => null, 'raw_payload' => null,
                    'email_normalized' => null, 'phone_e164' => null, 'company_domain' => null, 'is_free_email' => false, 'ai' => null, 'last_error' => null,
                    'attribution' => $keep ? json_encode($keep) : null, 'custom' => null, 'erased_at' => $now,
                    // The score's explanation keeps the phone number, company and domain that earned the points; staff-typed reasons and the sender's own id can name the person too.
                    'score_breakdown' => null, 'temperature_reason' => null, 'external_id' => null,
                ]);
            }
            $done['leads'] = count($leadIds);

            if ($leadIds) {
                // Nobody is left to reply to: stop the reply clock and the reminders, like closing the lead, so staff are not told to contact an erased person.
                DB::table('follow_ups')->whereIn('lead_id', $leadIds)->where('status', 'open')->update(['status' => 'cancelled', 'completed_at' => $now, 'outcome' => 'Personal data erased on request.']);
                DB::table('leads')->whereIn('id', $leadIds)->whereNull('closed_at')->update(['closed_at' => $now, 'closed_reason' => Lead::ERASED_REASON, 'closed_by' => 'Privacy request']);
                $done['history'] = DB::table('lead_events')->whereIn('lead_id', $leadIds)->update(['message' => 'Details erased.', 'meta' => null]);
                $done['messages'] = DB::table('messages')->whereIn('lead_id', $leadIds)->update(['body' => '[erased]', 'subject' => null, 'reply_to' => null, 'error' => null]);
                DB::table('messages')->whereIn('lead_id', $leadIds)->where('direction', 'in')->update(['sender' => 'Erased person']);   // the sender of what they wrote is them
                $done['follow_ups'] = DB::table('follow_ups')->whereIn('lead_id', $leadIds)->update(['note' => null]);
                DB::table('follow_ups')->whereIn('lead_id', $leadIds)->whereNotIn('status', ['open'])->update(['outcome' => 'Personal data erased on request.']);   // what staff typed when finishing one
                $done['meetings'] = DB::table('meetings')->whereIn('lead_id', $leadIds)->update(['title' => 'Meeting', 'notes' => null, 'location' => null, 'outcome' => null]);
                DB::table('connector_deliveries')->whereIn('lead_id', $leadIds)->update(['error' => null, 'external_id' => null]);   // an outside tool's refusal can quote the person's details
                $callIds = DB::table('call_records')->whereIn('lead_id', $leadIds)->pluck('id')->all();
                $done['calls'] = DB::table('call_records')->whereIn('lead_id', $leadIds)->update([
                    'from_number' => null, 'to_number' => null, 'transcript' => null, 'summary' => null, 'review_note' => null, 'outcome_note' => null, 'recording_ref' => null, 'has_recording' => false,
                ]);
                if ($callIds) {
                    DB::table('call_scores')->whereIn('call_record_id', $callIds)->update(['note' => null, 'coaching_note' => null]);
                }
                DB::table('crm_sync_attempts')->whereIn('lead_id', $leadIds)->update(['error' => null]);
                DB::table('call_intents')->whereIn('lead_id', $leadIds)->update(['number' => '[erased]']);
                // Messages and alerts sent about or to them: the recipient and text go.
                DB::table('outbox_messages')->where('workspace_id', $this->workspaceId())->where(fn ($q) => $q->whereIn('lead_id', $leadIds)->orWhereIn('recipient', $identifiers))
                    ->update(['recipient' => '[erased]', 'subject' => '[erased]', 'body' => '[erased]', 'error' => null]);
                // A one-line note on the lead itself, with nothing personal in it.
                foreach ($leadIds as $leadId) {
                    DB::table('lead_events')->insert(['lead_id' => $leadId, 'type' => 'data_erased', 'message' => 'Personal data erased on request. Counts and reply times are kept.', 'meta' => null, 'created_at' => $now]);
                }
            }

            // Contacts: deleted, with the notes written only on them. Their deals stay, without the person's name or notes.
            if ($contactIds) {
                $dealIds = $found['deal_ids'];
                if ($dealIds) {
                    DB::table('deals')->whereIn('id', $dealIds)->update(['name' => 'Deal (details erased)', 'contact_id' => null, 'custom' => null]);
                    $done['deals'] = count($dealIds);
                    DB::table('activities')->whereIn('deal_id', $dealIds)->update(['body' => '[erased]', 'contact_id' => null]);
                }
                $done['notes'] = DB::table('activities')->whereIn('contact_id', $contactIds)->count();
                DB::table('contacts')->whereIn('id', $contactIds)->delete();   // their own notes go with them
                $done['contacts'] = count($contactIds);
            }

            if ($found['mock_contacts']->isNotEmpty()) {
                DB::table('mock_crm_contacts')->whereIn('id', $found['mock_contacts']->pluck('id'))->delete();
                $done['demo_crm'] = $found['mock_contacts']->count();
            }
            if ($found['unmatched']->isNotEmpty()) {
                DB::table('unmatched_messages')->whereIn('id', $found['unmatched']->pluck('id'))->delete();
                $done['unmatched'] = $found['unmatched']->count();
            }
            if ($found['trash']->isNotEmpty()) {
                TrashItem::whereIn('id', $found['trash']->pluck('id'))->delete();
                $done['in_trash'] = $found['trash']->count();
            }

            // The saved copies that let a lead merge be undone hold the person's data too.
            if ($found['merges']->isNotEmpty()) {
                \App\Models\LeadMerge::whereIn('id', $found['merges']->pluck('id'))->delete();
                $done['merge_copies'] = $found['merges']->count();
            }

            // Names written into the audit trail when a record was deleted.
            if ($names) {
                $scrub = DB::table('audit_logs')->where('workspace_id', $this->workspaceId())->where(fn ($q) => $q->where('action', 'like', 'crm.%')->orWhere('action', 'like', 'trash.%'))->get(['id', 'meta']);
                foreach ($scrub as $row) {
                    $meta = json_decode((string) $row->meta, true);
                    if (! is_array($meta)) {
                        continue;
                    }
                    $changed = false;
                    foreach (['name', 'title'] as $key) {   // created, updated, deleted, restored and purged records all keep a name here
                        if (isset($meta[$key]) && is_string($meta[$key]) && in_array($meta[$key], $names, true)) {
                            $meta[$key] = '[erased]';
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        DB::table('audit_logs')->where('id', $row->id)->update(['meta' => json_encode($meta)]);
                    }
                }
            }
        });

        AuditLog::record('privacy.erased', $actor, null, ['fingerprint' => $this->fingerprint($id), 'changed' => array_filter($done), 'reference' => $reference !== null ? mb_substr($reference, 0, 120) : null]);

        return array_filter($done);
    }

    /**
     * Erases one lead only (not the person's other leads or contacts): used by the retention rule for old closed leads.
     *
     * @return array<string,int>
     */
    public function eraseLead(Lead $lead, string $reference): array
    {
        $id = ['email' => $lead->email_normalized, 'phones' => array_values(array_filter([$lead->phone_e164])), 'key' => 'lead:'.$lead->id, 'shown' => 'lead '.$lead->id];
        $found = ['leads' => collect([$lead]), 'contacts' => collect(), 'mock_contacts' => collect(), 'unmatched' => collect(), 'trash' => collect(), 'merges' => collect(), 'deal_ids' => []];

        return $this->erase($id, $found, null, $reference);
    }

    /** A short one-way fingerprint, so the audit trail can show that a request was handled without keeping the person's details. */
    public function fingerprint(array $id): string
    {
        return substr(hash_hmac('sha256', $id['key'], (string) config('app.key')), 0, 12);
    }

    /** @return Collection<int,TrashItem> deleted contacts held in the trash for this person */
    private function trashFor(array $id, Collection $contacts): Collection
    {
        return TrashItem::query()->where('kind', 'contact')->get()->filter(function (TrashItem $t) use ($id) {
            $row = $t->data()['row'] ?? [];
            $email = mb_strtolower((string) ($row['email'] ?? ''));
            $phone = preg_replace('/\D+/', '', (string) ($row['phone'] ?? ''));

            return ($id['email'] && $email === $id['email']) || (! $id['email'] && $phone !== '' && in_array($phone, array_map(fn ($p) => ltrim($p, '+'), $id['phones']), true));
        })->values();
    }

    private function matchColumns($q, string $emailCol, string $phoneCol, array $id): void
    {
        if ($id['email']) {
            $q->whereRaw("lower({$emailCol}) = ?", [$id['email']]);

            return;
        }
        $clean = "replace(replace(replace(replace(replace({$phoneCol}, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '')";
        $q->whereIn(DB::raw($clean), $id['phones']);
    }

    private function isTeamMember(array $id): bool
    {
        if (! $id['email']) {
            return false;
        }
        $workspace = app(CurrentWorkspace::class)->get();

        return Owner::whereRaw('lower(email) = ?', [$id['email']])->exists() || ($workspace && $workspace->users()->whereRaw('lower(users.email) = ?', [$id['email']])->exists());
    }

    private function workspaceId(): ?int
    {
        return app(CurrentWorkspace::class)->id();
    }
}
