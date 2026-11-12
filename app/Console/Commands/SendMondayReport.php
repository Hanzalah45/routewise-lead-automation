<?php

namespace App\Console\Commands;

use App\Models\OutboxMessage;
use App\Models\Workspace;
use App\Services\Engage\LeakageReport;
use App\Services\Engage\SlaMetrics;
use App\Support\CurrentWorkspace;
use App\Support\Money;
use App\Support\WorkspaceTime;
use Illuminate\Console\Command;

class SendMondayReport extends Command
{
    protected $signature = 'report:monday {--force : send now whatever the day, once per week}';

    protected $description = 'Email the owners and admins of each workspace the Monday report (Monday morning in the workspace\'s own time, once a week).';

    public function handle(LeakageReport $report, CurrentWorkspace $current): int
    {
        $sent = 0;
        Workspace::query()->where('status', 'active')->whereHas('memberships')->each(function (Workspace $workspace) use ($report, $current, &$sent) {
            if ($workspace->isReadOnly()) {
                return;
            }
            $current->runAs($workspace, function () use ($report, $workspace, &$sent) {
                $local = now(app(WorkspaceTime::class)->zone());
                if (! $this->option('force') && ! ($local->isMonday() && $local->hour >= 8 && $local->hour < 12)) {
                    return;
                }

                $r = $report->build(7);
                $s = $r['states'];
                $deals = $r['stale_deals'];
                if ($r['total'] === 0 && $r['overdue_now'] === 0 && $deals['count'] === 0) {
                    return;   // nothing to say: no noise
                }

                $weekStart = $local->copy()->startOfWeek();
                $subject = 'Your Monday report: '.($s['waiting_late'] + $r['overdue_now'] > 0 ? $r['overdue_now'].' still waiting past a deadline' : 'nobody is waiting past a deadline');
                $body = $this->body($r, $local->format('j M'));

                $emails = $workspace->memberships()->where('status', 'active')->whereIn('role', ['owner', 'admin'])->with('user')->get()->map(fn ($m) => $m->user?->email)->filter()->unique();
                foreach ($emails as $email) {
                    $already = OutboxMessage::where('channel', 'email')->where('recipient', $email)->where('subject', 'like', 'Your Monday report:%')->where('created_at', '>=', $weekStart->copy()->setTimezone(config('app.timezone')))->exists();
                    if (! $already) {
                        OutboxMessage::create(['channel' => 'email', 'recipient' => $email, 'subject' => $subject, 'body' => $body, 'created_at' => now()]);
                        $sent++;
                    }
                }
            });
        });
        $this->info(now()->format('H:i:s')." {$sent} Monday report(s) queued.");

        return self::SUCCESS;
    }

    /** @param  array<string,mixed>  $r */
    private function body(array $r, string $today): string
    {
        $s = $r['states'];
        $lines = ["Monday report, the 7 days up to {$today}", ''];
        $lines[] = "{$r['total']} enquiries came in.";
        $lines[] = "- {$s['in_time']} were answered in time.";
        $lines[] = "- {$s['late']} were answered late.";
        $lines[] = "- {$s['waiting_late']} are still waiting and their deadline has passed.";
        if ($s['waiting_ok'] > 0) {
            $lines[] = "- {$s['waiting_ok']} are waiting and still in time.";
        }
        if ($s['closed_unanswered'] > 0) {
            $lines[] = "- {$s['closed_unanswered']} were closed without anyone replying.";
        }
        if ($s['untracked'] > 0) {
            $lines[] = "- {$s['untracked']} had no reply deadline running.";
        }
        $lines[] = '';
        if ($r['median_seconds'] !== null) {
            $lines[] = 'Typical wait for a first contact: '.SlaMetrics::human($r['median_seconds']).'.';
        }
        $lines[] = "Waiting past a deadline right now (all time): {$r['overdue_now']}.";
        if ($r['escalated'] > 0) {
            $lines[] = "{$r['escalated']} were handed to someone else after a missed deadline; {$r['recovered']} of them have since had first contact.";
        }
        if ($r['no_next_step_total'] > 0) {
            $lines[] = "{$r['no_next_step_total']} were contacted but have no next step planned.";
        }
        $d = $r['stale_deals'];
        if ($d['count'] > 0) {
            $value = collect($d['by_currency'])->map(fn ($cents, $cur) => Money::format($cents, $cur))->implode(' and ');
            $lines[] = "{$d['count']} open deals have had no activity for ".LeakageReport::STALE_DEAL_DAYS.' days'.($value ? ", with an estimated value of {$value} (not lost revenue; some may still be won)" : '').'.';
        }
        if ($r['needs_attention']->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Open these first:';
            foreach ($r['needs_attention']->take(5) as $lead) {
                $lines[] = '- '.$lead->fullName().' ('.($lead->owner?->name ?? 'unassigned').'): '.route('leads.focus', $lead);
            }
        }
        $lines[] = '';
        $lines[] = 'The full report: '.route('reports.leakage');
        $lines[] = 'First contact counts only when a person records it. The automatic first reply does not count.';

        return implode("\n", $lines);
    }
}
