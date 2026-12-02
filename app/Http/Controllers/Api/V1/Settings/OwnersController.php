<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\OwnerController;
use App\Models\Owner;
use App\Support\RecordVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lead owners. Changes are checked by the same rules as the web form (OwnerController). */
class OwnersController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $admin = $request->user()->isAdmin();

        return $this->page($request, Owner::orderByDesc('active')->orderBy('name')->orderBy('id'), fn (Owner $o) => PresentSettings::owner($o, $admin));
    }

    public function show(Request $request, Owner $owner): JsonResponse
    {
        return $this->one(PresentSettings::owner($owner, $request->user()->isAdmin()));
    }

    public function store(Request $request, RecordVisibility $visibility): JsonResponse
    {
        $owner = Owner::create($this->validated($request) + ['active' => true]);
        $visibility->flush();

        return $this->created(PresentSettings::owner($owner->refresh(), true));
    }

    /** Only the fields sent change. */
    public function update(Request $request, Owner $owner, RecordVisibility $visibility): JsonResponse
    {
        $request->validate(['active' => ['sometimes', 'boolean']]);
        $keepAway = ! $request->has('away_until');
        $keepWhatsApp = ! $request->hasAny(['whatsapp_number', 'whatsapp_allowed']);

        // The web form always sends every field, so what was left out is filled in from the record before its rules run.
        $current = ['name' => $owner->name, 'email' => $owner->email, 'capacity_per_day' => $owner->capacity_per_day, 'regions' => $owner->regions, 'segments' => $owner->segments];
        if (! $keepWhatsApp) {
            $current += ['whatsapp_number' => $owner->whatsapp_e164, 'whatsapp_allowed' => $owner->canGetWhatsAppAlerts()];
        }
        $request->merge(array_diff_key($current, $request->all()));

        $data = $this->validated($request, $owner);
        if ($keepAway) {
            unset($data['away_until']);
        }
        if ($keepWhatsApp) {
            unset($data['whatsapp_e164'], $data['whatsapp_consent_at'], $data['whatsapp_consent_by'], $data['whatsapp_opted_out_at']);
        }
        $owner->update($data + ['active' => $request->has('active') ? $request->boolean('active') : $owner->active]);
        $visibility->flush();

        return $this->one(PresentSettings::owner($owner->refresh(), true));
    }

    /** The web controller's own (private) checks, so the two can never disagree. */
    private function validated(Request $request, ?Owner $owner = null): array
    {
        return (fn () => $this->validated($request, $owner))->call(app(OwnerController::class));
    }
}
