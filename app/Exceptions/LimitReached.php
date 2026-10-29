<?php

namespace App\Exceptions;

/** The workspace's plan does not allow adding more of something. Renders like any rule violation: a message, never a silent failure. */
class LimitReached extends RuleViolation
{
    public static function for(string $key, int $limit, string $what): self
    {
        $e = new self("Your plan allows {$limit} {$what}, and you have reached that limit. See Billing for your plan and usage.");
        $e->limitKey = $key;

        return $e;
    }

    public ?string $limitKey = null;
}
