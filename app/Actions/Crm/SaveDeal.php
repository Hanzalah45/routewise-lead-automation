<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Deal;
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

        if ($deal === null) {
            $pipeline = $this->pipelines->ensureDefault();
            $stage = $stageId ? PipelineStage::findOrFail($stageId) : $this->pipelines->firstOpenStage($pipeline);
            $deal = Deal::create($data + ['pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'status' => $stage->kind, 'closed_at' => $stage->isClosed() ? now() : null, 'lost_reason' => $stage->kind === 'lost' ? $lostReason : null]);
            AuditLog::record('crm.deal_created', $actor, $deal, ['name' => $deal->name]);

            return $deal;
        }

        $deal->update($data);
        if ($stageId) {
            $this->move->handle($deal->refresh(), PipelineStage::findOrFail($stageId), $actor, $lostReason);
        }
        AuditLog::record('crm.deal_updated', $actor, $deal, ['name' => $deal->name]);

        return $deal->refresh();
    }
}
