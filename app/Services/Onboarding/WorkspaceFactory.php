<?php

namespace App\Services\Onboarding;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Database\Seeders\ScoringRuleSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Creates a customer workspace the way signup does: the person becomes its owner, scoring rules are seeded, a free trial starts,
 * and, if asked, clearly labelled sample data is loaded.
 */
class WorkspaceFactory
{
    public const MAX_PER_USER = 5;

    public function __construct(private readonly CurrentWorkspace $current, private readonly SampleData $sample) {}

    /** @param  array<string,mixed>  $attributes  name, country, timezone, locale, business_type, team_size, primary_use_case */
    /** One free trial per person: another workspace of theirs on a trial shares its end date, so a new workspace is not a new trial. */
    private function trialEnd(User $owner, int $trialDays): \Illuminate\Support\Carbon
    {
        $existing = Workspace::where('plan', 'trial')->whereNotNull('trial_ends_at')
            ->whereIn('id', $owner->memberships()->where('role', 'owner')->where('status', 'active')->pluck('workspace_id'))
            ->min('trial_ends_at');

        return $existing ? \Illuminate\Support\Carbon::parse($existing) : now()->addDays($trialDays);
    }

    public function create(User $owner, array $attributes, bool $withSampleData = false): Workspace
    {
        $owned = $owner->memberships()->where('role', 'owner')->where('status', 'active')->count();
        if ($owned >= self::MAX_PER_USER) {
            throw RuleViolation::because(__('You already own the maximum number of workspaces (:max_per_user).', ['max_per_user' => self::MAX_PER_USER]));
        }

        return DB::transaction(function () use ($owner, $attributes, $withSampleData) {
            $trialDays = (int) config('routewise.trial_days');

            $workspace = new Workspace($attributes);
            $workspace->forceFill(['plan' => 'trial', 'status' => 'active', 'trial_ends_at' => $this->trialEnd($owner, $trialDays)])->save();
            $workspace->addMember($owner, 'owner');
            $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

            $this->current->runAs($workspace, function () use ($owner, $workspace, $withSampleData, $trialDays) {
                (new ScoringRuleSeeder())->run();
                if (ServiceBusinessProfile::appliesTo($workspace->business_type)) {
                    app(ServiceBusinessProfile::class)->apply();   // clinics, salons and trades are not scored like company sales, and every enquiry gets a short deadline
                }
                \App\Models\Setting::put(\App\Support\RecordVisibility::SCOPE_KEY, 'own');   // a new workspace starts with members seeing their own leads
                \App\Models\Setting::put(\App\Support\RecordVisibility::REASSIGN_KEY, '0');
                \App\Models\Setting::put('messaging.auto_reply', '0');   // nothing is sent to a customer's leads until an admin has connected a provider and switched it on
                // The person who signs up is the first owner of leads, the backup owner when no rule fits, and the address that is told when a
                // deadline is missed. Without this a new workspace is one where the first real lead lands with nobody and no alert reaches anyone.
                $me = \App\Models\Owner::create(['name' => $owner->name, 'email' => $owner->email, 'user_id' => $owner->id, 'capacity_per_day' => 20, 'active' => true]);
                \App\Models\Setting::put('routing.fallback_owner_id', (string) $me->id);
                \App\Models\Setting::put('sla.manager_email', $owner->email);
                AuditLog::record('workspace.created', $owner, $workspace, ['trial_days' => $trialDays], $workspace);
                if ($withSampleData) {
                    $this->sample->load();
                }
            });

            return $workspace;
        });
    }
}
