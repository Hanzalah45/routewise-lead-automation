<?php

namespace App\Services\Notifications;

use App\Actions\Leads\SendLeadEmail;
use App\Mail\NotificationEmail;
use App\Models\OutboxMessage;
use App\Services\Messaging\WhatsAppConnection;
use App\Services\Messaging\WhatsAppStaffSender;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Turns recorded notifications into real ones, inside one workspace. Each row ends as exactly one of:
 *  sent     the mail service or Slack accepted it (that is not proof a person read it);
 *  skipped  nothing could carry it (the mail service does not deliver, or no Slack webhook is saved): said so, never retried silently;
 *  failed   the service refused it three times, with the reason.
 * Email, Slack and WhatsApp to a team member's own number are the channels. WhatsApp group alerts are not offered: the Cloud API does not post
 * to ordinary groups. A WhatsApp alert is only ever sent to a person who allowed it, from the workspace's own connected number.
 */
class OutboxDelivery
{
    public const MAX_ATTEMPTS = 3;

    /** @return array{sent:int, failed:int, skipped:int, pending:int} */
    public function run(int $limit = 50): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'pending' => 0];
        foreach (OutboxMessage::where('status', 'pending')->orderBy('id')->limit($limit)->get() as $row) {
            $outcome = $this->deliver($row);
            $counts[$outcome]++;
        }

        return $counts;
    }

    /** Delivers one row right now (for a test button) and says how it ended: sent, skipped, failed, or pending (will be retried). */
    public function deliverNow(OutboxMessage $row): string
    {
        return $this->deliver($row);
    }

    private function deliver(OutboxMessage $row): string
    {
        if (config('routewise.public_demo')) {
            return $this->finish($row, 'skipped', 'Public demo: nothing is ever sent.');
        }
        // A person's own settings (quiet hours, switches) apply to courtesy emails only. A held-back row is left exactly as it is and goes out when the quiet hours end.
        [$action, $why] = app(AlertPreferenceCheck::class)->decide($row);
        if ($action === AlertPreferenceCheck::WAIT) {
            return 'pending';
        }
        if ($action === AlertPreferenceCheck::MUTE) {
            return $this->finish($row, 'skipped', $why);
        }
        if ($row->channel === 'email') {
            if (! SendLeadEmail::delivers()) {
                return $this->finish($row, 'skipped', "The mail service in use ('".config('mail.default')."') does not deliver, so this was not sent.");
            }
            if (! filter_var($row->recipient, FILTER_VALIDATE_EMAIL)) {
                return $this->finish($row, 'skipped', 'The recipient is not a valid email address.');
            }
            try {
                // The text was written in the recipient's language when the alert was queued; the fixed lines around it are written in it now.
                \App\Support\Say::inLocale(\App\Support\Say::localeForEmail((string) $row->recipient), fn () => Mail::to($row->recipient)->send(new NotificationEmail($row->subject, $row->body)));

                return $this->finish($row, 'sent');
            } catch (\Throwable $e) {
                return $this->retry($row, $e->getMessage());
            }
        }

        if ($row->channel === 'slack') {
            $url = SlackConnection::url();
            if ($url === null) {
                return $this->finish($row, 'skipped', 'No Slack webhook is saved, so this was not sent.');
            }
            try {
                // Lead names and messages come from outside: Slack's control characters are escaped, and mentions and links they could carry are defused.
                $safe = fn (string $s) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
                $r = Http::timeout(10)->post($url, ['text' => '*'.$safe((string) $row->subject)."*\n".$safe((string) $row->body), 'link_names' => 0, 'parse' => 'none']);

                return $r->successful() ? $this->finish($row, 'sent') : $this->retry($row, 'Slack answered '.$r->status().'.');
            } catch (\Throwable $e) {
                return $this->retry($row, 'Slack could not be reached.');   // the address is a secret: it is never put in a message
            }
        }

        if ($row->channel === 'whatsapp') {
            return $this->deliverWhatsApp($row);
        }

        return $this->finish($row, 'skipped', 'This channel cannot be delivered.');
    }

    /**
     * A WhatsApp alert to a team member. Everything is checked again at the moment of sending, because the row may have waited:
     * the number must still be connected with an alert template, the person must still have allowed it and not written STOP, and
     * nobody gets more than the daily limit.
     */
    private function deliverWhatsApp(OutboxMessage $row): string
    {
        if (! WhatsAppConnection::alertsReady()) {
            return $this->finish($row, 'skipped', 'WhatsApp is not connected with an alert template, so this was not sent.');
        }
        $owner = \App\Models\Owner::where('whatsapp_e164', $row->recipient)->first();
        if (! $owner) {
            return $this->finish($row, 'skipped', 'No team member has this WhatsApp number any more.');
        }
        if (! $owner->canGetWhatsAppAlerts()) {
            return $this->finish($row, 'skipped', "{$owner->name} has not allowed WhatsApp alerts, or wrote STOP. Email was used.");
        }
        $limit = (int) config('routewise.whatsapp_alerts_per_person_per_day', 20);
        // Only real lead alerts count towards the limit: a "Send a test alert" press has no lead and must not use it up.
        $today = OutboxMessage::where('channel', 'whatsapp')->where('recipient', $row->recipient)->where('status', 'sent')->whereNotNull('lead_id')
            ->where('sent_at', '>=', app(\App\Support\WorkspaceTime::class)->startOfToday())->count();
        if ($today >= $limit) {
            return $this->finish($row, 'skipped', "{$owner->name} already got {$limit} WhatsApp alerts today, the daily limit. Email was used.");
        }

        $result = app(WhatsAppStaffSender::class)->send((string) $row->recipient, explode(' ', trim($owner->name))[0] ?: $owner->name, (string) $row->body);

        return $result['status'] === 'sent' ? $this->finish($row, 'sent') : $this->retry($row, (string) $result['error']);
    }

    private function retry(OutboxMessage $row, string $error): string
    {
        $row->attempts++;
        $row->error = mb_substr($error, 0, 280);
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            $row->status = 'failed';
        }
        $row->save();

        return $row->status === 'failed' ? 'failed' : 'pending';   // will be tried again
    }

    private function finish(OutboxMessage $row, string $status, ?string $error = null): string
    {
        $row->forceFill(['status' => $status, 'attempts' => $row->attempts + 1, 'error' => $error, 'sent_at' => $status === 'sent' ? now() : null])->save();

        return $status;
    }
}
