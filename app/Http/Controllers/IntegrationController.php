<?php

namespace App\Http\Controllers;

use App\Http\Requests\Integrations\ConnectWhatsAppRequest;
use App\Models\AuditLog;
use App\Services\Integrations\IntegrationStatus;
use App\Services\Messaging\WhatsAppConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One page that says what each connection really is. Everyone reads it; admins and owners connect and disconnect. HTTP only. */
class IntegrationController extends Controller
{
    public function index(IntegrationStatus $status): View
    {
        return view('integrations.index', ['items' => $status->all(), 'labels' => IntegrationStatus::LABELS, 'webhookUrl' => route('whatsapp.receive')]);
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
}
