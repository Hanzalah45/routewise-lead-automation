<?php

namespace App\Actions\Crm;

use App\Models\Activity;

class ToggleTask
{
    public function handle(Activity $activity): Activity
    {
        abort_unless($activity->isTask(), 404);
        $activity->update(['completed_at' => $activity->completed_at ? null : now()]);

        return $activity;
    }
}
