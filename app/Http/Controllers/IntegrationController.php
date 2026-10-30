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
        return view('integrations.index', ['items' => $status->all(), 'labels' => IntegrationStatus::LABELS, 'webhookUrl' => route('whatsapp.receive'), 'zoomUrl' => ZoomConnection::key() ? route('zoom.webhook', ZoomConnection::key()) : null]);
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

        return redirect()->route('integrations.index')->with('status', 'WhatsApp credentials saved. They have not been checked against Meta.');
    }

    public function disconnectWhatsApp(Request $request): RedirectResponse
    {
        WhatsAppConnection::disconnect();
        AuditLog::record('integration.whatsapp_disconnected', $request->user());

        return redirect()->route('integrations.index')->with('status', 'WhatsApp disconnected. Messages are recorded only, not sent.');
    }

    public function connectZoom(ConnectZoomRequest $request): RedirectResponse
    {
        ZoomConnection::save($request->validated('secret_token'), $request->validated('account_id') ?: null);
        AuditLog::record('integration.zoom_connected', $request->user(), null, ['account_id' => $request->validated('account_id')]);

        return redirect()->route('integrations.index')->with('status', 'Zoom webhook saved. Give Zoom the address shown on this page. Nothing has been received from Zoom yet.');
    }

    public function connectZoomApi(\App\Http\Requests\Integrations\ConnectZoomApiRequest $request): RedirectResponse
    {
        ZoomConnection::saveApi($request->validated('account_id'), $request->validated('client_id'), $request->validated('client_secret'));
        AuditLog::record('integration.zoom_api_saved', $request->user(), null, ['account_id' => $request->validated('account_id'), 'client_id' => $request->validated('client_id')]);

        return redirect()->route('integrations.index')->with('status', 'Zoom API credentials saved. They have not been checked yet: use "Check with Zoom".');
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

            return redirect()->route('integrations.index')->with('status', "Read {$r['read']} call(s) from Zoom between {$r['from']} and {$r['to']}.");
        } catch (\Throwable $e) {
            \App\Models\Setting::put('zoom.last_sync_error', mb_substr($e->getMessage(), 0, 300));

            return redirect()->route('integrations.index')->with('error', $e->getMessage());
        }
    }

    public function disconnectZoomApi(Request $request): RedirectResponse
    {
        ZoomConnection::disconnectApi();
        AuditLog::record('integration.zoom_api_removed', $request->user());

        return redirect()->route('integrations.index')->with('status', 'Zoom API credentials removed. Events by webhook still work; history and recordings do not.');
    }

    public function disconnectZoom(Request $request): RedirectResponse
    {
        ZoomConnection::disconnect();
        AuditLog::record('integration.zoom_disconnected', $request->user());

        return redirect()->route('integrations.index')->with('status', 'Zoom disconnected. Its webhook address no longer works.');
    }
}