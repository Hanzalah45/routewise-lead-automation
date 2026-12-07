<?php

namespace App\Http\Controllers;

use App\Http\Requests\Integrations\ConnectWhatsAppRequest;
use App\Http\Requests\Integrations\ConnectZoomRequest;
use App\Models\AuditLog;
use App\Services\Integrations\IntegrationStatus;
use App\Services\Calls\ZoomConnection;
use App\Services\Messaging\WhatsAppConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One page that says what each connection really is. Everyone reads it; admins and owners connect and disconnect. HTTP only. */
class IntegrationController extends Controller
{
    public function index(IntegrationStatus $status): View
    {
        return view('integrations.index', ['mail' => \App\Services\Integrations\WorkspaceMail::settings(), 'items' => $status->all(), 'labels' => IntegrationStatus::LABELS, 'webhookUrl' => route('whatsapp.receive'), 'inboundUrl' => \App\Services\Email\InboundEmailConnection::key() ? route('email.inbound', \App\Services\Email\InboundEmailConnection::key()) : null, 'zoomUrl' => ZoomConnection::key() ? route('zoom.webhook', ZoomConnection::key()) : null]);
    }

    public function connectWhatsApp(ConnectWhatsAppRequest $request): RedirectResponse
    {
        try {
            WhatsAppConnection::save($request->validated('phone_number_id'), $request->validated('token'), $request->validated('template') ?: null, $request->validated('language') ?: 'en');
        } catch (\DomainException $e) {
            return back()->withErrors(['phone_number_id' => $e->getMessage()])->withInput($request->except('token'));
        }
        // The token is never written to the audit log, the session or the page again.
        AuditLog::record('integration.whatsapp_connected', $request->user(), null, ['phone_number_id' => $request->validated('phone_number_id'), 'template' => $request->validated('template')]);

        return redirect()->route('integrations.index')->with('status', __('WhatsApp credentials saved. They have not been checked against Meta.'));
    }

    /** The approved template alerts to your own team use. Empty switches WhatsApp alerts off. Needs a connected number to be useful, but can be saved first. */
    public function saveWhatsAppAlertTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'alert_template' => ['nullable', 'regex:/^[a-z0-9_]{1,512}$/'],
            'alert_language' => ['nullable', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
        ], [
            'alert_template.regex' => __('A template name uses lower-case letters, digits and underscores, as in Meta\'s template list.'),
            'alert_language.regex' => __('Use the code Meta shows for the template, like en or en_US.'),
        ]);
        WhatsAppConnection::saveAlertTemplate($data['alert_template'] ?? null, ($data['alert_language'] ?? null) ?: 'en');
        AuditLog::record('integration.whatsapp_alert_template', $request->user(), null, ['template' => $data['alert_template'] ?? null]);

        return redirect()->route('integrations.index')->with('status', filled($data['alert_template'] ?? null) ? __('Alert template saved. It has not been checked against Meta.') : __('WhatsApp alerts to your team are switched off.'));
    }

    /**
     * Sends one plain test message to the person who pressed the button, through the real mail path, and says honestly what happened.
     * "Handed over" is not "arrived": the message says to look in the inbox and the spam folder.
     */
    public function testEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! \App\Actions\Leads\SendLeadEmail::delivers()) {
            AuditLog::record('integration.email_tested', $user, null, ['ok' => false, 'reason' => 'not_connected']);

            return back()->with('error', __('Email is not connected on this server yet, so nothing was sent. Ask whoever looks after your HizFlow server to connect an email service, then try again.'));
        }
        try {
            \App\Services\Integrations\WorkspaceMail::to($user->email)->send(new \App\Mail\NotificationEmail('HizFlow test email', "This is a test from HizFlow.\n\nIf you can read this, email from HizFlow reaches you. Nothing else is needed."));
        } catch (\Throwable $e) {
            AuditLog::record('integration.email_tested', $user, null, ['ok' => false, 'reason' => class_basename($e)]);

            return back()->with('error', __('The email service did not accept the test email. Nothing was sent. Ask whoever set up email to check its settings.'));
        }
        AuditLog::record('integration.email_tested', $user, null, ['ok' => true]);

        return back()->with('status', __('A test email was handed to the email service for :email. Check your inbox, and your spam folder, in the next minute. If it does not arrive, tell whoever set up email.', ['email' => $user->email]));
    }

    public function disconnectWhatsApp(Request $request): RedirectResponse
    {
        WhatsAppConnection::disconnect();
        AuditLog::record('integration.whatsapp_disconnected', $request->user());

        return redirect()->route('integrations.index')->with('status', __('WhatsApp disconnected. Messages are recorded only, not sent.'));
    }

    public function connectZoom(ConnectZoomRequest $request): RedirectResponse
    {
        ZoomConnection::save($request->validated('secret_token'), $request->validated('webhook_account_id') ?: null);
        AuditLog::record('integration.zoom_connected', $request->user(), null, ['account_id' => $request->validated('webhook_account_id')]);

        return redirect()->route('integrations.index')->with('status', __('Zoom webhook saved. Give Zoom the address shown on this page. Nothing has been received from Zoom yet.'));
    }

    public function connectInboundEmail(Request $request): RedirectResponse
    {
        $data = $request->validate(['secret' => ['required', 'string', 'min:16', 'max:200']], ['secret.min' => __('Use at least 16 characters so the signature cannot be guessed.')]);
        \App\Services\Email\InboundEmailConnection::save($data['secret']);
        AuditLog::record('integration.inbound_email_saved', $request->user());

        return redirect()->route('integrations.index')->with('status', __('Inbound email address ready. Point your mail service or automation at it. Nothing has been received yet.'));
    }

    public function disconnectInboundEmail(Request $request): RedirectResponse
    {
        \App\Services\Email\InboundEmailConnection::disconnect();
        AuditLog::record('integration.inbound_email_removed', $request->user());

        return redirect()->route('integrations.index')->with('status', __('Inbound email address removed. It no longer accepts mail.'));
    }

    public function connectSlack(Request $request): RedirectResponse
    {
        $url = trim((string) $request->input('webhook'));
        if (! \App\Services\Notifications\SlackConnection::valid($url)) {
            return back()->withErrors(['webhook' => 'That is not a Slack incoming webhook address (it starts with https://hooks.slack.com/services/).']);
        }
        \App\Services\Notifications\SlackConnection::save($url);
        AuditLog::record('integration.slack_saved', $request->user());   // the address is a secret: it is not logged

        return redirect()->route('integrations.index')->with('status', __('Slack webhook saved. It has not been tried yet: use "Send a test message".'));
    }

    /** Posts one clearly labelled test message to the saved Slack webhook. */
    public function testSlack(Request $request): RedirectResponse
    {
        $url = \App\Services\Notifications\SlackConnection::url();
        abort_if($url === null, 404);
        try {
            $r = \Illuminate\Support\Facades\Http::timeout(10)->post($url, ['text' => 'HizFlow test message from '.$request->user()->name.'. If you can read this, alerts can reach this channel.']);
            $ok = $r->successful();
            $error = 'Slack answered '.$r->status().'.';
        } catch (\Throwable) {
            $ok = false;
            $error = 'Slack could not be reached.';
        }
        \App\Models\Setting::put('notify.slack_tested_at', $ok ? now()->toIso8601String() : null);
        AuditLog::record('integration.slack_tested', $request->user(), null, ['ok' => $ok]);

        return redirect()->route('integrations.index')->with($ok ? 'status' : 'error', $ok ? 'Slack accepted the test message.' : $error);
    }

    public function disconnectSlack(Request $request): RedirectResponse
    {
        \App\Services\Notifications\SlackConnection::disconnect();
        \App\Models\Setting::put('notify.slack_tested_at', null);
        AuditLog::record('integration.slack_removed', $request->user());

        return redirect()->route('integrations.index')->with('status', __('Slack webhook removed. Slack alerts will be marked skipped.'));
    }

    public function connectZoomApi(\App\Http\Requests\Integrations\ConnectZoomApiRequest $request): RedirectResponse
    {
        ZoomConnection::saveApi($request->validated('account_id'), $request->validated('client_id'), $request->validated('client_secret'));
        AuditLog::record('integration.zoom_api_saved', $request->user(), null, ['account_id' => $request->validated('account_id'), 'client_id' => $request->validated('client_id')]);

        return redirect()->route('integrations.index')->with('status', __('Zoom API credentials saved. They have not been checked yet: use "Check with Zoom".'));
    }

    /** Asks Zoom for a token to prove the three values. The only place the word "verified" can honestly appear for the API. */
    public function checkZoom(Request $request, \App\Services\Calls\ZoomApi $api): RedirectResponse
    {
        $error = $api->check();
        \App\Models\Setting::put('zoom.api_checked_at', $error === null ? now()->toIso8601String() : null);
        AuditLog::record('integration.zoom_api_checked', $request->user(), null, ['ok' => $error === null]);

        return redirect()->route('integrations.index')->with($error === null ? 'status' : 'error', $error === null ? 'Zoom accepted the credentials and issued a token.' : $error);
    }

    public function syncZoom(Request $request, \App\Services\Calls\ZoomHistorySync $sync): RedirectResponse
    {
        try {
            $r = $sync->run(7);
            \App\Models\Setting::put('zoom.last_sync_error', null);
            AuditLog::record('integration.zoom_synced', $request->user(), null, ['read' => $r['read'], 'applied' => $r['applied']]);

            return redirect()->route('integrations.index')->with('status', __('Read :read call(s) from Zoom between :from and :to.', ['read' => $r['read'], 'from' => $r['from'], 'to' => $r['to']]));
        } catch (\Throwable $e) {
            \App\Models\Setting::put('zoom.last_sync_error', mb_substr($e->getMessage(), 0, 300));

            return redirect()->route('integrations.index')->with('error', $e->getMessage());
        }
    }

    public function disconnectZoomApi(Request $request): RedirectResponse
    {
        ZoomConnection::disconnectApi();
        AuditLog::record('integration.zoom_api_removed', $request->user());

        return redirect()->route('integrations.index')->with('status', __('Zoom API credentials removed. Events by webhook still work; history and recordings do not.'));
    }

    public function disconnectZoom(Request $request): RedirectResponse
    {
        ZoomConnection::disconnect();
        AuditLog::record('integration.zoom_disconnected', $request->user());

        return redirect()->route('integrations.index')->with('status', __('Zoom disconnected. Its webhook address no longer works.'));
    }
}