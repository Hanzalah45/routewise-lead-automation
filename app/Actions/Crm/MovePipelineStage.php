<?php

namespace App\Actions\Crm;

use App\Models\PipelineStage;
use Illuminate\Support\Facades\DB;

/** Swaps an open stage with its open neighbour. Open stages never cross Won or Lost. */
class MovePipelineStage
{
    public function handle(PipelineStage $stage, string $direction): void
    {
        if ($stage->kind !== 'open') {
            return;
        }

        $open = PipelineStage::where('pipeline_id', $stage->pipeline_id)->where('kind', 'open')->orderBy('position')->get()->values();
        $index = $open->search(fn (PipelineStage $s) => $s->id === $stage->id);
        if ($index === false) {
            return;
        }
        $neighbour = $direction === 'up' ? ($index > 0 ? $open[$index - 1] : null) : ($open[$index + 1] ?? null);
        if ($neighbour === null) {
            return;
        }

        DB::transaction(function () use ($stage, $neighbour) {
            [$a, $b] = [$stage->position, $neighbour->position];
            $stage->update(['position' => $b]);
            $neighbour->update(['position' => $a]);
        });
    }
}
