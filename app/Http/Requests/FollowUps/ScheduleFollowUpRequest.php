<?php

namespace App\Http\Requests\FollowUps;

use App\Models\FollowUp;
use App\Support\WorkspaceTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Schedules a follow-up, or moves one (then "kind" is not sent). The time is typed in the workspace's time zone and must be in the future. */
class ScheduleFollowUpRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'kind' => [$this->route('followUp') ? 'prohibited' : 'required', Rule::in(array_keys(FollowUp::KINDS))],
            'due_at' => ['required', 'date_format:Y-m-d\TH:i', 'before:2037-12-31'],
            'note' => ['nullable', 'string', 'max:300'],
            'reason' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (! $v->errors()->has('due_at') && $this->dueAt()->lt(now()->subMinute())) {
                $v->errors()->add('due_at', 'Choose a time in the future.');
            }
        });
    }

    public function dueAt(): Carbon
    {
        return app(WorkspaceTime::class)->parse((string) $this->input('due_at'));
    }
}
