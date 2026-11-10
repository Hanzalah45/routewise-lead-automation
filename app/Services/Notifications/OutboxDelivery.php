<?php

namespace App\Services\Notifications;

use App\Actions\Leads\SendLeadEmail;
use App\Mail\NotificationEmail;
use App\Models\OutboxMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Turns recorded notifications into real ones, inside one workspace. Each row ends as exactly one of:
 *  sent     the mail service or Slack accepted it (that is not proof a person read it);
 *  skipped  nothing could carry it (the mail service does not deliver, or no Slack webhook is saved): said so, never retried silently;
 *  failed   the service refused it three times, with the reason.
 * Slack and email are the only channels. WhatsApp group alerts are not offered: the WhatsApp Cloud API does not post to ordinary groups.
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

    private function deliver(OutboxMessage $row): string
    {
        if (config('routewise.public_demo')) {
            return $this->finish($row, 'skipped', 'Public demo: nothing is ever sent.');
        }
        if ($row->channel === 'email') {
            if (! SendLeadEmail::delivers()) {
                return $this->finish($row, 'skipped', "The mail service in use ('".config('mail.default')."') does not deliver, so this was not sent.");
            }
            if (! filter_var($row->recipient, FILTER_VALIDATE_EMAIL)) {
                return $this->finish($row, 'skipped', 'The recipient is not a valid email address.');
            }
            try {
                Mail::to($row->recipient)->send(new NotificationEmail($row->subject, $row->body));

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

        return $this->finish($row, 'skipped', 'This channel cannot be delivered.');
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
