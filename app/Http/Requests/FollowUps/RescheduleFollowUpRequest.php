<?php

namespace App\Http\Requests\FollowUps;

/** Moving a follow-up uses the same rules as planning one, but its errors belong to the "Move" box, not to the planning form below it. */
class RescheduleFollowUpRequest extends ScheduleFollowUpRequest
{
    protected $errorBag = 'move';
}
