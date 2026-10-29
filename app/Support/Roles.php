<?php

namespace App\Support;

use App\Models\Workspace;

/** Which roles a person may hand out: never above their own. */
final class Roles
{
    /** @return list<string> */
    public static function assignableBy(int $rank): array
    {
        return array_values(array_filter(Workspace::ROLES, fn (string $role) => Workspace::ROLE_RANK[$role] <= $rank));
    }
}
