<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Console\Command;

/** The only way to make or unmake a super admin: someone with access to the server runs this. No screen and no API can do it. */
class PlatformAdminCommand extends Command
{
    protected $signature = 'routewise:superadmin {email? : the account to change} {--revoke : take super admin away} {--list : show the super admins}';

    protected $description = 'Give or take away super admin (platform operator) access.';

    public function handle(): int
    {
        if ($this->option('list') || ! $this->argument('email')) {
            $rows = User::where('is_platform_admin', true)->orderBy('email')->get()->map(fn (User $u) => [$u->name, $u->email, $u->hasTwoFactor() ? 'on' : 'off'])->all();
            $rows ? $this->table(['Name', 'Email', 'Two-factor'], $rows) : $this->info('There are no super admins yet.');

            return self::SUCCESS;
        }

        $user = User::whereRaw('lower(email) = ?', [mb_strtolower((string) $this->argument('email'))])->first();
        if (! $user) {
            $this->error('No account has that email address. Ask the person to sign up first.');

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_platform_admin' => $grant])->save();
        if (! $grant) {
            ApiToken::where('user_id', $user->id)->whereNull('workspace_id')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
        $this->info($grant ? "{$user->email} is now a super admin: /superadmin" : "{$user->email} is no longer a super admin, and their super admin API tokens were revoked.");

        return self::SUCCESS;
    }
}
