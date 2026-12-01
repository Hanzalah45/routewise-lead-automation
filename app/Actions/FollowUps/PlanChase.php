<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;
use App\Support\WorkspaceTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Chase them if they go quiet": a few follow-up reminders planned in one go (for example tomorrow, in 3 days and in 7 days, each at 09:00 in the
 * workspace's time). HizFlow never sends the messages, it reminds the owner. When the customer replies on any channel the rest of the chase is
 * cancelled by itself (see ChaseStopper), so nobody is chased who already answered.
 */
class PlanChase
{
    /** preset => days from today for each reminder */
    public const PRESETS = [
        'gentle' => ['label' => 'Tomorrow, in 3 days and in 7 days', 'days' => [1, 3, 7]],
        'quick' => ['label' => 'Tomorrow, in 2 days and in 4 days', 'days' => [1, 2, 4]],
        'once' => ['label' => 'Tomorrow only', 'days' => [1]],
    ];

    public const KINDS = ['call' => 'Call', 'whatsapp' => 'WhatsApp message', 'email' => 'Email'];

    public function __construct(private readonly ScheduleFollowUp $schedule, private readonly WorkspaceTime $time) {}

    /** @return list<FollowUp> */
    public function handle(Lead $lead, string $preset, string $kind, User $actor): array
    {
        if (! isset(self::PRESETS[$preset]) || ! isset(self::KINDS[$kind])) {
            throw RuleViolation::because(__('Choose when to follow up and how.'));
        }
        if (FollowUp::where('lead_id', $lead->id)->where('status', 'open')->where('stops_on_reply', true)->exists()) {
            throw RuleViolation::because(__('A chase is already planned for this lead. Cancel it first to plan another.'));
        }

        $days = self::PRESETS[$preset]['days'];
        $chase = (string) Str::uuid();

        return DB::transaction(function () use ($lead, $days, $kind, $actor, $chase) {
            $made = [];
            foreach ($days as $i => $d) {
                $due = now($this->time->zone())->addDays($d)->setTime(9, 0)->utc();
                $made[] = $this->schedule->handle($lead, $kind, $due, 'Chase '.($i + 1).' of '.count($days).'. It stops by itself if they reply.', $actor, ['chase_id' => $chase, 'stops_on_reply' => true]);
            }
            $lead->record('chase_planned', (count($made) === 1
                ? Say::t(':name planned a chase: 1 :kind reminder (:from to :to).', ['name' => $actor->name, 'kind' => strtolower(self::KINDS[$kind]), 'from' => $this->time->show($made[0]->due_at, 'j M'), 'to' => $this->time->show(end($made)->due_at, 'j M')], words: ['kind'])
                : Say::t(':name planned a chase: :count :kind reminders (:from to :to).', ['name' => $actor->name, 'count' => count($made), 'kind' => strtolower(self::KINDS[$kind]), 'from' => $this->time->show($made[0]->due_at, 'j M'), 'to' => $this->time->show(end($made)->due_at, 'j M')], words: ['kind'])
            )->and(Say::t('It stops if the customer replies.')));

            return $made;
        });
    }
}
