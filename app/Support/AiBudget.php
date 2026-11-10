<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/** A daily ceiling per workspace on paid AI calls started by a click, so one workspace cannot run up the operator's bill. */
final class AiBudget
{
    public const DAILY = 200;

    /** @throws \RuntimeException when the workspace used up today's calls */
    public static function spend(string $what): void
    {
        $key = 'ai-budget:'.$what.':'.(app(CurrentWorkspace::class)->id() ?? 0);
        if (RateLimiter::tooManyAttempts($key, self::DAILY)) {
            throw new \RuntimeException('This workspace reached today\'s limit of '.self::DAILY.' AI '.$what.'. Try again tomorrow.');
        }
        RateLimiter::hit($key, 86400);
    }
}
