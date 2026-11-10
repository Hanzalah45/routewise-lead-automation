<?php

namespace App\Http\Requests\Meetings;

/** Moving a meeting uses the same rules as planning one, but its errors belong to the "Move" box, not to the planning form below it. */
class RescheduleMeetingRequest extends MeetingRequest
{
    protected $errorBag = 'move';
}
