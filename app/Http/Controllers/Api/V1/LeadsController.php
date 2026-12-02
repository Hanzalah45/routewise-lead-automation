<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Leads\CloseLead;
use App\Actions\Leads\CreateManualLead;
use App\Actions\Leads\MarkLeadSpam;
use App\Actions\Leads\ReassignLead;
use App\Actions\Leads\ReopenLead;
use App\Actions\Leads\RescoreLead;
use App\Actions\Leads\SendLeadEmail;
use App\Actions\Leads\SetLeadTemperature;
use App\Exceptions\RuleViolation;
use App\Http\Api\Present;
use App\Http\Requests\Leads\CreateLeadRequest;
use App\Models\Lead;
use App\Models\Owner;
use App\Queries\LeadListQuery;
use App\Services\Engage\SlaService;
use App\Services\Messaging\ConversationService;
use App\Support\CurrentWorkspace;
use App\Support\RecordVisibility;
use App\Support\Say;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leads. A person's record rules apply as on screen: a member who may only see their own leads gets 404 for the others. */
class LeadsController extends ApiController
{
    public function index(Request $request, LeadListQuery $list): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:20'], 'tier' => ['nullable', Rule::in(['hot', 'warm', 'cold', 'spam'])], 'temperature' => ['nullable', Rule::in(Lead::TEMPERATURES)],
            'owner' => ['nullable', 'string', 'max:20'], 'source' => ['nullable', 'integer'], 'sla' => ['nullable', Rule::in(['breached', 'open', 'fast'])],
            'q' => ['nullable', 'string', 'max:100'], 'tag' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return $this->page($request, $list->query($filters)->orderByDesc('received_at')->orderByDesc('id'), [Present::class, 'lead']);
    }

    public function show(Lead $lead): JsonResponse
    {
        return $this->one(Present::lead($lead->load(['owner', 'source', 'tags'])));
    }

    public function store(CreateLeadRequest $request, CreateManualLead $create): JsonResponse
    {
        $lead = $create->handle($request->validated(), $request->user());

        return $this->created(Present::lead($lead->load(['owner', 'source', 'tags'])));
    }

    public function events(Request $request, Lead $lead): JsonResponse
    {
        return $this->page($request, $lead->events()->reorder('id', 'desc'), [Present::class, 'event']);
    }

    public function messages(Request $request, Lead $lead): JsonResponse
    {
        return $this->page($request, $lead->messages()->reorder('id', 'desc'), [Present::class, 'message']);
    }

    public function assign(Request $request, Lead $lead, ReassignLead $reassign, RecordVisibility $visibility, CurrentWorkspace $current): JsonResponse
    {
        abort_unless($visibility->canReassign($request->user()), 403);
        $data = $request->validate([
            'owner_id' => ['present', 'nullable', Rule::exists('owners', 'id')->where('workspace_id', $current->id())->where('active', true)],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $owner = $data['owner_id'] ? Owner::findOrFail($data['owner_id']) : null;
        $reassign->handle($lead, $owner, $request->user(), $data['reason'] ?? null);

        return $this->show($lead->refresh());
    }

    public function temperature(Request $request, Lead $lead, SetLeadTemperature $set): JsonResponse
    {
        $data = $request->validate(['temperature' => ['present', 'nullable', Rule::in(Lead::TEMPERATURES)], 'reason' => ['nullable', 'string', 'max:200']]);
        $set->handle($lead, $data['temperature'] ?: null, $data['reason'] ?? null, $request->user());

        return $this->show($lead->refresh());
    }

    public function contacted(Request $request, Lead $lead, SlaService $sla): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', 'in:call,whatsapp,email,meeting'], 'note' => ['nullable', 'string', 'max:200']]);
        if ($lead->first_response_at !== null) {
            throw RuleViolation::because('First contact was already recorded for this lead.');
        }
        $lead = $sla->markContacted($lead, $request->user()->name, $data['channel'], $data['note'] ?? null);

        return $this->show($lead);
    }

    public function note(Request $request, Lead $lead): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $event = $lead->record('note', trim($data['body']), ['by' => $request->user()->name]);

        return $this->created(Present::event($event->refresh()));
    }

    public function close(Request $request, Lead $lead, CloseLead $close): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(Lead::CLOSE_REASONS))], 'note' => ['nullable', 'string', 'max:300']]);

        return $this->show($close->handle($lead, $data['reason'], $data['note'] ?? null, $request->user()));
    }

    public function reopen(Request $request, Lead $lead, ReopenLead $reopen): JsonResponse
    {
        $reopen->handle($lead, $request->user());

        return $this->show($lead->refresh());
    }

    public function spam(Request $request, Lead $lead, MarkLeadSpam $spam): JsonResponse
    {
        $spam->handle($lead, $request->user());

        return $this->show($lead->refresh());
    }

    public function rescore(Request $request, Lead $lead, RescoreLead $rescore): JsonResponse
    {
        return $this->show($rescore->handle($lead, $request->user()));
    }

    public function email(Request $request, Lead $lead, SendLeadEmail $send): JsonResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'min:3', 'max:150'], 'body' => ['required', 'string', 'min:2', 'max:5000']]);

        return $this->created(Present::message($send->handle($lead, $data['subject'], $data['body'], $request->user())));
    }

    public function whatsapp(Request $request, Lead $lead, ConversationService $conversations): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        if (! $conversations->canMessage($lead)) {
            throw RuleViolation::because('This lead cannot be sent a WhatsApp message (no agreement, no number, or the lead is held).');
        }

        return $this->created(Present::message($conversations->sendManual($lead, $data['body'], $request->user()->name)));
    }
}
