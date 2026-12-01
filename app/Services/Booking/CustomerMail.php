<?php

namespace App\Services\Booking;

use App\Support\Say;
use App\Actions\Leads\SendLeadEmail;
use App\Mail\BookingEmail;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Message;
use App\Services\Engage\EngageSettings;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Emails a customer about their own booking. The record says what really happened (sent / recorded / failed), exactly like a person's email, and an
 * automatic booking email never counts as first contact: a person has still not spoken to the customer.
 */
class CustomerMail
{
    public const MAX_PER_PERSON_PER_DAY = 6;

    public function __construct(private readonly WorkspaceTime $time, private readonly EngageSettings $engage, private readonly CurrentWorkspace $workspace) {}

    /** The link a customer uses to cancel their own booking. It cannot be guessed and works only for this meeting. */
    public static function manageUrl(Meeting $meeting): string
    {
        return URL::signedRoute('book.manage', ['meeting' => $meeting->uuid]);
    }

    public function confirmation(Meeting $meeting, Lead $lead): ?Message
    {
        return $this->send($meeting, $lead, 'booking_confirmed', __('Your booking with :brand: :time', ['brand' => $this->engage->brand(), 'time' => $this->time->show($meeting->starts_at, 'D j M, H:i')]),
            __('Hi :name, your booking is confirmed.', ['name' => $this->first($lead)])."\n\n".$this->details($meeting)."\n\n".__('Need to cancel? Use this link: :link', ['link' => self::manageUrl($meeting)]));
    }

    public function reminder(Meeting $meeting, Lead $lead): ?Message
    {
        return $this->send($meeting, $lead, 'booking_reminder', __('Reminder: your booking with :brand is :time', ['brand' => $this->engage->brand(), 'time' => $this->time->show($meeting->starts_at, 'D j M, H:i')]),
            __('Hi :name, a reminder that you are booked in soon.', ['name' => $this->first($lead)])."\n\n".$this->details($meeting)."\n\n".__('Cannot make it? Cancel here so we can offer the time to someone else: :link', ['link' => self::manageUrl($meeting)]));
    }

    public function moved(Meeting $meeting, Lead $lead): ?Message
    {
        return $this->send($meeting, $lead, 'booking_moved', __('Your booking with :brand has moved to :time', ['brand' => $this->engage->brand(), 'time' => $this->time->show($meeting->starts_at, 'D j M, H:i')]),
            __('Hi :name, your booking has been moved to a new time.', ['name' => $this->first($lead)])."\n\n".$this->details($meeting)."\n\n".__('Cannot make the new time? Cancel here: :link', ['link' => self::manageUrl($meeting)]));
    }

    public function cancelled(Meeting $meeting, Lead $lead): ?Message
    {
        return $this->send($meeting, $lead, 'booking_cancelled', __('Your booking with :brand is cancelled', ['brand' => $this->engage->brand()]),
            __('Hi :name, your booking for :time is cancelled. If you would still like a visit, book a new time on our booking page.', ['name' => $this->first($lead), 'time' => $this->time->show($meeting->starts_at, 'D j M, H:i')]));
    }

    private function details(Meeting $m): string
    {
        return $m->title."\n".__('When: :start to :end (:zone)', ['start' => $this->time->show($m->starts_at, 'l j F Y, H:i'), 'end' => $this->time->show($m->ends_at, 'H:i'), 'zone' => $this->time->zone()]).($m->location ? "\n".__('Where: :where', ['where' => $m->location]) : '');
    }

    private function first(Lead $lead): string
    {
        return trim((string) $lead->first_name) ?: __('there');
    }

    private function send(Meeting $meeting, Lead $lead, string $event, string $subject, string $body): ?Message
    {
        if (! SendLeadEmail::canEmail($lead)) {
            $lead->record($event.'_skipped', Say::t('No booking email was sent: this person has no usable email address or did not agree to be contacted.'));

            return null;
        }
        // One address can only be sent so many booking emails a day, whoever typed it in: the public page must not be usable to flood a stranger's inbox.
        if (Message::where('lead_id', $lead->id)->where('kind', 'booking')->where('created_at', '>=', now()->subDay())->count() >= self::MAX_PER_PERSON_PER_DAY) {
            $lead->record($event.'_skipped', Say::t('No booking email was sent: this person already received :max booking emails in the last 24 hours.', ['max' => self::MAX_PER_PERSON_PER_DAY]));

            return null;
        }
        // Booking mail counts against the same daily ceiling as a person's email, so the public page cannot be used to send bulk mail.
        $limitKey = 'lead-email:'.($this->workspace->id() ?? 0);
        if (SendLeadEmail::delivers()) {
            $limit = $this->workspace->get()?->created_at?->gt(now()->subDay()) ? SendLeadEmail::NEW_WORKSPACE_LIMIT : SendLeadEmail::DAILY_LIMIT;
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limitKey, $limit)) {
                $lead->record($event.'_skipped', Say::t('No booking email was sent: this workspace reached its daily email limit.'));

                return null;
            }
            \Illuminate\Support\Facades\RateLimiter::hit($limitKey, 86400);
        }
        $status = SendLeadEmail::delivers() ? 'sent' : 'recorded';
        $error = null;
        $replyTo = $meeting->owner?->email;
        try {
            Mail::to($lead->email)->send(new BookingEmail($subject, $body, $this->engage->brand(), $replyTo));
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
            $error = mb_substr($e->getMessage(), 0, 180);
        }
        $message = Message::create(['lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'email', 'kind' => 'booking', 'subject' => $subject, 'reply_to' => $replyTo, 'body' => $body,
            'status' => $status, 'sender' => $this->engage->brand(), 'external_id' => null, 'error' => $error]);
        $what = ['booking_confirmed' => 'booking confirmation', 'booking_reminder' => 'booking reminder', 'booking_moved' => 'moved-booking', 'booking_cancelled' => 'booking cancellation'][$event] ?? 'booking';
        $lead->record($status === 'sent' ? 'booking_email_sent' : 'booking_email_'.$status, match ($status) {
            'sent' => Say::t('The :what email was handed to the mail service for :email.', ['what' => $what, 'email' => (string) $lead->email], words: ['what']),
            'recorded' => Say::t('The :what email was recorded but not delivered: email sending is switched off.', ['what' => $what], words: ['what']),
            default => Say::t('The :what email could not be sent: :error', ['what' => $what, 'error' => (string) $error], words: ['what']),
        });

        return $message;
    }
}
