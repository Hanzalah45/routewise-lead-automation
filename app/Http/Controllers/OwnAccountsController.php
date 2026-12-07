<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Integrations\AiConnection;
use App\Services\Integrations\MetaApp;
use App\Services\Integrations\WorkspaceMail;
use App\Services\Messaging\WhatsAppConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/** A company's own accounts with outside services: Meta app, email, AI. Admins and owners only (the routes say so). No secret is ever shown or logged. */
class OwnAccountsController extends Controller
{
    public function saveMetaApp(Request $request): RedirectResponse
    {
        $data = $request->validate(['app_secret' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16,128}$/']], ['app_secret.regex' => __('Copy the App secret exactly as Meta shows it: letters and digits only.')]);
        MetaApp::save($data['app_secret']);
        AuditLog::record('integration.meta_app_saved', $request->user());

        return $this->back('own-meta', __('Meta app saved. Copy the two addresses and the verify token below into your Meta app. Nothing has been received yet.'));
    }

    public function removeMetaApp(Request $request): RedirectResponse
    {
        MetaApp::disconnect();
        AuditLog::record('integration.meta_app_removed', $request->user());

        return $this->back('own-meta', __('Your Meta app was removed. Its addresses no longer work.'));
    }

    public function saveMail(Request $request): RedirectResponse
    {
        $stored = WorkspaceMail::settings();
        $data = $request->validate([
            'host' => ['required', 'string', 'max:190'], 'port' => ['required', 'integer', Rule::in(WorkspaceMail::PORTS)], 'username' => ['required', 'string', 'max:190'],
            // The saved password may be left alone only while it still goes to the same server and account.
            'password' => [WorkspaceMail::configured() && strtolower((string) $request->input('host')) === $stored['host'] && $request->input('username') === $stored['username'] ? 'nullable' : 'required', 'string', 'max:500'],
            'from_address' => ['required', 'email', 'max:190'], 'from_name' => ['nullable', 'string', 'max:80', 'not_regex:/[\r\n<>]/'],
        ]);
        if ($why = WorkspaceMail::problem($data['host'], (int) $data['port'])) {
            return redirect(route('integrations.index').'#own-mail')->withErrors(['host' => $why])->withInput($request->except('password'));
        }
        WorkspaceMail::save($data['host'], (int) $data['port'], $data['username'], $data['password'] ?? null, $data['from_address'], $data['from_name'] ?? null);
        AuditLog::record('integration.mail_saved', $request->user(), null, ['host' => strtolower($data['host']), 'from' => $data['from_address']]);

        return $this->back('own-mail', __('Your email account is saved. It has not been tried yet: press "Send me a test email".'));
    }

    public function removeMail(Request $request): RedirectResponse
    {
        WorkspaceMail::disconnect();
        AuditLog::record('integration.mail_removed', $request->user());

        return $this->back('own-mail', __('Your email account was removed. Emails use the HizFlow server\'s service again.'));
    }

    public function saveAi(Request $request): RedirectResponse
    {
        $data = $request->validate(['provider' => ['required', Rule::in(array_keys(AiConnection::PROVIDERS))], 'key' => ['required', 'string', 'min:20', 'max:300', 'regex:/^[A-Za-z0-9_\-]+$/'], 'agree' => ['accepted']],
            ['agree.accepted' => __('Tick the box to agree that lead text is sent to this AI service.')]);
        AiConnection::save($data['provider'], $data['key']);
        AuditLog::record('integration.ai_saved', $request->user(), null, ['provider' => $data['provider']]);

        return $this->back('own-ai', __('AI key saved. It has not been checked yet: press "Check the key".'));
    }

    public function checkAi(Request $request): RedirectResponse
    {
        $error = AiConnection::check();
        Setting::put('ai.checked_at', $error === null ? now()->toIso8601String() : null);
        AuditLog::record('integration.ai_checked', $request->user(), null, ['ok' => $error === null]);

        return $this->back('own-ai', $error ?? __('The AI service accepted the key.'), $error === null);
    }

    public function removeAi(Request $request): RedirectResponse
    {
        AiConnection::disconnect();
        AuditLog::record('integration.ai_removed', $request->user());

        return $this->back('own-ai', __('Your AI key was removed.'));
    }

    /** Asks Meta what number the saved token and phone number ID belong to. Reads only; nothing is sent to anyone. */
    public function checkWhatsApp(Request $request): RedirectResponse
    {
        abort_unless(WhatsAppConnection::isConnected(), 404);
        try {
            $r = Http::withToken((string) WhatsAppConnection::token())->timeout(10)->acceptJson()
                ->get(rtrim((string) config('routewise.messaging.whatsapp.api_url'), '/').'/'.rawurlencode((string) WhatsAppConnection::phoneNumberId()), ['fields' => 'display_phone_number,verified_name']);
            $ok = $r->successful() && filled($r->json('display_phone_number'));
            $message = $ok ? __('Meta confirmed the number :number (:name).', ['number' => (string) $r->json('display_phone_number'), 'name' => (string) ($r->json('verified_name') ?: '—')])
                : __('Meta did not accept the saved details (answer :status). Check the Phone number ID and the access token.', ['status' => $r->status()]);
        } catch (\Throwable) {
            $ok = false;
            $message = __('Meta could not be reached. Try again in a moment.');
        }
        AuditLog::record('integration.whatsapp_checked', $request->user(), null, ['ok' => $ok]);

        return $this->back('whatsapp', $message, $ok);
    }

    private function back(string $anchor, string $message, bool $ok = true): RedirectResponse
    {
        return redirect(route('integrations.index').'#'.$anchor)->with($ok ? 'status' : 'error', $message);
    }
}
