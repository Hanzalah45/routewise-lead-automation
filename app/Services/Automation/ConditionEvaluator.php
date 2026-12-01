<?php

namespace App\Services\Automation;

use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/** Turns a lead or deal into plain facts and checks an automation's conditions against them. All conditions must hold. */
class ConditionEvaluator
{
    /** @return array<string,string|int|float|null> */
    public function facts(Model $subject): array
    {
        if ($subject instanceof Lead) {
            return ['tier' => $subject->tier, 'score' => (int) $subject->score, 'country' => $subject->country ? strtoupper($subject->country) : null, 'source' => $subject->source?->slug,
                'hours_waiting' => $this->hoursWaiting($subject)];
        }
        if ($subject instanceof Deal) {
            $subject->loadMissing('stage');

            return [
                'stage_kind' => $subject->stage?->kind, 'stage_name' => $subject->stage?->name,
                'amount' => $subject->amount_cents === null ? null : $subject->amount_cents / 100, 'currency' => $subject->currency,
            ];
        }

        return [];
    }

    /** Whole hours since we last wrote to the lead, when nothing has come back since. Null when the last message is from the customer or there is none. */
    private function hoursWaiting(Lead $lead): ?int
    {
        $last = $lead->messages()->reorder()->orderByDesc('id')->first(['direction', 'created_at']);

        return $last && $last->direction === 'out' && $last->created_at ? (int) floor($last->created_at->diffInHours(now(), true)) : null;
    }

    /** @param  list<array{field:string,op:string,value:string}>  $conditions */
    public function matches(array $conditions, array $facts): bool
    {
        foreach ($conditions as $c) {
            if (! $this->holds($facts[$c['field']] ?? null, $c['op'], (string) $c['value'])) {
                return false;
            }
        }

        return true;
    }

    private function holds(string|int|float|null $actual, string $op, string $expected): bool
    {
        if ($actual === null) {
            return $op === 'neq';   // a missing fact is "not" anything, and never "at least" or "at most" anything
        }

        return match ($op) {
            'eq' => mb_strtolower((string) $actual) === mb_strtolower(trim($expected)),
            'neq' => mb_strtolower((string) $actual) !== mb_strtolower(trim($expected)),
            'gte' => is_numeric($expected) && (float) $actual >= (float) $expected,
            'lte' => is_numeric($expected) && (float) $actual <= (float) $expected,
            default => false,
        };
    }
}
