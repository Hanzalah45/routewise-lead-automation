<?php

namespace App\Services\Booking;

use App\Support\Say;
use App\Exceptions\RuleViolation;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Meeting;
use App\Models\OutboxMessage;
use App\Services\Billing\Entitlements;
use App\Services\Leads\LeadPipeline;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * A customer picks a time on the public page. The person goes through the normal intake (spam and duplicate checks, scoring, routing), a meeting is
 * made for the lead's owner, the owner is told, and the customer gets a confirmation. A time can never be booked twice beyond the workspace's capacity.
 */
class BookCustomer
{
    public const MAX_OPEN_PER_PERSON = 3;

    public function __construct(
        private readonly BookingSettings $settings, private readonly Slots $slots, private readonly LeadPipeline $pipeline, private readonly Entitlements $entitlements,
        private readonly CustomerMail $mail, private readonly WorkspaceTime $time, private readonly CurrentWorkspace $workspace,
    ) {}

    /** @param array{name:string,email:string,phone:?string,note:?string} $who */
    public function handle(Carbon $start, array $who): Meeting
    {
        if (! $this->settings->enabled()) {
            throw RuleViolation::because(__('Booking is not available right now.'));
        }
        $workspace = $this->workspace->require();
        if (! $workspace->isActive() || $workspace->isReadOnly() || ! $this->entitlements->canAdd('leads_per_month')) {
            throw RuleViolation::because(__('We could not take your booking just now. Please contact the business directly.'));
        }

        $lock = Cache::lock('book:'.$workspace->id, 15);
        try {
            return $lock->block(8, fn () => $this->create($start, $who));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw RuleViolation::because(__('Several people are booking at once. Please try again in a moment.'));
        }
    }

    private function create(Carbon $start, array $who): Meeting
    {
        if (! $this->slots->isOpen($start)) {
            throw RuleViolation::because(__('Sorry, that time is no longer available. Please pick another.'));
        }

        $when = $this->time->show($start, 'D j M Y, H:i');
        $lead = $this->pipeline->ingest(LeadSource::booking(), array_filter([
            'name' => $who['name'], 'email' => $who['email'], 'phone' => $who['phone'] ?? null, 'consent' => true,
            'message' => "Booked \"{$this->settings->title()}\" for {$when}.".(filled($who['note'] ?? null) ? ' Note: '.$who['note'] : ''),
        ], fn ($v) => $v !== null && $v !== ''));

        $target = $lead->status === Lead::STATUS_DUPLICATE ? $lead->duplicateOf : $lead;
        if (! $target || in_array($target->status, [Lead::STATUS_SPAM, Lead::STATUS_HELD], true) || $target->erased_at !== null || $target->consent === false) {
            throw RuleViolation::because(__('We could not take your booking just now. Please contact the business directly.'));
        }
        if (Meeting::where('lead_id', $target->id)->where('status', 'scheduled')->where('ends_at', '>', now())->count() >= self::MAX_OPEN_PER_PERSON) {
            throw RuleViolation::because(__('You already have :max_open_per_person bookings coming up. Please cancel one with the link in your email, or contact the business.', ['max_open_per_person' => self::MAX_OPEN_PER_PERSON]));
        }

        $meeting = Meeting::create(['lead_id' => $target->id, 'owner_id' => $target->owner_id, 'title' => $this->settings->title(), 'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes($this->settings->minutes()), 'location' => $this->settings->where() ?: null, 'booked_via' => 'page']);
        $meeting->setRelation('owner', $target->owner);
        $target->record('meeting_booked', Say::t(':name booked ":title" for :when on the booking page.', ['name' => $target->fullName(), 'title' => (string) $meeting->title, 'when' => (string) $when]), ['meeting' => $meeting->uuid]);

        if ($target->owner?->email) {
            OutboxMessage::create(['lead_id' => $target->id, 'channel' => 'email', 'recipient' => $target->owner->email, 'subject' => "New booking: {$target->fullName()}",
                'body' => "{$target->fullName()} booked \"{$meeting->title}\" for {$when}."]);
        }
        $this->mail->confirmation($meeting, $target);

        return $meeting;
    }
}
