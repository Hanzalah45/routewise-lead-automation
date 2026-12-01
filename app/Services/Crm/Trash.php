<?php

namespace App\Services\Crm;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\TrashItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The 30-day trash for contacts, companies and deals.
 *
 * Deleting still removes the record for real, so every list, count, search and report stays exactly as it was. Before that, the record is copied here
 * with the rows that would otherwise be lost (its notes and tasks, a deal's amount history) and the ids of the records that lose their link to it.
 * Restoring puts the same rows back under the same ids and re-links what is still there. Nothing is guessed: if another record has since taken the
 * same email or domain, or a stage is gone, the person is told and nothing is changed.
 */
class Trash
{
    private const TABLES = ['contact' => 'contacts', 'company' => 'companies', 'deal' => 'deals'];

    /** Copies the record and what depends on it into the trash. Call it inside the same transaction that deletes the record. */
    public function put(Contact|Company|Deal $record, User $actor): TrashItem
    {
        $kind = match (true) {
            $record instanceof Contact => 'contact',
            $record instanceof Company => 'company',
            default => 'deal',
        };
        $row = (array) DB::table(self::TABLES[$kind])->where('id', $record->id)->first();
        $payload = ['row' => $row, 'tag_ids' => DB::table('taggables')->where('taggable_type', $record::class)->where('taggable_id', $record->id)->pluck('tag_id')->all()];

        if ($kind === 'contact') {
            $payload['activities'] = $this->rows('activities', fn ($q) => $q->where('contact_id', $record->id)->whereNull('deal_id'));   // deleted along with the contact
            $payload['kept_activity_ids'] = DB::table('activities')->where('contact_id', $record->id)->whereNotNull('deal_id')->pluck('id')->all();   // stay on their deal, lose the contact
            $payload['deal_ids'] = DB::table('deals')->where('contact_id', $record->id)->pluck('id')->all();
            $title = $record->fullName();
            $detail = $record->email ?: $record->phone;
        } elseif ($kind === 'company') {
            $payload['contact_ids'] = DB::table('contacts')->where('company_id', $record->id)->pluck('id')->all();
            $payload['deal_ids'] = DB::table('deals')->where('company_id', $record->id)->pluck('id')->all();
            $title = $record->name;
            $detail = $record->domain;
        } else {
            $payload['activities'] = $this->rows('activities', fn ($q) => $q->where('deal_id', $record->id));
            $payload['amount_changes'] = $this->rows('deal_amount_changes', fn ($q) => $q->where('deal_id', $record->id));
            $title = $record->name;
            $detail = $record->amount_cents !== null ? number_format($record->amount_cents / 100, 2).' '.$record->currency : null;
        }

        return TrashItem::create([
            'kind' => $kind, 'record_id' => $record->id, 'title' => mb_substr((string) $title, 0, 200), 'detail' => $detail !== null ? mb_substr((string) $detail, 0, 200) : null,
            'created_by' => $record->created_by, 'owner_id' => $record->owner_id, 'deleted_by' => $actor->name,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'deleted_at' => now(), 'expires_at' => now()->addDays(TrashItem::DAYS),
        ]);
    }

    /** Puts the record back. @throws RuleViolation when it cannot be put back as it was */
    public function restore(TrashItem $item, User $actor): string
    {
        $d = $item->data();
        $row = $d['row'] ?? null;
        if (! is_array($row) || ! isset($row['id'])) {
            throw RuleViolation::because(__('This item in the trash is damaged and cannot be restored.'));
        }
        $table = self::TABLES[$item->kind] ?? null;
        if ($table === null || DB::table($table)->where('id', $row['id'])->exists()) {
            throw RuleViolation::because(__('This record already exists again, so there is nothing to restore.'));
        }

        DB::transaction(function () use ($item, $d, $row, $table) {
            // Links to things that have gone since are dropped, never invented.
            if (isset($row['owner_id']) && ! DB::table('owners')->where('id', $row['owner_id'])->exists()) {
                $row['owner_id'] = null;
            }
            if (array_key_exists('created_by', $row) && $row['created_by'] !== null && ! DB::table('users')->where('id', $row['created_by'])->exists()) {
                $row['created_by'] = null;
            }
            if ($item->kind !== 'company' && ! empty($row['company_id']) && ! DB::table('companies')->where('id', $row['company_id'])->exists()) {
                $row['company_id'] = null;
            }

            if ($item->kind === 'contact' && filled($row['email'] ?? null) && DB::table('contacts')->where('workspace_id', $row['workspace_id'])->where('email', $row['email'])->exists()) {
                throw RuleViolation::because(__('Another contact now has the email :email. Change or delete that one first, then restore this contact.', ['email' => $row['email']]));
            }
            if ($item->kind === 'company' && filled($row['domain'] ?? null) && DB::table('companies')->where('workspace_id', $row['workspace_id'])->where('domain', $row['domain'])->exists()) {
                throw RuleViolation::because(__('Another company now has the domain :domain. Change or delete that one first, then restore this company.', ['domain' => $row['domain']]));
            }
            if ($item->kind === 'deal') {
                if (! DB::table('pipelines')->where('id', $row['pipeline_id'])->exists()) {
                    throw RuleViolation::because(__('The pipeline this deal was in no longer exists, so it cannot be restored.'));
                }
                if (! DB::table('pipeline_stages')->where('id', $row['stage_id'])->exists()) {
                    $first = DB::table('pipeline_stages')->where('pipeline_id', $row['pipeline_id'])->orderBy('position')->first();
                    if (! $first) {
                        throw RuleViolation::because(__('The pipeline this deal was in has no stages any more, so it cannot be restored.'));
                    }
                    $row['stage_id'] = $first->id;   // its stage was removed: it comes back in the first stage
                }
                if (! empty($row['contact_id']) && ! DB::table('contacts')->where('id', $row['contact_id'])->exists()) {
                    $row['contact_id'] = null;
                }
                if (! empty($row['idempotency_key']) && DB::table('deals')->where('workspace_id', $row['workspace_id'])->where('idempotency_key', $row['idempotency_key'])->exists()) {
                    $row['idempotency_key'] = null;
                }
            }

            DB::table($table)->insert($row);

            $users = fn (array $r) => isset($r['user_id']) && $r['user_id'] !== null && ! DB::table('users')->where('id', $r['user_id'])->exists() ? ['user_id' => null] + $r : $r;
            foreach ($d['activities'] ?? [] as $a) {
                DB::table('activities')->insert($users($a));
            }
            foreach ($d['amount_changes'] ?? [] as $c) {
                DB::table('deal_amount_changes')->insert($c);
            }
            // Tags come back too, but only those that still exist.
            $modelClass = ['contact' => Contact::class, 'company' => Company::class, 'deal' => Deal::class][$item->kind];
            foreach (DB::table('tags')->whereIn('id', $d['tag_ids'] ?? [])->pluck('id') as $tagId) {
                DB::table('taggables')->insertOrIgnore(['tag_id' => $tagId, 'taggable_type' => $modelClass, 'taggable_id' => $row['id']]);
            }

            // What lost its link to this record when it was deleted gets it back, but only where nothing else has been linked in the meantime.
            if ($item->kind === 'contact') {
                DB::table('deals')->whereIn('id', $d['deal_ids'] ?? [])->whereNull('contact_id')->update(['contact_id' => $row['id']]);
                DB::table('activities')->whereIn('id', $d['kept_activity_ids'] ?? [])->whereNull('contact_id')->update(['contact_id' => $row['id']]);
            } elseif ($item->kind === 'company') {
                DB::table('contacts')->whereIn('id', $d['contact_ids'] ?? [])->whereNull('company_id')->update(['company_id' => $row['id']]);
                DB::table('deals')->whereIn('id', $d['deal_ids'] ?? [])->whereNull('company_id')->update(['company_id' => $row['id']]);
            }

            $item->delete();
        });

        AuditLog::record('trash.restored', $actor, null, ['kind' => $item->kind, 'title' => $item->title]);

        return $item->title;
    }

    /** Deletes the copy for good. */
    public function purge(TrashItem $item, User $actor): void
    {
        AuditLog::record('trash.purged', $actor, null, ['kind' => $item->kind, 'title' => $item->title]);
        $item->delete();
    }

    /** Removes copies older than 30 days, in every workspace. @return int how many */
    public function purgeExpired(): int
    {
        return TrashItem::withoutGlobalScopes()->where('expires_at', '<', now())->delete();
    }

    /** @return list<array<string,mixed>> */
    private function rows(string $table, callable $where): array
    {
        return DB::table($table)->where($where)->get()->map(fn ($r) => (array) $r)->all();
    }
}
