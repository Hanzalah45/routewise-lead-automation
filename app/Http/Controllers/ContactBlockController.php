<?php

namespace App\Http\Controllers;

use App\Actions\Leads\DoNotContact;
use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Models\Lead;
use App\Services\Leads\LeadNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The do-not-contact list (Settings) and the two buttons on a lead page: "Do not contact" and "Allow contact again". */
class ContactBlockController extends Controller
{
    public function index(): View
    {
        return view('contact-blocks.index', [
            'blocks' => ContactBlock::orderByDesc('id')->paginate(\App\Support\Paging::size())->withQueryString(),
            'total' => ContactBlock::count(),
        ]);
    }

    public function store(Request $request, DoNotContact $dnc, LeadNormalizer $normalizer): RedirectResponse
    {
        $data = $request->validate(['value' => ['required', 'string', 'max:254'], 'reason' => ['nullable', 'string', 'max:200']], ['value.required' => __('Type an email address or a phone number.')]);
        $raw = trim($data['value']);
        if (str_contains($raw, '@')) {
            $n = $normalizer->normalise(['email' => $raw]);
            $kind = 'email';
            $value = $n['email_normalized'] ?? null;
        } else {
            $n = $normalizer->normalise(['phone' => $raw]);
            $kind = 'phone';
            $value = $n['phone_e164'] ?? null;
        }
        if (blank($value)) {
            return back()->withInput()->with('error', __('That is not a valid email address or phone number. Phone numbers need the country code, for example +44 7700 900123.'));
        }
        if (ContactBlock::where('kind', $kind)->where('value', $value)->exists()) {
            return back()->with('status', 'That '.$kind.' is already on the list.');
        }
        $marked = $dnc->blockValue($kind, $value, $data['reason'] ?? null, $request->user());

        return back()->with('status', 'Added. '.($marked ? "{$marked} existing ".($marked === 1 ? 'lead was' : 'leads were').' marked as not to be contacted. ' : '').'A new enquiry from this '.$kind.' will be kept but held.');
    }

    public function destroy(Request $request, ContactBlock $block): RedirectResponse
    {
        AuditLog::record('contact_block.removed', $request->user(), null, ['kind' => $block->kind]);
        $block->delete();

        return back()->with('status', __('Removed from the list. New enquiries from it are handled normally again. Leads already marked stay as they are until you press "Allow contact again" on them.'));
    }

    public function block(Request $request, Lead $lead, DoNotContact $dnc): RedirectResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $marked = $dnc->block($lead, $request->user(), $request->input('reason'));

        return back()->with('status', ($marked > 1 ? __('Done. This person will not be contacted from HizFlow (:count of their leads marked).', ['count' => $marked]) : __('Done. This person will not be contacted from HizFlow.')));
    }

    public function allow(Request $request, Lead $lead, DoNotContact $dnc): RedirectResponse
    {
        $dnc->allow($lead, $request->user());

        return back()->with('status', __('Taken off the do-not-contact list.'));
    }
}
