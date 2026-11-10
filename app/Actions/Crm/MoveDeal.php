<?php

namespace App\Actions\Crm;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Automation\AutomationRunner;
use Illuminate\Validation\ValidationException;

/** Moves a deal to another stage of its own pipeline. A won or lost stage closes the deal; an open stage reopens it. */
class MoveDeal
{
    public function handle(Deal $deal, PipelineStage $stage, ?User $actor, ?string $lostReason = null): Deal
    {
        if ($stage->pipeline_id !== $deal->pipeline_id) {
            throw ValidationException::withMessages(['stage_id' => 'That stage belongs to a different pipeline.']);
        }
        if ($stage->id === $deal->stage_id) {
            // Already there. On a lost deal a new reason is still worth keeping: it replaces the old one and says so in the history.
            if ($stage->kind === 'lost' && $lostReason !== null && $lostReason !== '' && $lostReason !== $deal->lost_reason) {
                $deal->update(['lost_reason' => $lostReason]);
                Activity::create(['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'user_id' => $actor?->id, 'kind' => 'note', 'body' => "Reason for losing changed to: {$lostReason}"]);
            }

            return $deal;
        }

        $from = $deal->stage->name;
        $deal->update([
            'stage_id' => $stage->id,
            'status' => $stage->kind,
            'closed_at' => $stage->isClosed() ? now() : null,
            'lost_reason' => $stage->kind === 'lost' ? $lostReason : null,
        ]);

        Activity::create(['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'user_id' => $actor?->id, 'kind' => 'note', 'body' => "Moved from {$from} to {$stage->name}.".($stage->kind === 'lost' && $lostReason ? " Reason: {$lostReason}" : '')]);

        $deal->refresh();
        app(AutomationRunner::class)->dispatch('deal.stage_changed', $deal, 'deal:'.$deal->id.':to:'.$stage->id.':'.now()->format('YmdHisu'));

        return $deal;
    }
}
