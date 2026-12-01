<?php

namespace App\Http\Controllers;

use App\Services\Engage\EngageSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Response SLA (deadlines, business hours, escalation) and instant-reply settings. Only admins can change them. */
class EngageSettingsController extends Controller
{
    public function edit(EngageSettings $settings): View
    {
        return view('engage.settings', [
            'tiers' => ['hot', 'warm', 'cold'],
            'minutes' => collect(['hot', 'warm', 'cold'])->mapWithKeys(fn ($t) => [$t => $settings->slaMinutes($t)])->all(),
            'fast' => $settings->fastTrackMinutes(),
            'second' => $settings->secondLevelMinutes(),
            'manager' => $settings->managerEmail(),
            'hours' => $settings->businessHours(),
            'closed' => implode("\n", $settings->closedDates()),
            'autoReply' => $settings->autoReplyEnabled(),
            'brand' => $settings->brand(),
        ]);
    }

    public function update(Request $request, EngageSettings $settings): RedirectResponse
    {

        $data = $request->validate([
            'minutes_hot' => ['required', 'integer', 'min:1', 'max:1440'], 'minutes_warm' => ['required', 'integer', 'min:1', 'max:2880', 'gte:minutes_hot'],
            'minutes_cold' => ['required', 'integer', 'min:1', 'max:10080', 'gte:minutes_warm'], 'fast_track_minutes' => ['required', 'integer', 'min:1', 'max:240', 'lte:minutes_hot'],
            'second_level_minutes' => ['required', 'integer', 'min:1', 'max:1440'], 'manager_email' => ['required', 'email', 'max:190'],
            'hours_start' => ['required', 'date_format:H:i'], 'hours_end' => ['required', 'date_format:H:i', 'after:hours_start'],
            'hours_days' => ['nullable', 'array'], 'hours_days.*' => ['integer', 'between:1,7'],
            'hours_timezone' => ['required', 'timezone'], 'brand' => ['required', 'string', 'max:60'],
            'closed_dates' => ['nullable', 'string', 'max:4000'],
        ], [
            'hours_end.after' => 'The end of the working day must be after the start.',
            'minutes_warm.gte' => 'The warm deadline cannot be shorter than the hot one.',
            'minutes_cold.gte' => 'The cold deadline cannot be shorter than the warm one.',
            'fast_track_minutes.lte' => 'The fast-track deadline cannot be longer than the hot one.',
        ], [
            // what a person sees in an error is the name of the field they filled in, not the name of the setting
            'minutes_hot' => 'hot lead deadline (minutes)', 'minutes_warm' => 'warm lead deadline (minutes)', 'minutes_cold' => 'cold lead deadline (minutes)',
            'fast_track_minutes' => 'fast-track deadline (minutes)', 'second_level_minutes' => 'second deadline (minutes)', 'manager_email' => 'manager email address',
            'hours_start' => 'start of the working day', 'hours_end' => 'end of the working day', 'hours_timezone' => 'working hours time zone', 'brand' => 'name used in messages', 'closed_dates' => 'closed days',
        ]);

        if ($request->boolean('hours_enabled') && empty($data['hours_days'])) {
            return back()->withInput()->withErrors(['hours_days' => 'Pick at least one working day, or switch business hours off.']);
        }

        // Closed days: one date per line (commas and spaces also work), each as YYYY-MM-DD and a real calendar day.
        $closed = [];
        foreach (preg_split('/[\s,;]+/', trim((string) $request->input('closed_dates', '')), -1, PREG_SPLIT_NO_EMPTY) as $day) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return back()->withInput()->withErrors(['closed_dates' => "“{$day}” is not a date. Write each closed day as YYYY-MM-DD, for example 2026-12-25."]);
            }
            $closed[$day] = $day;
        }
        if (count($closed) > 120) {
            return back()->withInput()->withErrors(['closed_dates' => 'That is more than 120 closed days. Keep this list to the days that matter this year.']);
        }
        ksort($closed);

        $settings->save([
            'sla.minutes.hot' => $data['minutes_hot'], 'sla.minutes.warm' => $data['minutes_warm'], 'sla.minutes.cold' => $data['minutes_cold'],
            'sla.fast_track_minutes' => $data['fast_track_minutes'], 'sla.second_level_minutes' => $data['second_level_minutes'],
            'sla.manager_email' => $data['manager_email'],
            'sla.hours.enabled' => $request->boolean('hours_enabled') ? 1 : 0,
            'sla.hours.start' => $data['hours_start'], 'sla.hours.end' => $data['hours_end'],
            'sla.hours.days' => implode(',', $data['hours_days'] ?? []), 'sla.hours.timezone' => $data['hours_timezone'],
            'sla.closed_dates' => implode(',', $closed),
            'messaging.auto_reply' => $request->boolean('auto_reply') ? 1 : 0, 'messaging.brand' => $data['brand'],
        ]);

        return redirect()->route('engage.settings')->with('status', __('Response time settings saved. New leads use them straight away.'));
    }
}
