<?php

namespace App\Support;

use App\Models\Workspace;

/** Which roles a person may hand out: never above their own. */
final class Roles
{
    /**
     * The name a person reads for a built-in role. The top role is shown as "Account owner" so it is never mistaken for a "lead owner",
     * the person a lead is given to (Settings, Lead owners). The stored value stays "owner".
     */
    public static function label(?string $role): string
    {
        return match ($role) {
            'owner' => 'Account owner',
            null, '' => '',
            default => ucfirst($role),
        };
    }

    /** @return list<string> */
    public static function assignableBy(int $rank): array
    {
        return array_values(array_filter(Workspace::ROLES, fn (string $role) => Workspace::ROLE_RANK[$role] <= $rank));
    }
}
