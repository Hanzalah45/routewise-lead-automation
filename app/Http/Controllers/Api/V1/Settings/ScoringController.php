<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\ScoringController as WebScoring;
use App\Models\ScoringRule;
use App\Services\Leads\LeadNormalizer;
use App\Services\Leads\LeadScorer;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScoringController extends ApiController
{
    public function index(): JsonResponse
    {
        return $this->many(ScoringRule::orderBy('sort')->get()->map([PresentSettings::class, 'scoringRule']));
    }

    /** Only the rules and fields sent change. */
    public function update(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $data = $request->validate([
            'rules' => ['required', 'array'],
            'rules.*.id' => ['required', 'integer', 'distinct', Rule::exists('scoring_rules', 'id')->where('workspace_id', $current->id())],
            'rules.*.points' => ['sometimes', 'required', 'integer', 'between:-100,100'],
            'rules.*.active' => ['sometimes', 'required', 'boolean'],
        ]);
        foreach ($data['rules'] as $row) {
            ScoringRule::findOrFail($row['id'])->update(array_intersect_key($row, ['points' => true, 'active' => true]));
        }

        return $this->index();
    }

    /** Scores a made-up lead and stores nothing. The web screen's own calculation. */
    public function simulate(Request $request, LeadNormalizer $normalizer, LeadScorer $scorer): JsonResponse
    {
        return $this->one(app(WebScoring::class)->simulate($request, $normalizer, $scorer)->getData(true));
    }
}
