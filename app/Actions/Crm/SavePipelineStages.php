<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Pipeline;
use App\Models\User;

/** Renames stages and sets the win probability of open stages. Won and lost stages keep 100 and 0. */
class SavePipelineStages
{
    /** @param  array<int,array{name:string,probability?:int|string|null}>  $stages  keyed by stage id */
    public function handle(Pipeline $pipeline, array $stages, User $actor): void
    {
        foreach ($pipeline->stages as $stage) {
            $input = $stages[$stage->id] ?? null;
            if ($input === null) {
                continue;
            }
            $stage->update([
                'name' => trim($input['name']),
                'probability' => $stage->kind === 'open' ? (int) ($input['probability'] ?? $stage->probability) : $stage->probability,
            ]);
        }
        AuditLog::record('crm.pipeline_updated', $actor, $pipeline, ['pipeline' => $pipeline->name]);
    }
}
