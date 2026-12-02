<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\EngageSettingsController;
use App\Services\Engage\EngageSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Reply deadlines, business hours and the instant reply. The field names are the same for reading and writing. */
class ResponseTimeController extends ApiController
{
    public function show(EngageSettings $settings): JsonResponse
    {
        return $this->one($this->current($settings));
    }

    /** Only the fields sent change. The rules are the web form's own: it is given the full form and its refusals are passed on. */
    public function update(Request $request, EngageSettings $settings, EngageSettingsController $web): JsonResponse
    {
        $request->validate(['hours_enabled' => ['sometimes', 'boolean'], 'auto_reply' => ['sometimes', 'boolean']]);
        $request->merge(array_diff_key($this->current($settings), $request->all()));

        session()->forget('errors');
        $errors = $web->update($request, $settings)->getSession()?->get('errors');
        if ($errors) {
            throw ValidationException::withMessages($errors->getBag('default')->getMessages());
        }

        return $this->show($settings);
    }

    private function current(EngageSettings $s): array
    {
        $hours = $s->businessHours();

        return [
            'minutes_hot' => $s->slaMinutes('hot'), 'minutes_warm' => $s->slaMinutes('warm'), 'minutes_cold' => $s->slaMinutes('cold'),
            'fast_track_minutes' => $s->fastTrackMinutes(), 'second_level_minutes' => $s->secondLevelMinutes(), 'manager_email' => $s->managerEmail(),
            'hours_enabled' => $hours['enabled'], 'hours_start' => $hours['start'], 'hours_end' => $hours['end'], 'hours_days' => $hours['days'], 'hours_timezone' => $hours['timezone'],
            'closed_dates' => implode("\n", $s->closedDates()), 'auto_reply' => $s->autoReplyEnabled(), 'brand' => $s->brand(),
        ];
    }
}
