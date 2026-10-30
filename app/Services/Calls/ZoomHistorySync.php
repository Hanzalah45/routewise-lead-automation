<?php

namespace App\Services\Calls;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Pulls the account's call history from Zoom so calls whose webhook was missed or arrived before the connection existed are still recorded.
 * It reads from the time of the last successful run (or a window you give it), with a day of overlap because the rows are applied idempotently.
 * Built from Zoom's documentation; exercised only against faked responses.
 */
class ZoomHistorySync
{
    public const FIRST_WINDOW_DAYS = 7;
    public const MAX_WINDOW_DAYS = 30;

    public function __construct(private readonly ZoomApi $api, private readonly ZoomEventProcessor $processor) {}

    /** @return array{read:int, applied:int, from:string, to:string} */
    public function run(?int $days = null): array
    {
        $to = Carbon::now('UTC');
        $last = Setting::get('zoom.last_sync_at');
        $from = $days !== null ? $to->copy()->subDays(min($days, self::MAX_WINDOW_DAYS)) : ($last ? Carbon::parse($last)->subDay() : $to->copy()->subDays(self::FIRST_WINDOW_DAYS));

        $read = $applied = 0;
        foreach ($this->api->callHistory($from, $to) as $row) {
            $read++;
            $applied += $this->processor->ingestHistoryRow($row) ? 1 : 0;
        }
        Setting::put('zoom.last_sync_at', $to->toIso8601String());

        return ['read' => $read, 'applied' => $applied, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }
}
