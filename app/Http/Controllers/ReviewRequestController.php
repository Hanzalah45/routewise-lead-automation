<?php

namespace App\Http\Controllers;

use App\Actions\Leads\SendLeadEmail;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\Leads\ReviewRequests;
use App\Services\Messaging\ConversationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Asking happy customers for a review. Settings holds the review link and the wording (admins and owners). On a lead, a person asks for the review draft by
 * email or WhatsApp: it lands in the normal message box with the customer's name filled in, and only a person pressing Send sends it.
 */
class ReviewRequestController extends Controller
{
    public function settings(): View
    {
        return view('reviews.settings', ['link' => ReviewRequests::link(), 'message' => ReviewRequests::message(), 'isDefault' => blank(Setting::get('reviews.message'))]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate(['link' => ['nullable', 'string', 'max:300'], 'message' => ['nullable', 'string', 'max:800']], [], ['link' => 'review link']);
        $link = trim((string) ($data['link'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));

        if ($link !== '' && ! ReviewRequests::validLink($link)) {
            throw ValidationException::withMessages(['link' => 'Paste the full address that starts with https://, for example the link from your Google Business Profile.']);
        }
        if ($message !== '') {
            if (! str_contains($message, '{link}')) {
                throw ValidationException::withMessages(['message' => 'The message must contain {link}, or the customer would get no link.']);
            }
            if ($unknown = ReviewRequests::unknownFields($message)) {
                throw ValidationException::withMessages(['message' => 'These names in curly brackets are not known: '.implode(', ', $unknown).'. You can use '.implode(', ', array_map(fn ($k) => '{'.$k.'}', array_keys(ReviewRequests::FIELDS))).'.']);
            }
        }
        Setting::put('reviews.link', $link === '' ? null : $link);
        Setting::put('reviews.message', $message === '' ? null : $message);
        AuditLog::record('reviews.settings_saved', $request->user(), null, ['link_set' => $link !== '']);

        return redirect()->route('reviews.settings')->with('status', $link === '' ? 'Saved. With no review link, nobody can send a review request.' : 'Review settings saved.');
    }

    /** Puts a review request, ready to read and send, into the message box of the lead's page. */
    public function draft(Request $request, Lead $lead, ReviewRequests $reviews, ConversationService $conversations): RedirectResponse
    {
        $channel = $request->validate(['channel' => ['required', Rule::in(['email', 'whatsapp'])]])['channel'];
        if ($blocked = $reviews->blocker($lead)) {
            return redirect()->route('leads.show', $lead->uuid)->with('error', $blocked);
        }
        $can = $channel === 'email' ? SendLeadEmail::canEmail($lead) : $conversations->canMessage($lead);
        if (! $can) {
            return redirect()->route('leads.show', $lead->uuid)->with('error', $channel === 'email'
                ? 'This lead has no usable email address, so a review request cannot be emailed.'
                : 'This lead cannot be messaged on WhatsApp: it needs consent and a valid phone number.');
        }
        $d = $reviews->draft($lead, $request->user());

        return redirect()->to(route('leads.show', $lead->uuid).($channel === 'email' ? '#email' : '#conversation'))->with('draft', [
            'channel' => $channel, 'subject' => $channel === 'email' ? $d['subject'] : null, 'body' => $d['body'], 'label' => 'review request', 'is_ai' => false, 'note' => null, 'kind' => 'review',
        ]);
    }
}
