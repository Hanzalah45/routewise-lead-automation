<?php

namespace App\Services\Integrations;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Services\Engage\EngageSettings;
use App\Services\Messaging\WhatsAppConnection;

/**
 * What each connection really is, in one vocabulary. A card says "Connected" only when credentials are stored, and even then it says
 * whether the connection has ever been proven against the provider. Nothing here calls a provider: this app has never been run against
 * a live Meta, Zoom, Google or Microsoft account, and the cards say so.
 *
 * States: connected (credentials stored), setup (can be connected here, not yet), built (code exists, nothing verified),
 *         notbuilt (does not exist), working (works and was exercised here).
 */
class IntegrationStatus
{
    public const LABELS = ['working' => 'Available', 'connected' => 'Connected', 'setup' => 'Setup required', 'built' => 'Built, not verified', 'notbuilt' => 'Not built'];

    /** @return list<array{key:string,name:string,state:string,summary:string,facts:array<string,string>,needs:list<string>}> */
    public function all(): array
    {
        return [$this->webhooks(), $this->whatsapp(), $this->mail(), $this->mailbox(), $this->slack(), $this->zoom(), $this->calendar()];
    }

    private function webhooks(): array
    {
        $sources = LeadSource::where('kind', 'webhook')->get();
        $last = $sources->max('last_used_at');

        return ['key' => 'webhooks', 'name' => 'Lead forms and webhooks', 'state' => 'working',
            'summary' => 'Any form or tool that can send a signed request creates leads here. Exercised end to end, including with n8n.',
            'facts' => ['Sources' => (string) $sources->count(), 'Last lead received' => $last ? $last->diffForHumans() : 'None yet'],
            'needs' => ['A source and its signing secret (Sources & webhooks).']];
    }

    private function whatsapp(): array
    {
        $connected = WhatsAppConnection::isConnected();
        $cfg = config('routewise.messaging.whatsapp');
        $facts = ['Phone number ID' => $connected ? $this->mask((string) WhatsAppConnection::phoneNumberId()) : 'Not set', 'Access token' => $connected ? 'Stored encrypted, never shown again' : 'Not set',
            'First-message template' => WhatsAppConnection::template()['name'] ?? 'Not set', 'Proven against Meta' => 'No. This app has never sent a message through a live number.',
            'Automatic first reply' => app(EngageSettings::class)->autoReplyEnabled() ? 'On' : 'Off',
            'Platform webhook secret' => filled($cfg['app_secret'] ?? null) && filled($cfg['verify_token'] ?? null) ? 'Configured' : 'Not configured: incoming messages cannot be verified'];

        return ['key' => 'whatsapp', 'name' => 'WhatsApp Business (Cloud API)', 'state' => $connected ? 'connected' : 'setup',
            'summary' => $connected ? 'Credentials are stored for this workspace. Sending and receiving are written to Meta\'s documentation and tested with signed fake payloads only.'
                : 'Until a number is connected, messages are only recorded in the lead\'s conversation, marked as simulated. Nothing leaves this app.',
            'facts' => $facts,
            'needs' => ['A Meta business account with the WhatsApp Business Platform enabled and a verified business.', 'A phone number ID and a permanent access token for it.',
                'A message template approved by Meta for the first message to a new lead.', 'This app\'s webhook address and verify token entered in Meta\'s app settings, and the platform secrets set by the operator.']];
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');
        $delivers = ! in_array($mailer, ['log', 'array', 'null'], true);

        return ['key' => 'mail', 'name' => 'Outgoing email (sign-in links, invitations and emails to leads)', 'state' => 'built',
            'summary' => $delivers ? 'Verification, password reset and invitation emails are handed to the configured mail service. Tested with a fake mailer, never confirmed with a real inbox.'
                : 'The mail service is set to "'.$mailer.'", which does not deliver anything. People will not receive verification, reset or invitation emails until a real mail service is configured.',
            'facts' => ['Mail service' => $mailer, 'Delivers to inboxes' => $delivers ? 'Configured, not confirmed' : 'No'],
            'needs' => ['An SMTP or mail-service account set by the operator in the server settings.', 'A sender domain with SPF and DKIM records so messages reach the inbox, not spam.']];
    }

    private function mailbox(): array
    {
        $on = \App\Services\Email\InboundEmailConnection::isConnected();
        $waiting = \App\Models\UnmatchedMessage::where('state', 'open')->count();

        return ['key' => 'mailbox', 'name' => 'Customer replies by email (inbound address)', 'state' => $on ? 'connected' : 'setup',
            'summary' => 'Routewise does not read Gmail or Outlook mailboxes. Instead a mail service or automation tool forwards each customer email to a signed address, and it appears in the Inbox and on the lead. Mail from an address that matches exactly one lead joins that lead; anything else waits for a person. Built here; never fed by a live mail service.',
            'facts' => $on ? ['Signing secret' => 'Stored encrypted, never shown again', 'Waiting for a person' => (string) $waiting, 'Proven against a mail service' => 'No. Only signed test requests have been received.'] : [],
            'needs' => ['A mail service with inbound parsing (Postmark, Mailgun, SendGrid and similar) or an automation tool such as n8n that can POST JSON with an HMAC signature.', 'A mailbox or alias that forwards customer replies to it.', 'Not built: Gmail or Outlook OAuth mailbox sync, threading by header, attachments.']];
    }

    private function slack(): array
    {
        $on = \App\Services\Notifications\SlackConnection::isConnected();
        $tested = \App\Models\Setting::get('notify.slack_tested_at');

        return ['key' => 'slack', 'name' => 'Alerts to Slack and email', 'state' => $on ? 'connected' : 'setup',
            'summary' => 'Hot-lead, reply, handover and follow-up alerts are sent to the owner by email (when the mail service delivers) and to a Slack channel (when a webhook is saved). Each alert shows on the Outbox page as sent, skipped (with why) or failed. WhatsApp group alerts are not offered: the WhatsApp Cloud API cannot post to ordinary groups.',
            'facts' => ['Slack webhook' => $on ? 'Saved, stored encrypted' : 'Not saved', 'Slack test message' => $tested ? 'Accepted '.\Illuminate\Support\Carbon::parse($tested)->diffForHumans() : 'Not sent yet', 'Email alerts' => \App\Actions\Leads\SendLeadEmail::delivers() ? 'The mail service delivers' : 'The mail service does not deliver, so email alerts are skipped'],
            'needs' => ['A Slack incoming webhook for the channel (created in Slack by a workspace admin).', 'A real mail service for email alerts.']];
    }
    private function zoom(): array
    {
        $connected = \App\Services\Calls\ZoomConnection::isConnected();
        $last = \App\Models\CallRecord::max('updated_at');
        $facts = $connected
            ? ['Webhook secret' => 'Stored encrypted, never shown again', 'Zoom account ID' => \App\Services\Calls\ZoomConnection::accountId() ?? 'Not restricted', 'Calls recorded' => (string) \App\Models\CallRecord::count(),
                'Last call event' => $last ? \Illuminate\Support\Carbon::parse($last)->diffForHumans() : 'None received yet', 'API credentials (history, recordings)' => \App\Services\Calls\ZoomConnection::hasApi() ? (\App\Models\Setting::get('zoom.api_checked_at') ? 'Zoom issued a token '.\Illuminate\Support\Carbon::parse(\App\Models\Setting::get('zoom.api_checked_at'))->diffForHumans() : 'Saved, not checked with Zoom yet') : 'Not saved',
                'Last history read' => \App\Models\Setting::get('zoom.last_sync_at') ? \Illuminate\Support\Carbon::parse(\App\Models\Setting::get('zoom.last_sync_at'))->diffForHumans().(\App\Models\Setting::get('zoom.last_sync_error') ? ' (last attempt failed: '.\App\Models\Setting::get('zoom.last_sync_error').')' : '') : 'Never',
                'Proven against Zoom' => \App\Models\Setting::get('zoom.api_checked_at') ? 'The API credentials were accepted by Zoom. No live call event has been confirmed unless calls appear above.' : 'No. Only signed test events have been processed; no live Zoom account has delivered one.']
            : [];

        return ['key' => 'zoom', 'name' => 'Zoom Phone', 'state' => $connected ? 'connected' : 'setup',
            'summary' => 'Call events from Zoom Phone (ringing, answered, missed, rejected, voicemail, ended, recording available) are recorded on leads when Zoom delivers them. Built from Zoom\'s documentation. With Server-to-Server OAuth credentials it also reads call history hourly and plays recordings for managers. It does not place calls or watch calls live: the Call buttons open your phone or Zoom app, and the call joins the lead when Zoom reports it.',
            'facts' => $facts,
            'needs' => ['A Zoom Phone licence on the Zoom account (not ordinary Zoom Meetings).', 'A Zoom app created in the Zoom App Marketplace with Event Subscriptions on, subscribed to the Zoom Phone call events, with its Secret Token copied here.',
                'This workspace\'s webhook address pasted into that app as the Event notification endpoint URL, then validated in Zoom.', 'Optional for history and recordings: a Server-to-Server OAuth app with the Phone call history and recording read scopes.', 'A Zoom administrator who owns the app. Zoom may review an app before other accounts can install it.']];
    }
    private function calendar(): array
    {
        return ['key' => 'calendar', 'name' => 'Calendars', 'state' => 'notbuilt',
            'summary' => 'Routewise has its own Meetings list: plan, move, cancel and close meetings with a lead, an overlap check per owner, a reminder to the owner and a downloadable .ics file. Nothing is written to Google or Outlook, nobody is invited by Routewise, and free/busy of a real calendar is not read.',
            'facts' => [], 'needs' => ['For two-way sync: a Google or Microsoft calendar app registration (OAuth) set up by the operator and the consent of each person. Not built.']];
    }

    private function mask(string $value): string
    {
        return strlen($value) <= 4 ? '••••' : str_repeat('•', strlen($value) - 4).substr($value, -4);
    }
}
