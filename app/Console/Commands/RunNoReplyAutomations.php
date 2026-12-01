<?php

namespace App\Console\Commands;

use App\Models\Automation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Workspace;
use App\Services\Automation\AutomationRunner;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hourly: for every workspace with an enabled "no reply" automation, finds the leads whose last message is one we sent, at least as long ago as the
 * shortest waiting time among those automations, and hands each to the automation runner. The runner checks each automation's own hours and runs
 * it once per message we sent, so a lead is never handled twice for the same silence.
 */
class RunNoReplyAutomations extends Command
{
    protected $signature = 'automations:no-reply';

    protected $description = 'Run the "customer has not replied for N hours" automations.';

    private const MAX_PER_RUN = 500;

    public function handle(CurrentWorkspace $current, AutomationRunner $runner): int
    {
        $handled = 0;
        Workspace::query()->where('status', 'active')->whereHas('memberships')->each(function (Workspace $workspace) use ($current, $runner, &$handled) {
            if ($workspace->isReadOnly()) {
                return;
            }
            $current->runAs($workspace, function () use ($runner, $workspace, &$handled) {
                $hours = Automation::where('enabled', true)->where('trigger', 'lead.no_reply')->get()
                    ->flatMap(fn (Automation $a) => collect($a->conditions ?? [])->where('field', 'hours_waiting')->where('op', 'gte')->pluck('value'))
                    ->filter(fn ($v) => is_numeric($v) && $v >= 1);
                if ($hours->isEmpty()) {
                    return;
                }
                $lastPerLead = DB::table('messages')->where('workspace_id', $workspace->id)->selectRaw('MAX(id) as id')->groupBy('lead_id');
                $silent = Message::whereIn('id', $lastPerLead)->where('direction', 'out')->where('created_at', '<=', now()->subHours((int) $hours->min()))
                    ->with('lead')->orderBy('id')->limit(self::MAX_PER_RUN)->get();

                foreach ($silent as $message) {
                    $lead = $message->lead;
                    if (! $lead || $lead->closed_at !== null || $lead->erased_at !== null || $lead->consent === false
                        || in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true)) {
                        continue;
                    }
                    $runner->dispatch('lead.no_reply', $lead, "lead:{$lead->id}:no_reply:{$message->id}");
                    $handled++;
                }
            });
        });
        $this->info(now()->format('H:i:s')." {$handled} silent lead(s) checked.");

        return self::SUCCESS;
    }
}
