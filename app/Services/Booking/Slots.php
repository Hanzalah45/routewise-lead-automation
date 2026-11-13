<?php

namespace App\Services\Booking;

use App\Models\Meeting;
use App\Services\Engage\EngageSettings;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/** The times a customer may pick: inside opening hours, not on closed days, far enough ahead, and not when every place is already taken. */
class Slots
{
    public function __construct(private readonly BookingSettings $settings, private readonly WorkspaceTime $time, private readonly EngageSettings $engage) {}

    /** @return array<string, list<Carbon>> local date (Y-m-d) => start moments (UTC), only days that have a free time */
    public function open(): array
    {
        $zone = $this->time->zone();
        $minutes = $this->settings->minutes();
        $hours = $this->settings->hours();
        $earliest = now()->addHours($this->settings->noticeHours());
        $closed = $this->engage->closedDates();
        $today = now($zone)->startOfDay();
        $last = $today->copy()->addDays($this->settings->daysAhead());

        $busy = Meeting::where('status', 'scheduled')->where('ends_at', '>', now())->where('starts_at', '<', $last->copy()->endOfDay()->utc())->get(['starts_at', 'ends_at']);

        $days = [];
        for ($day = $today->copy(); $day->lte($last); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $window = $hours[strtolower(substr($day->format('D'), 0, 3))] ?? null;
            if (! $window || in_array($key, $closed, true)) {
                continue;
            }
            [$open, $close] = $window;
            $start = Carbon::parse($key.' '.$open, $zone);
            $end = Carbon::parse($key.' '.$close, $zone);
            for ($t = $start->copy(); $t->copy()->addMinutes($minutes)->lte($end); $t->addMinutes($minutes)) {
                $utc = $t->copy()->utc();
                if ($utc->lt($earliest) || $this->full($busy, $utc, $utc->copy()->addMinutes($minutes))) {
                    continue;
                }
                $days[$key][] = $utc;
            }
        }

        return $days;
    }

    public function isOpen(Carbon $start): bool
    {
        foreach ($this->open() as $list) {
            foreach ($list as $s) {
                if ($s->equalTo($start)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function full($busy, Carbon $start, Carbon $end): bool
    {
        return $busy->filter(fn ($m) => $m->starts_at->lt($end) && $m->ends_at->gt($start))->count() >= $this->settings->capacity();
    }
}
