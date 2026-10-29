<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\LeadNormalizer;
use App\Services\Leads\LeadScorer;

class RescoreLead
{
    public function __construct(private readonly LeadNormalizer $normalizer, private readonly LeadScorer $scorer) {}

    /** Scores the original payload again with the current rules. */
    public function handle(Lead $lead, User $actor): Lead
    {
        $result = $this->scorer->score($this->normalizer->normalise($lead->raw_payload ?? []));
        $before = $lead->score;
        $lead->update(['score' => $result['score'], 'tier' => $result['spam'] ? 'spam' : $result['tier'], 'score_breakdown' => $result['breakdown']]);
        $lead->record('rescored', "Re-scored by {$actor->name}: {$before} to {$lead->score}.");

        return $lead;
    }
}
