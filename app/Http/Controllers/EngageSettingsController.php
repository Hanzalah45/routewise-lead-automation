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
        ], [
            'hours_end.after' => 'The end of the working day must be after the start.',
            'minutes_warm.gte' => 'The warm deadline cannot be shorter than the hot one.',
            'minutes_cold.gte' => 'The cold deadline cannot be shorter than the warm one.',
            'fast_track_minutes.lte' => 'The fast-track deadline cannot be longer than the hot one.',
        ]);

        if ($request->boolean('hours_enabled') && empty($data['hours_days'])) {
            return back()->withInput()->withErrors(['hours_days' => 'Pick at least one working day, or switch business hours off.']);
        }

        $settings->save([
            'sla.minutes.hot' => $data['minutes_hot'], 'sla.minutes.warm' => $data['minutes_warm'], 'sla.minutes.cold' => $data['minutes_cold'],
            'sla.fast_track_minutes' => $data['fast_track_minutes'], 'sla.second_level_minutes' => $data['second_level_minutes'],
            'sla.manager_email' => $data['manager_email'],
            'sla.hours.enabled' => $request->boolean('hours_enabled') ? 1 : 0,
            'sla.hours.start' => $data['hours_start'], 'sla.hours.end' => $data['hours_end'],
            'sla.hours.days' => implode(',', $data['hours_days'] ?? []), 'sla.hours.timezone' => $data['hours_timezone'],
            'messaging.auto_reply' => $request->boolean('auto_reply') ? 1 : 0, 'messaging.brand' => $data['brand'],
        ]);

        return redirect()->route('engage.settings')->with('status', 'Response time settings saved. New leads use them straight away.');
    }
}
