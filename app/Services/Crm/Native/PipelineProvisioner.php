<?php

namespace App\Services\Crm\Native;

use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Support\Facades\DB;

/** Every workspace gets one default sales pipeline the first time the CRM is touched. Admins can rename its stages later. */
class PipelineProvisioner
{
    /** name, probability, kind */
    private const DEFAULT_STAGES = [
        ['New', 10, 'open'],
        ['Qualified', 25, 'open'],
        ['Proposal', 50, 'open'],
        ['Negotiation', 75, 'open'],
        ['Won', 100, 'won'],
        ['Lost', 0, 'lost'],
    ];

    public function ensureDefault(): Pipeline
    {
        $existing = Pipeline::where('is_default', true)->with('stages')->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () {
            $pipeline = Pipeline::create(['name' => 'Sales pipeline', 'is_default' => true]);
            foreach (self::DEFAULT_STAGES as $i => [$name, $probability, $kind]) {
                PipelineStage::create(['pipeline_id' => $pipeline->id, 'name' => $name, 'position' => $i + 1, 'probability' => $probability, 'kind' => $kind]);
            }

            return $pipeline->load('stages');
        });
    }

    /** The stage a new inbound deal starts in: the first open stage. */
    public function firstOpenStage(Pipeline $pipeline): PipelineStage
    {
        return $pipeline->stages->firstWhere('kind', 'open') ?? $pipeline->stages->first();
    }
}
