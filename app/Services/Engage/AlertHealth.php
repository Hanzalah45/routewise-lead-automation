<?php

namespace App\Services\Engage;

use App\Actions\Leads\SendLeadEmail;
use App\Models\OutboxMessage;
use App\Services\Notifications\SlackConnection;
use Illuminate\Support\Str;

/**
 * Is anything quietly stopping alerts from reaching people? The answer is shown on Today to the people who can fix it, so an owner
 * never finds out from a missed lead that the alerts were not going out. Plain facts only: what is not set up, what failed.
 */
class AlertHealth
{
    /** @return list<array{text:string,href:string,link:string}> */
    public function problems(): array
    {
        $out = [];
        $rows = OutboxMessage::where('created_at', '>=', now()->subDay())->selectRaw('channel, status, count(*) as total')->groupBy('channel', 'status')->get();

        if (! SendLeadEmail::delivers()) {
            $out[] = ['text' => 'Email alerts are not being sent: email is not set up, so they only wait in the Outbox.', 'href' => route('integrations.index'), 'link' => 'Set up email'];
        }

        // A backup owner who is paused or away silently stops catching the leads nobody else can take: say so.
        $router = app(\App\Services\Leads\LeadRouter::class);
        $backup = $router->configuredCatchAll();
        if ($backup && ! $router->catchAll()) {
            $out[] = ['text' => "The backup owner, {$backup->name}, is ".($backup->active ? 'away' : 'paused').', so a lead nobody else can take will stay unassigned.', 'href' => route('owners.index'), 'link' => 'Choose another'];
        }

        $failed = (int) $rows->where('status', 'failed')->sum('total');
        if ($failed > 0) {
            $out[] = ['text' => "{$failed} ".Str::plural('alert', $failed).' could not be sent in the last 24 hours.', 'href' => route('outbox.index'), 'link' => 'See what failed'];
        }

        $slackSkipped = (int) $rows->where('channel', 'slack')->where('status', 'skipped')->sum('total');
        if (! SlackConnection::isConnected() && $slackSkipped > 0) {
            $out[] = ['text' => "{$slackSkipped} Slack ".Str::plural('post', $slackSkipped).' in the last 24 hours '.($slackSkipped === 1 ? 'was' : 'were').' skipped because Slack is not connected.', 'href' => route('integrations.index'), 'link' => 'Connect Slack'];
        }

        return $out;
    }
}
