<?php

namespace App\Services\Engage;

use Illuminate\Support\Carbon;

/**
 * Turns "respond within N minutes" into a deadline. Around the clock by default; with business hours switched on, only
 * minutes inside the working window (on working days, in the configured time zone) count, so a lead arriving at 18:30
 * on Friday is due 5 minutes after 09:00 on Monday.
 */
class SlaClock
{
    public function __construct(private readonly EngageSettings $settings) {}

    public function dueAt(Carbon $from, int $minutes): Carbon
    {
        $hours = $this->settings->businessHours();
        if (! $hours['enabled'] || $hours['days'] === []) {
            return $from->copy()->addMinutes($minutes);
        }

        $tz = $hours['timezone'];
        $cursor = $from->copy()->setTimezone($tz);
        $remaining = max(0, $minutes);
        $closed = $this->settings->closedDates();

        for ($guard = 0; $guard < 400; $guard++) {   // far enough to cross the longest allowed list of closed days (120) with weekends to spare
            [$open, $close] = [$this->at($cursor, $hours['start']), $this->at($cursor, $hours['end'])];
            $working = in_array($cursor->dayOfWeekIso, $hours['days'], true) && $close->greaterThan($open) && ! in_array($cursor->format('Y-m-d'), $closed, true);

            if ($working && $cursor->lessThan($open)) {
                $cursor = $open->copy();
            }
            if ($working && $cursor->lessThan($close)) {
                $room = (int) floor($cursor->diffInSeconds($close, true) / 60);
                if ($remaining <= $room) {
                    return $cursor->copy()->addMinutes($remaining)->setTimezone($from->getTimezone());
                }
                $remaining -= $room;
            }
            $cursor = $cursor->copy()->addDay()->startOfDay();
        }

        return $from->copy()->addMinutes($minutes);   // misconfigured window: fall back to the plain clock
    }

    private function at(Carbon $day, string $hhmm): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => 0]);

        return $day->copy()->setTime($h, $m, 0);
    }
}
