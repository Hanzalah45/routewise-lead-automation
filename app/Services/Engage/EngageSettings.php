<?php

namespace App\Services\Engage;

use App\Models\Setting;

/** Admin-editable response SLA, business hours and auto-reply settings; the config file supplies the defaults. */
class EngageSettings
{
    public function slaMinutes(string $tier): int
    {
        return $this->int("sla.minutes.{$tier}", (int) config("routewise.sla.minutes.{$tier}", config('routewise.sla.minutes.cold')));
    }

    public function fastTrackMinutes(): int
    {
        return $this->int('sla.fast_track_minutes', (int) config('routewise.sla.fast_track_minutes'));
    }

    public function secondLevelMinutes(): int
    {
        return $this->int('sla.second_level_minutes', (int) config('routewise.sla.second_level_minutes'));
    }

    /** At the first missed deadline, move the lead to the next best owner (the default), or leave it with its owner and only alert. */
    public function reassignOnMiss(): bool
    {
        return (bool) ((int) (Setting::get('sla.reassign_on_miss') ?? 1));
    }

    public function managerEmail(): string
    {
        return (string) (Setting::get('sla.manager_email') ?: config('routewise.sla.manager_email'));
    }

    /** @return array{enabled:bool,start:string,end:string,days:list<int>,timezone:string} */
    public function businessHours(): array
    {
        $d = config('routewise.sla.business_hours');
        $days = Setting::get('sla.hours.days');

        return [
            'enabled' => (bool) ((int) (Setting::get('sla.hours.enabled') ?? (int) $d['enabled'])),
            'start' => (string) (Setting::get('sla.hours.start') ?: $d['start']),
            'end' => (string) (Setting::get('sla.hours.end') ?: $d['end']),
            'days' => $days === null ? $d['days'] : ($days === '' ? [] : array_values(array_map('intval', explode(',', $days)))),
            'timezone' => (string) (Setting::get('sla.hours.timezone') ?: (app(\App\Support\CurrentWorkspace::class)->get()?->timezone ?: ($d['timezone'] ?: config('app.timezone')))),
        ];
    }

    /** @return list<string> days (Y-m-d) the business is closed (holidays): no working minutes count on them, even on a working weekday */
    public function closedDates(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('sla.closed_dates')))));
    }

    public function autoReplyEnabled(): bool
    {
        return (bool) ((int) (Setting::get('messaging.auto_reply') ?? (int) config('routewise.messaging.auto_reply')));
    }

    public function brand(): string
    {
        return (string) (Setting::get('messaging.brand') ?: config('routewise.messaging.brand'));
    }

    /** @param  array<string,string|int|null>  $values  keys as stored, e.g. "sla.minutes.hot" */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::put($key, $value === null ? null : (string) $value);
        }
    }

    private function int(string $key, int $default): int
    {
        $v = Setting::get($key);

        return $v !== null && $v !== '' && ctype_digit((string) $v) ? (int) $v : $default;
    }
}
