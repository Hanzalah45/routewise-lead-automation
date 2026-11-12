<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;

/**
 * The few permissions a workspace can tighten: the lowest role that may export records, and the lowest role that may review calls and place
 * unmatched messages. Anyone below that role is refused by the Gate, whichever screen they use. Both default to manager. Nothing here can
 * lower a permission below manager, and viewers and members can never be given these, so an admin cannot hand them out by mistake.
 */
class Permissions
{
    public const KEYS = ['export' => 'Export records (CSV)', 'review' => 'Review calls and place unmatched messages'];
    public const ROLES = ['manager' => 'Managers, admins and owners', 'admin' => 'Admins and owners only', 'owner' => 'Owners only'];

    public static function minRole(string $key): string
    {
        $stored = Setting::get("perm.{$key}_min_role");

        return array_key_exists((string) $stored, self::ROLES) ? $stored : 'manager';
    }

    public static function save(string $key, string $role): void
    {
        abort_unless(array_key_exists($key, self::KEYS) && array_key_exists($role, self::ROLES), 422);
        Setting::put("perm.{$key}_min_role", $role);
    }

    public static function allows(User $user, string $key): bool
    {
        // A person with a custom role gets exactly what that role's switch says, in either direction.
        $custom = Access::customRole($user);
        if ($custom && array_key_exists($key, self::KEYS)) {
            return (bool) $custom->{"can_{$key}"};
        }

        return $user->rank() >= Workspace::ROLE_RANK[self::minRole($key)];
    }
}
