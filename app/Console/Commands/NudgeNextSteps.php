<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\Workspace;
use App\Queries\NoNextStep;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;
use Illuminate\Console\Command;

class NudgeNextSteps extends Command
{
    protected $signature = 'leads:next-steps {--force : send now whatever the hour}';

    protected $description = 'Every morning (workspace time) email each lead owner the leads they made contact with but have no next step for. One email a day, only when there is something to say.';

    public function handle(CurrentWorkspace $current): int
    {
        $sent = 0;
        Workspace::query()->where('status', 'active')->whereHas('memberships')->each(function (Workspace $workspace) use ($current, &$sent) {
            if ($workspace->isReadOnly()) {
                return;
            }
            $current->runAs($workspace, function () use (&$sent) {
                $local = now(app(WorkspaceTime::class)->zone());
                if (! $this->option('force') && ! ($local->hour >= 8 && $local->hour < 12)) {
                    return;
                }
                $dayStart = $local->copy()->startOfDay()->setTimezone(config('app.timezone'));

                Owner::where('active', true)->whereNotNull('email')->get()->each(function (Owner $owner) use ($dayStart, &$sent) {
                    if ($owner->away_until && $owner->away_until->isFuture()) {
                        return;
                    }
                    $query = NoNextStep::apply(Lead::where('owner_id', $owner->id)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD]));
                    $total = (int) (clone $query)->count();
                    if ($total === 0) {
                        return;
                    }
                    $subject = 'Leads with no next step: '.$total;
                    if (OutboxMessage::where('channel', 'email')->where('recipient', $owner->email)->where('subject', 'like', 'Leads with no next step:%')->where('created_at', '>=', $dayStart)->exists()) {
                        return;
                    }
                    $lines = (clone $query)->orderBy('first_response_at')->limit(10)->get()->map(fn (Lead $l) => '- '.$l->fullName().' (contacted '.$l->first_response_at->diffForHumans().'): '.route('leads.focus', $l))->all();
                    OutboxMessage::create(['channel' => 'email', 'kind' => 'nudge', 'recipient' => $owner->email, 'subject' => $subject, 'created_at' => now(),
                        'body' => "You made first contact with {$total} lead".($total === 1 ? '' : 's')." that ".($total === 1 ? 'has' : 'have')." no next step. Without one, a customer can quietly be forgotten.\n\n".implode("\n", $lines).($total > 10 ? "\n...and ".($total - 10).' more.' : '')."\n\nOpen each lead and plan a follow-up, or close it if it is finished.\nAll of them: ".route('followups.index', ['tab' => 'none'])]);
                    $sent++;
                });
            });
        });
        $this->info(now()->format('H:i:s')." {$sent} next-step reminder(s) queued.");

        return self::SUCCESS;
    }
}
