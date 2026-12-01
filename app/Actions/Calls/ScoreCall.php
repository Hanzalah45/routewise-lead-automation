<?php

namespace App\Actions\Calls;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\CallScore;
use App\Models\User;
use App\Support\CallSettings;
use Illuminate\Support\Str;

/**
 * A manager scores a finished, answered call against the workspace rubric (1 to 5 per criterion, weighted) and may leave a coaching note for
 * the lead's owner. One scorecard per manager per call; scoring again replaces it. The rubric is copied into the score, so editing the rubric
 * later never changes old scores. Scores are a person's judgement, never produced by a tool.
 */
class ScoreCall
{
    /** @param array<string,mixed> $ratings criterion key => 1..5 */
    public function handle(CallRecord $call, User $scorer, array $ratings, ?string $note, ?string $coaching): CallScore
    {
        if (! $call->lead_id || ! $call->isFinal() || ! $call->wasAnswered()) {
            throw RuleViolation::because(__('Only an answered call that belongs to a lead can be scored.'));
        }

        $rows = [];
        $total = 0;
        $earned = 0;
        foreach (CallSettings::rubric() as $criterion) {
            $value = $ratings[$criterion['key']] ?? null;
            if (! is_numeric($value) || (int) $value < 1 || (int) $value > 5 || (string) (int) $value !== (string) $value) {
                throw RuleViolation::because(__('Rate every criterion from 1 to 5.'));
            }
            $rows[] = $criterion + ['rating' => (int) $value];
            $total += $criterion['weight'] * 5;
            $earned += $criterion['weight'] * (int) $value;
        }
        $percent = (int) round($earned / max(1, $total) * 100);

        $score = CallScore::where('call_record_id', $call->id)->where('scorer_id', $scorer->id)->first() ?? new CallScore(['uuid' => (string) Str::uuid()]);
        $score->fill([
            'call_record_id' => $call->id, 'scorer_id' => $scorer->id, 'coachee_owner_id' => $call->lead?->owner_id, 'ratings' => $rows, 'percent' => $percent,
            'note' => filled($note) ? trim((string) $note) : null, 'coaching_note' => filled($coaching) ? trim((string) $coaching) : null, 'coaching_seen_at' => null,
        ])->save();
        AuditLog::record('call.scored', $scorer, $call, ['percent' => $percent]);

        return $score;
    }
}
