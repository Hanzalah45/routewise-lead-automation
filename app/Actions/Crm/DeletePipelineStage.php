<?php

namespace App\Actions\Crm;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\PipelineStage;
use App\Models\User;

class DeletePipelineStage
{
    public function handle(PipelineStage $stage, User $actor): void
    {
        if ($stage->kind !== 'open') {
            throw RuleViolation::because(__('The Won and Lost stages cannot be deleted.'));
        }
        if ($stage->deals()->exists()) {
            throw RuleViolation::because(__('This stage still has deals. Move them to another stage first.'));
        }
        if (PipelineStage::where('pipeline_id', $stage->pipeline_id)->where('kind', 'open')->count() <= 1) {
            throw RuleViolation::because(__('A pipeline needs at least one open stage.'));
        }

        $name = $stage->name;
        $stage->delete();
        AuditLog::record('crm.stage_deleted', $actor, null, ['name' => $name]);
    }
}
