<?php

namespace App\Services\FollowUps;

use App\Models\FollowUp;
use App\Models\OutboxMessage;
use App\Services\Engage\EngageSettings;
use App\Support\WorkspaceTime;

/**
 * Run by the scheduler every minute, inside one workspace at a time. Two things happen, each once per follow-up:
 *  - when a follow-up falls due, its owner gets a reminder;
 *  - when it is still open a grace period after that, the manager is told.
 * "Told" means a row in the outbox: this app does not send email or Slack messages yet, and the screens say so.
 * Moving a follow-up to a new time lets both happen again.
 */
class FollowUpMonitor
{
    public function __construct(private readonly EngageSettings $settings, private readonly WorkspaceTime $time) {}

    public static function graceMinutes(): int
    {
        return max(1, (int) config('routewise.followup_grace_minutes', 60));
    }

    /** @return array{reminded:int,escalated:int} */
    public function run(): array
    {
        $counts = ['reminded' => 0, 'escalated' => 0];

        FollowUp::with(['lead.owner', 'owner'])->where('status', 'open')->whereNull('reminded_at')->where('due_at', '<=', now())->limit(200)->get()->each(function (FollowUp $f) use (&$counts) {
            $f->update(['reminded_at' => now()]);
            $lead = $f->lead;
            $kind = strtolower(FollowUp::KINDS[$f->kind]);
            $lead->record('followup_reminder', "A {$kind} follow-up for {$lead->fullName()} is due now (".$this->time->show($f->due_at).').');
            if ($f->owner?->email) {
                OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $f->owner->email, 'subject' => "Follow-up due: {$lead->fullName()}",
                    'body' => "A {$kind} was planned for ".$this->time->show($f->due_at).'.'.($f->note ? " Note: {$f->note}" : '')]);
            }
            $counts['reminded']++;
        });

        FollowUp::with(['lead.owner', 'owner'])->where('status', 'open')->whereNull('escalated_at')->where('due_at', '<=', now()->subMinutes(self::graceMinutes()))->limit(200)->get()->each(function (FollowUp $f) use (&$counts) {
            $f->update(['escalated_at' => now()]);
            $lead = $f->lead;
            $who = $f->owner?->name ?? 'Nobody';
            $lead->record('followup_overdue', "The {$f->kind} follow-up due ".$this->time->show($f->due_at)." is still open after ".self::graceMinutes()." minutes. Owner: {$who}. The manager was told (recorded in the outbox).");
            OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $this->settings->managerEmail(), 'subject' => "Follow-up overdue: {$lead->fullName()}",
                'body' => "{$who} had a ".strtolower(FollowUp::KINDS[$f->kind]).' planned for '.$this->time->show($f->due_at).' and it is still open.']);
            $counts['escalated']++;
        });

        return $counts;
    }
}
