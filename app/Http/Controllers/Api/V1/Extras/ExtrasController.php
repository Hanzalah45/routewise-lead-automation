<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Api\V1\ApiController;
use Closure;

/** Several rules live in the screens' own controllers, so those are called and what they would show on the page becomes the API answer. */
abstract class ExtrasController extends ApiController
{
    /** Runs a screen action. A refusal becomes an API error; otherwise the screen's confirmation is returned. */
    protected function screen(Closure $call): string
    {
        session()->forget(['error', 'errors', 'status']);
        $call();
        if ($message = session()->pull('error')) {
            throw RuleViolation::because($message);
        }
        if ($errors = session()->pull('errors')) {
            throw RuleViolation::because($errors->first());
        }

        return (string) session()->pull('status');
    }
}
