<?php

namespace App\Queries;

use App\Models\FollowUp;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The follow-up lists. Every list is limited to leads the signed-in person may read.
 * "No next action" shows worked leads (a first contact was made, the lead is still alive) with nothing scheduled: the gaps, not the schedule.
 */
class FollowUpBoard
{
    public const TABS = ['overdue' => 'Overdue', 'today' => 'Due today', 'upcoming' => 'Upcoming', 'none' => 'No next action', 'done' => 'Done'];

    /** @return Collection<string,int> */
    public function counts(string $timezone): Collection
    {
        return collect(array_keys(self::TABS))->mapWithKeys(fn ($tab) => [$tab => $tab === 'none' ? $this->withoutNextAction()->count() : $this->followUps($tab, $timezone)->count()]);
    }

    public function followUps(string $tab, string $timezone): Builder
    {
        $endOfToday = now($timezone)->endOfDay()->utc();
        $base = FollowUp::visible()->with(['lead.owner', 'owner']);

        return match ($tab) {
            'overdue' => $base->where('status', 'open')->where('due_at', '<', now())->orderBy('due_at'),
            'today' => $base->where('status', 'open')->where('due_at', '>=', now())->where('due_at', '<=', $endOfToday)->orderBy('due_at'),
            'upcoming' => $base->where('status', 'open')->where('due_at', '>', $endOfToday)->orderBy('due_at'),
            'done' => $base->where('status', 'done')->where('completed_at', '>=', now()->subDays(30))->orderByDesc('completed_at'),
            default => throw new \InvalidArgumentException("Unknown tab {$tab}"),
        };
    }

    /** Leads someone has made contact with, that are still being worked, and have no open follow-up. */
    public function withoutNextAction(): Builder
    {
        return Lead::visible()->with('owner')->whereNull('closed_at')
            ->whereNotNull('first_response_at')
            ->whereIn('status', [Lead::STATUS_SYNCED, Lead::STATUS_ROUTED, Lead::STATUS_RETRYING])
            ->whereDoesntHave('followUps', fn ($f) => $f->where('status', 'open'))
            ->orderByDesc('first_response_at');
    }
}
