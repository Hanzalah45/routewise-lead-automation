<?php

namespace App\Models;

use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who did what, and when, for security-relevant actions. Rows with a workspace are only visible inside it; rows without one
 * (a failed sign-in for an unknown account, for example) are visible to nobody in the UI.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('workspace', function (Builder $b) {
            $id = app(CurrentWorkspace::class)->id();
            $id === null ? $b->whereRaw('1 = 0') : $b->where('audit_logs.workspace_id', $id);
        });
    }

    /** @param  array<string,mixed>  $meta  never put secrets, tokens or passwords in here */
    /** The few actions whose key does not read well as a sentence; every other key is turned into one ("crm.deal_created" becomes "CRM deal created"). */
    private const LABELS = [
        'auth.login' => 'Signed in', 'auth.registered' => 'Created an account', 'auth.email_verified' => 'Verified their email', 'auth.password_changed' => 'Changed their password',
        'auth.password_reset' => 'Reset their password', 'auth.two_factor_enabled' => 'Turned on two-step sign-in', 'auth.two_factor_disabled' => 'Turned off two-step sign-in',
        'auth.two_factor_locked' => 'Locked out after wrong two-step codes', 'auth.two_factor_recovery_used' => 'Used a recovery code', 'auth.two_factor_codes_regenerated' => 'Made new recovery codes',
        'account.data_exported' => 'Downloaded their own data', 'account.name_changed' => 'Changed their name',
        'leads.exported' => 'Exported leads', 'leads.imported' => 'Imported leads', 'leads.import_started' => 'Started a lead import',
        'crm.contacts_exported' => 'Exported contacts', 'crm.contacts_imported' => 'Imported contacts',
        'member.invited' => 'Invited a person', 'member.left' => 'Left the workspace', 'member.removed' => 'Removed a member', 'member.role_changed' => 'Changed a role',
        'owner.handed_over' => 'Handed over an owner\'s leads', 'owner.paused_on_removal' => 'Paused an owner because their login was removed',
        'billing.plan_expired' => 'Plan ended', 'billing.plan_granted' => 'Plan granted',
        'privacy.exported' => "Downloaded a person's data", 'privacy.erased' => "Erased a person's data", 'privacy.retention_erased' => 'Erased old closed leads (retention rule)',
        'trash.restored' => 'Brought something back from the trash', 'trash.purged' => 'Removed something from the trash for good',
        'platform.workspace_suspended' => 'Workspace suspended by the platform', 'platform.workspace_activated' => 'Workspace reactivated by the platform',
    ];

    public static function label(string $action): string
    {
        if (isset(self::LABELS[$action])) {
            return self::LABELS[$action];
        }
        $text = str_replace(['.', '_'], ' ', $action);
        $text = preg_replace('/^crm /', 'CRM ', $text);

        return ucfirst((string) $text);
    }

    public static function record(string $action, ?User $user = null, ?Model $subject = null, array $meta = [], ?Workspace $workspace = null): self
    {
        $workspace ??= app(CurrentWorkspace::class)->get();

        return static::create([
            'workspace_id' => $workspace?->id, 'user_id' => $user?->id ?? auth()->id(), 'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null, 'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null, 'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
