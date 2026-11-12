<?php

namespace App\Console\Commands;

use App\Models\OutboxMessage;
use App\Models\Workspace;
use App\Services\Leads\SourceHealth;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;

class WatchSources extends Command
{
    protected $signature = 'sources:watch';

    protected $description = 'Email each workspace\'s admins when a lead source looks broken or has gone quiet. One reminder per source every 3 days.';

    public function handle(SourceHealth $health, CurrentWorkspace $current): int
    {
        $sent = 0;
        Workspace::query()->where('status', 'active')->whereHas('memberships')->each(function (Workspace $workspace) use ($health, $current, &$sent) {
            if ($workspace->isReadOnly()) {
                return;
            }
            $current->runAs($workspace, function () use ($health, $workspace, &$sent) {
                $problems = $health->problems();
                if ($problems->isEmpty()) {
                    return;
                }
                $admins = $workspace->memberships()->where('status', 'active')->whereIn('role', ['owner', 'admin'])->with('user')->get()->map(fn ($m) => $m->user?->email)->filter()->unique();
                foreach ($problems as $p) {
                    $subject = 'Lead source needs attention: '.$p['source']->name;
                    foreach ($admins as $email) {
                        $already = OutboxMessage::where('channel', 'email')->where('recipient', $email)->where('subject', $subject)->where('created_at', '>=', now()->subDays(3))->exists();
                        if ($already) {
                            continue;
                        }
                        OutboxMessage::create(['channel' => 'email', 'recipient' => $email, 'subject' => $subject, 'body' => "{$p['source']->name}: {$p['text']}\n\nIf leads from this source stop arriving, new customers wait without anyone knowing. Open Lead sources to fix it: ".route('sources.index')."\n\nYou get this reminder at most once every 3 days for each source."]);
                        $sent++;
                    }
                }
            });
        });
        $this->info(now()->format('H:i:s')." {$sent} source alert(s) queued.");

        return self::SUCCESS;
    }
}
