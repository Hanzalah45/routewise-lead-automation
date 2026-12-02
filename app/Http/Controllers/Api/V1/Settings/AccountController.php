<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Api\Present;
use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\AuditLog;
use App\Queries\AuditTrail;
use App\Services\Billing\Entitlements;
use App\Services\Booking\BookingSettings;
use App\Support\CurrentWorkspace;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Read-only things for owners and admins: the audit log, the plan and the booking page rules. */
class AccountController extends ApiController
{
    public function auditLog(Request $request, AuditTrail $trail): JsonResponse
    {
        $data = $request->validate(['area' => ['nullable', 'string', 'max:40'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        try {
            $page = $trail->page((string) ($data['area'] ?? ''), (int) ($data['per_page'] ?? 25));
        } catch (HttpResponseException) {   // the screen's list redirects past the last page; an API says so instead
            throw ValidationException::withMessages(['page' => 'That page does not exist.']);
        }

        return $this->paged($page, fn (AuditLog $e) => PresentSettings::auditEntry($e));
    }

    public function plan(CurrentWorkspace $current, Entitlements $entitlements): JsonResponse
    {
        $workspace = $current->require();

        return $this->one([
            'key' => $workspace->plan, 'name' => $entitlements->plan($workspace)['name'], 'read_only' => $workspace->isReadOnly(),
            'trial_ends_at' => Present::time($workspace->trial_ends_at), 'trial_days_left' => $workspace->trialDaysLeft(),
            'features' => collect(config('plans.feature_labels'))->keys()->mapWithKeys(fn ($f) => [$f => $entitlements->allows($f, $workspace)])->all(),
            'usage' => $entitlements->report($workspace),
        ]);
    }

    public function booking(BookingSettings $s, CurrentWorkspace $current): JsonResponse
    {
        return $this->one([
            'enabled' => $s->enabled(), 'url' => route('book.page', $current->require()->slug), 'title' => $s->title(), 'intro' => $s->intro(), 'where' => $s->where(),
            'minutes' => $s->minutes(), 'notice_hours' => $s->noticeHours(), 'days_ahead' => $s->daysAhead(), 'capacity' => $s->capacity(), 'hours' => $s->hours(),
        ]);
    }
}
