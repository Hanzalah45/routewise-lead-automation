<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Leads\DoNotContact;
use App\Exceptions\RuleViolation;
use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Services\Leads\LeadNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The do-not-contact list. */
class DoNotContactController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, ContactBlock::orderByDesc('id'), [PresentSettings::class, 'contactBlock']);
    }

    /** 201 when added, 200 when it was on the list already. */
    public function store(Request $request, DoNotContact $dnc, LeadNormalizer $normalizer): JsonResponse
    {
        $data = $request->validate(['value' => ['required', 'string', 'max:254'], 'reason' => ['nullable', 'string', 'max:200']]);
        $raw = trim($data['value']);
        [$kind, $value] = str_contains($raw, '@')
            ? ['email', $normalizer->normalise(['email' => $raw])['email_normalized'] ?? null]
            : ['phone', $normalizer->normalise(['phone' => $raw])['phone_e164'] ?? null];
        if (blank($value)) {
            throw RuleViolation::onField('value', __('That is not a valid email address or phone number. Phone numbers need the country code, for example +44 7700 900123.'));
        }

        $existing = ContactBlock::where('kind', $kind)->where('value', $value)->first();
        $marked = $existing ? 0 : $dnc->blockValue($kind, $value, $data['reason'] ?? null, $request->user());
        $block = $existing ?? ContactBlock::where('kind', $kind)->where('value', $value)->firstOrFail();

        return $this->one(PresentSettings::contactBlock($block) + ['leads_marked' => $marked], $existing ? 200 : 201);
    }

    public function destroy(Request $request, ContactBlock $block): JsonResponse
    {
        AuditLog::record('contact_block.removed', $request->user(), null, ['kind' => $block->kind]);
        $block->delete();

        return $this->done('Removed from the list. New enquiries from it are handled normally again. Leads already marked stay as they are.');
    }
}
