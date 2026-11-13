<?php

namespace App\Services\Booking;

use App\Models\Meeting;
use App\Models\Setting;

/** The workspace's booking page rules, stored as workspace settings. Off until an admin turns it on. */
class BookingSettings
{
    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];
    public const DEFAULT_HOURS = ['mon' => ['09:00', '17:00'], 'tue' => ['09:00', '17:00'], 'wed' => ['09:00', '17:00'], 'thu' => ['09:00', '17:00'], 'fri' => ['09:00', '17:00'], 'sat' => null, 'sun' => null];
    public const NOTICE_HOURS = [1, 2, 4, 12, 24, 48];
    public const DAYS_AHEAD = [7, 14, 21, 30, 60];
    public const MAX_CAPACITY = 10;

    public function enabled(): bool
    {
        return (bool) Setting::get('booking.enabled');
    }

    public function title(): string
    {
        return filled($v = Setting::get('booking.title')) ? $v : 'Free visit';
    }

    public function intro(): string
    {
        return (string) Setting::get('booking.intro');
    }

    public function where(): string
    {
        return (string) Setting::get('booking.where');
    }

    public function minutes(): int
    {
        $m = (int) Setting::get('booking.minutes');

        return in_array($m, Meeting::MINUTES, true) ? $m : 30;
    }

    public function noticeHours(): int
    {
        $n = (int) Setting::get('booking.notice_hours');

        return in_array($n, self::NOTICE_HOURS, true) ? $n : 4;
    }

    public function daysAhead(): int
    {
        $n = (int) Setting::get('booking.days_ahead');

        return in_array($n, self::DAYS_AHEAD, true) ? $n : 14;
    }

    /** How many meetings may run at the same moment: one per person who takes visits. */
    public function capacity(): int
    {
        return min(self::MAX_CAPACITY, max(1, (int) (Setting::get('booking.capacity') ?: 1)));
    }

    /** @return array<string, array{0:string,1:string}|null> day key => [open, close] in the workspace's time zone, or null when closed */
    public function hours(): array
    {
        $raw = Setting::get('booking.hours');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return self::DEFAULT_HOURS;
        }
        $out = [];
        foreach (array_keys(self::DAYS) as $d) {
            $v = $decoded[$d] ?? null;
            $out[$d] = is_array($v) && count($v) === 2 && self::validTime((string) $v[0]) && self::validTime((string) $v[1]) && $v[0] < $v[1] ? [(string) $v[0], (string) $v[1]] : null;
        }

        return $out;
    }

    public static function validTime(string $t): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
    }

    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::put('booking.'.$key, $value);
        }
    }
}
