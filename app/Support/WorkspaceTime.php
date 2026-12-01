<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Times are stored in UTC and typed and shown in the time zone of the workspace. */
class WorkspaceTime
{
    public function __construct(private readonly CurrentWorkspace $workspace) {}

    public function zone(): string
    {
        return $this->workspace->get()?->timezone ?: 'UTC';
    }

    /** Turns what a person typed in the workspace's time zone ("2026-11-02T09:30") into a UTC moment. */
    public function parse(string $local): Carbon
    {
        return Carbon::parse($local, $this->zone())->utc();
    }

    public function show(?Carbon $moment, string $format = 'j M Y, H:i'): string
    {
        return $moment ? $moment->copy()->setTimezone($this->zone())->translatedFormat($format) : '';
    }

    /** The start of today in the workspace's time zone, as a UTC moment: "leads today" and daily limits reset at the workspace's own midnight. */
    public function startOfToday(): Carbon
    {
        return now($this->zone())->startOfDay()->utc();
    }

    /** The value for an <input type="datetime-local">. */
    public function input(Carbon $moment): string
    {
        return $moment->copy()->setTimezone($this->zone())->format('Y-m-d\TH:i');
    }
}
