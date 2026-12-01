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

        return DB::transaction(fn () => $this->make('Sales pipeline', true));
    }

    public const MAX_PIPELINES = 5;

    /** The pipeline with this id in the current workspace, or the default one when none (or a stranger's) is asked for. */
    public function resolve(mixed $id): Pipeline
    {
        $found = is_scalar($id) && ctype_digit((string) $id) ? Pipeline::with('stages')->find((int) $id) : null;

        return $found ?? $this->ensureDefault();
    }

    /** Every pipeline of the workspace, the default first. @return \Illuminate\Support\Collection<int,Pipeline> */
    public function all(): \Illuminate\Support\Collection
    {
        $this->ensureDefault();

        return Pipeline::with('stages')->orderByDesc('is_default')->orderBy('name')->get();
    }

    /** A further pipeline with the same six starting stages, to be renamed and shaped in Settings. */
    public function create(string $name): Pipeline
    {
        return DB::transaction(fn () => $this->make(trim($name), false));
    }

    private function make(string $name, bool $default): Pipeline
    {
        $pipeline = Pipeline::create(['name' => $name, 'is_default' => $default]);
        foreach (self::DEFAULT_STAGES as $i => [$stageName, $probability, $kind]) {
            PipelineStage::create(['pipeline_id' => $pipeline->id, 'name' => $stageName, 'position' => $i + 1, 'probability' => $probability, 'kind' => $kind]);
        }

        return $pipeline->load('stages');
    }

    /** The stage a new inbound deal starts in: the first open stage. */
    public function firstOpenStage(Pipeline $pipeline): PipelineStage
    {
        return $pipeline->stages->firstWhere('kind', 'open') ?? $pipeline->stages->first();
    }
}
