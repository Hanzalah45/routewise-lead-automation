<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A customer's account. Everything they own (leads, owners, sources, rules, settings) hangs off it. */
class Workspace extends Model
{
    protected $guarded = ['id', 'uuid', 'plan', 'status', 'is_demo', 'trial_ends_at'];

    public const ROLES = ['owner', 'admin', 'manager', 'member', 'viewer'];
    public const ROLE_RANK = ['viewer' => 1, 'member' => 2, 'manager' => 3, 'admin' => 4, 'owner' => 5];
    public const BUSINESS_TYPES = ['home_services' => 'Home services (repairs, cleaning, trades)', 'healthcare' => 'Clinic or healthcare', 'beauty' => 'Salon, spa or wellness', 'real_estate' => 'Real estate', 'services' => 'Professional services', 'agency' => 'Agency', 'saas' => 'Software / SaaS', 'ecommerce' => 'Retail / e-commerce', 'education' => 'Education', 'other' => 'Other'];
    public const TEAM_SIZES = ['1' => 'Just me', '2-5' => '2 to 5', '6-20' => '6 to 20', '21-100' => '21 to 100', '100+' => 'More than 100'];
    public const USE_CASES = ['lead_routing' => 'Answer every enquiry on time', 'crm_sync' => 'Keep my CRM in sync', 'whatsapp' => 'Handle WhatsApp leads', 'agency' => 'Manage leads for clients', 'other' => 'Something else'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'ended_at' => 'datetime', 'deletion_warned_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $workspace) {
            $workspace->uuid ??= (string) Str::uuid();
            $workspace->slug ??= static::uniqueSlug($workspace->name);
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')->withPivot('role', 'status')->wherePivot('status', 'active');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isTrialing(): bool
    {
        return $this->plan === 'trial' && $this->trial_ends_at !== null;
    }

    public function trialDaysLeft(): ?int
    {
        return $this->isTrialing() ? max(0, (int) ceil(now()->floatDiffInDays($this->trial_ends_at, false))) : null;
    }

    public function trialExpired(): bool
    {
        return $this->isTrialing() && $this->trial_ends_at->isPast();
    }

    /** True when nothing may be changed: the free trial has ended, or a paid period ran out. Everything stays visible. */
    public function isReadOnly(): bool
    {
        return $this->trialExpired() || (bool) (config("plans.plans.{$this->plan}.read_only") ?? false);
    }

    public function subscription(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** Adds a user (or re-activates a revoked membership). */
    public function addMember(User $user, string $role, ?User $invitedBy = null): WorkspaceUser
    {
        abort_unless(in_array($role, self::ROLES, true), 422, 'Unknown role.');

        return $this->memberships()->updateOrCreate(['user_id' => $user->id], ['role' => $role, 'custom_role_id' => null, 'status' => 'active', 'invited_by' => $invitedBy?->id]);   // a person who comes back never keeps an old custom role
    }

    public function membershipOf(User $user): ?WorkspaceUser
    {
        return $this->memberships()->where('user_id', $user->id)->where('status', 'active')->first();
    }

    public function activeOwnerCount(): int
    {
        return $this->memberships()->where('role', 'owner')->where('status', 'active')->count();
    }

    /**
     * Runs a change that may remove an owner one at a time per workspace. Two owners who leave or demote each other in the same moment
     * would each see "another owner exists" and both go; under this lock the second one sees the truth.
     */
    public function withOwnerLock(callable $work): mixed
    {
        try {
            return \Illuminate\Support\Facades\Cache::lock('owners:'.$this->id, 10)->block(6, $work);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw \App\Exceptions\RuleViolation::because(__('Several team changes are being made at once. Please try again in a moment.'));
        }
    }
}
