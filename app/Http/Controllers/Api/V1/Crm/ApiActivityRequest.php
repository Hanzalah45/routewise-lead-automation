<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Requests\Crm\ActivityRequest;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/** The screen's rules. A due time with a zone is turned into the workspace's own time, which is how a time without one is read. */
class ApiActivityRequest extends ActivityRequest
{
    protected function prepareForValidation(): void
    {
        $due = $this->input('due_at');
        if (is_string($due) && preg_match('/\d{2}:\d{2}.*(Z|[+-]\d{2}:?\d{2})$/', $due)) {
            $this->merge(['due_at' => rescue(fn () => Carbon::parse($due)->setTimezone(app(WorkspaceTime::class)->zone())->format('Y-m-d\TH:i:s'), $due, false)]);
        }
    }
}
