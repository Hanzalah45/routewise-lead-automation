<?php

namespace App\Http\Requests\Meetings;

use App\Models\Meeting;
use App\Support\WorkspaceTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Plans a meeting, or moves one (then title, location and notes are not sent). The start is typed in the workspace's time zone. */
class MeetingRequest extends FormRequest
{
    public function rules(): array
    {
        $moving = (bool) $this->route('meeting');

        return [
            'title' => [$moving ? 'prohibited' : 'required', 'string', 'max:150'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'before:2037-12-31'],
            'minutes' => ['required', 'integer', Rule::in(Meeting::MINUTES)],
            'location' => [$moving ? 'prohibited' : 'nullable', 'string', 'max:190'],
            'notes' => [$moving ? 'prohibited' : 'nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:300'],
            'overlap' => ['nullable', 'boolean'],
        ];
    }

    public function startsAt(): Carbon
    {
        return app(WorkspaceTime::class)->parse((string) $this->input('starts_at'));
    }
}
