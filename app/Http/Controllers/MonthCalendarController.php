<?php

namespace App\Http\Controllers;

use App\Models\FollowUp;
use App\Models\Meeting;
use App\Support\WorkspaceTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * A month grid of meetings and planned follow-ups, in the workspace's time zone. Read only: it shows what the lists already hold (a person sees only
 * what belongs to leads they may open), so nothing here can change anything. Weeks start on Monday.
 */
class MonthCalendarController extends Controller
{
    public const MAX_ITEMS = 1500;

    public function __invoke(Request $request, WorkspaceTime $time): View
    {
        $zone = $time->zone();
        $today = Carbon::now($zone)->startOfDay();
        $month = $this->parseMonth($request->query('month'), $zone) ?? $today->copy()->startOfMonth();
        $first = $month->copy()->startOfMonth();
        $gridStart = $first->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $first->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $meetings = Meeting::visible()->with('lead:id,uuid,first_name,last_name')->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$gridStart->copy()->utc(), $gridEnd->copy()->utc()])->orderBy('starts_at')->limit(self::MAX_ITEMS)->get();
        $followUps = FollowUp::visible()->with('lead:id,uuid,first_name,last_name')->where('status', 'open')
            ->whereBetween('due_at', [$gridStart->copy()->utc(), $gridEnd->copy()->utc()])->orderBy('due_at')->limit(self::MAX_ITEMS)->get();

        // One list of plain items per local day.
        $days = [];
        foreach ($meetings as $m) {
            $at = $m->starts_at->copy()->setTimezone($zone);
            $days[$at->toDateString()][] = ['at' => $at, 'kind' => 'meeting', 'title' => $m->title, 'who' => $m->lead?->fullName(), 'url' => $m->lead ? route('leads.focus', $m->lead->uuid) : null];
        }
        foreach ($followUps as $f) {
            $at = $f->due_at->copy()->setTimezone($zone);
            $days[$at->toDateString()][] = ['at' => $at, 'kind' => 'follow-up', 'title' => FollowUp::KINDS[$f->kind] ?? 'Follow-up', 'who' => $f->lead?->fullName(), 'url' => $f->lead ? route('leads.focus', $f->lead->uuid) : null, 'late' => $f->due_at->isPast()];
        }
        foreach ($days as &$items) {
            usort($items, fn ($a, $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());
        }
        unset($items);

        $selected = $this->parseDay($request->query('day'), $zone);
        $selected = $selected && $selected->betweenIncluded($gridStart, $gridEnd) ? $selected : ($today->betweenIncluded($first, $first->copy()->endOfMonth()) ? $today : $first);

        return view('calendar.month', [
            'zone' => $zone, 'month' => $first, 'gridStart' => $gridStart, 'gridEnd' => $gridEnd, 'today' => $today, 'days' => $days, 'selected' => $selected,
            'prev' => $first->copy()->subMonthNoOverflow()->format('Y-m'), 'next' => $first->copy()->addMonthNoOverflow()->format('Y-m'),
            'capped' => $meetings->count() >= self::MAX_ITEMS || $followUps->count() >= self::MAX_ITEMS,
        ]);
    }

    private function parseMonth(mixed $value, string $zone): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return null;
        }
        $year = (int) substr($value, 0, 4);

        return $year >= 2000 && $year <= 2100 ? Carbon::createFromFormat('Y-m-d', $value.'-01', $zone)->startOfDay() : null;
    }

    private function parseDay(mixed $value, string $zone): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value, $zone)->startOfDay();
    }
}
