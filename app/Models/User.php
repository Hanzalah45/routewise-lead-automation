<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Support\CurrentWorkspace;

/**
 * A person with a login. Accounts are global; what a person may do is decided per workspace by their membership role
 * (owner, admin, manager, member, viewer). current_workspace_id and email verification are never mass-assignable.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_platform_admin' => 'boolean',
        ];
    }

    /** A second step is asked at sign-in only once the person has proved their authenticator app works (enrolment confirmed). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceUser::class);
    }

    /** The workspace this person is working in: the one they chose if they still belong to it, else their first active one. */
    public function currentWorkspace(): ?Workspace
    {
        $memberships = $this->memberships()->where('status', 'active')->whereHas('workspace', fn ($q) => $q->where('status', 'active'))->with('workspace')->orderBy('id')->get();
        $chosen = $memberships->firstWhere('workspace_id', $this->current_workspace_id) ?? $memberships->first();

        return $chosen?->workspace;
    }

    /** Role in a workspace (default: the one being acted for); null when not an active member. */
    public function roleIn(?Workspace $workspace = null): ?string
    {
        $workspace ??= app(CurrentWorkspace::class)->get();
        if (! $workspace) {
            return null;
        }

        return $this->memberships()->where('workspace_id', $workspace->id)->where('status', 'active')->value('role');
    }

    public function rank(?Workspace $workspace = null): int
    {
        return Workspace::ROLE_RANK[$this->roleIn($workspace)] ?? 0;
    }

    /** Owner or admin: can change settings, owners, rules, sources and members. */
    public function isAdmin(?Workspace $workspace = null): bool
    {
        return $this->rank($workspace) >= Workspace::ROLE_RANK['admin'];
    }

    /** Member or above: can work leads (contact, reassign, retry). Viewers are read-only. */
    public function canAct(): bool
    {
        return $this->rank() >= Workspace::ROLE_RANK['member'];
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }
}
