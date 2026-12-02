<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Actions\Calls\LogCallOutcome;
use App\Http\Api\PresentExtras;
use App\Http\Controllers\CallController;
use App\Models\CallRecord;
use App\Support\WorkspaceTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Calls the phone provider reported. A person reads only the calls they may read on screen; the others answer 404. */
class CallsController extends ExtrasController
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['tab' => ['nullable', Rule::in(array_keys(CallController::TABS))], 'lead' => ['nullable', 'string', 'max:36']]);
        $tab = $f['tab'] ?? 'all';
        abort_if($tab === 'unmatched' && ! $request->user()->can('review'), 403);

        $query = CallRecord::visible()->with('lead')->orderByRaw('coalesce(started_at, created_at) desc')->orderByDesc('id')
            ->when($f['lead'] ?? null, fn ($q, $uuid) => $q->whereHas('lead', fn ($l) => $l->where('leads.uuid', $uuid)));
        match ($tab) {
            'unmatched' => $query->whereNull('lead_id'),
            'unreviewed' => $query->where('review_status', 'unreviewed')->whereNotNull('lead_id')->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail']),
            default => null,
        };

        return $this->page($request, $query, [PresentExtras::class, 'call']);
    }

    public function show(CallRecord $call): JsonResponse
    {
        return $this->one(PresentExtras::call($call));
    }

    /** A time without a zone is read as the workspace's own time. */
    public function outcome(Request $request, CallRecord $call, WorkspaceTime $time, LogCallOutcome $log): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'string', Rule::in(array_keys(CallRecord::OUTCOMES))],
            'note' => ['nullable', 'string', 'max:500'],
            'callback_at' => ['nullable', 'date', 'before:2037-12-31'],
        ]);
        $log->handle($call, $request->user(), $data['outcome'], $data['note'] ?? null, filled($data['callback_at'] ?? null) ? $time->parse($data['callback_at']) : null);

        return $this->show($call->refresh());
    }

    public function attach(Request $request, CallRecord $call, CallController $screen): JsonResponse
    {
        $data = $request->validate(['lead_id' => ['required', 'string', 'max:36']]);
        $request->merge(['lead' => $data['lead_id']]);
        $this->screen(fn () => $screen->attach($request, $call));

        return $this->show($call->refresh());
    }
}
