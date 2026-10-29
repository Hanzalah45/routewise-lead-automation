<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AddPipelineStage
{
    /** New stages are open and sit after the last open stage, before Won and Lost. */
    public function handle(Pipeline $pipeline, string $name, int $probability, User $actor): PipelineStage
    {
        return DB::transaction(function () use ($pipeline, $name, $probability, $actor) {
            $stages = $pipeline->stages()->get();
            $lastOpen = $stages->where('kind', 'open')->last();
            $position = ($lastOpen?->position ?? 0) + 1;

            $stages->where('position', '>=', $position)->each(fn (PipelineStage $s) => $s->update(['position' => $s->position + 1]));
            $stage = PipelineStage::create(['pipeline_id' => $pipeline->id, 'name' => trim($name), 'position' => $position, 'probability' => $probability, 'kind' => 'open']);
            AuditLog::record('crm.stage_added', $actor, $stage, ['name' => $stage->name]);

            return $stage;
        });
    }
}
