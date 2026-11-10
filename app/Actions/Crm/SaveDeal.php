<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Deal;
use App\Models\DealAmountChange;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;

class SaveDeal
{
    public function __construct(private readonly PipelineProvisioner $pipelines, private readonly MoveDeal $move) {}

    /** @param  array<string,mixed>  $data  attributes from DealRequest::dealAttributes() */
    public function handle(array $data, User $actor, ?Deal $deal = null): Deal
    {
        $stageId = $data['stage_id'] ?? null;
        $lostReason = $data['lost_reason'] ?? null;
        unset($data['stage_id'], $data['lost_reason']);

        $visibility = app(\App\Support\RecordVisibility::class);
        $data['owner_id'] = $visibility->defaultOwnerId(array_key_exists('owner_id', $data) || ! $deal?->exists ? ($data['owner_id'] ?? null) : $deal->owner_id, null, $deal?->owner_id);
        // A deal may only point at a contact or company the person may read, so it cannot be used to reach someone else's records.
        foreach (['contact_id' => \App\Models\Contact::class, 'company_id' => \App\Models\Company::class] as $field => $model) {
            if (! empty($data[$field]) && $visibility->restricted() && ! $model::visible()->whereKey($data[$field])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([$field => 'That record was not found.']);
            }
        }

        if ($deal === null) {
            $pipeline = $this->pipelines->ensureDefault();
            $stage = $stageId ? PipelineStage::findOrFail($stageId) : $this->pipelines->firstOpenStage($pipeline);
            $deal = Deal::create($data + ['created_by' => $actor->id, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'status' => $stage->kind, 'closed_at' => $stage->isClosed() ? now() : null, 'lost_reason' => $stage->kind === 'lost' ? $lostReason : null]);
            AuditLog::record('crm.deal_created', $actor, $deal, ['name' => $deal->name]);
            $this->recordAmount($deal, null, $actor);

            return $deal->refresh();
        }

        $before = $deal->only(['amount_cents', 'currency', 'amount_status']);
        $deal->update($data);
        $this->recordAmount($deal->refresh(), $before, $actor);
        if ($stageId) {
            $this->move->handle($deal->refresh(), PipelineStage::findOrFail($stageId), $actor, $lostReason);
        }
        AuditLog::record('crm.deal_updated', $actor, $deal, ['name' => $deal->name]);

        return $deal->refresh();
    }

    /**
     * Keeps the history of a deal's amount: who set it, when, what it was before. Nothing is written when amount, currency and
     * status are all unchanged, or when a new deal has no amount (it stays "Not set").
     *
     * @param  array{amount_cents:?int,currency:?string,amount_status:?string}|null  $before  null for a new deal
     */
    private function recordAmount(Deal $deal, ?array $before, User $actor): void
    {
        $after = $deal->only(['amount_cents', 'currency', 'amount_status']);
        $before ??= ['amount_cents' => null, 'currency' => null, 'amount_status' => null];
        $same = $before['amount_cents'] === $after['amount_cents'] && $before['amount_status'] === $after['amount_status']
            && ($after['amount_cents'] === null || $before['currency'] === $after['currency']);
        if ($same) {
            return;
        }

        DealAmountChange::create([
            'deal_id' => $deal->id, 'user_id' => $actor->id, 'source' => 'manual',
            'old_amount_cents' => $before['amount_cents'], 'new_amount_cents' => $after['amount_cents'],
            'old_currency' => $before['amount_cents'] === null ? null : $before['currency'], 'new_currency' => $after['amount_cents'] === null ? null : $after['currency'],
            'old_status' => $before['amount_status'], 'new_status' => $after['amount_status'],
        ]);

        $set = $after['amount_cents'] !== null;
        $deal->forceFill(['amount_set_by' => $set ? $actor->id : null, 'amount_set_at' => $set ? now() : null, 'amount_source' => $set ? 'manual' : null])->save();
        AuditLog::record('crm.deal_amount_changed', $actor, $deal, ['from' => $before, 'to' => $after]);
    }
}
