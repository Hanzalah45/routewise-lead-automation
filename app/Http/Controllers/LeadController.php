<?php

namespace App\Http\Controllers;

use App\Actions\Leads\MarkLeadSpam;
use App\Actions\Leads\ReassignLead;
use App\Actions\Leads\RescoreLead;
use App\Http\Requests\Leads\AssignLeadRequest;
use App\Http\Requests\Leads\LeadFilterRequest;
use App\Http\Requests\Leads\MessageRequest;
use App\Http\Requests\Leads\RecordContactRequest;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Queries\LeadListQuery;
use App\Services\Ai\LeadQualifier;
use App\Services\Crm\CrmSyncService;
use App\Services\Engage\SlaService;
use App\Services\Messaging\ConversationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** HTTP only: read the request, call the service or action that holds the rule, answer with a redirect or a view. */
class LeadController extends Controller
{
    public function index(LeadFilterRequest $request, LeadListQuery $list): View
    {
        $counts = $list->statusCounts();

        return view('leads.index', [
            'leads' => $list->page($request->validated()),
            'counts' => $counts,
            'attention' => $list->attention($counts),
            'total' => $counts->sum(),
            'sources' => LeadSource::orderBy('name')->get(),
            'owners' => Owner::orderBy('name')->get(),
        ]);
    }

    public function show(Lead $lead, ConversationService $conversations): View
    {
        $lead->load(['owner', 'source', 'events', 'attempts', 'duplicateOf', 'messages']);

        return view('leads.show', [
            'lead' => $lead,
            'canMessage' => $conversations->canMessage($lead),
            'channel' => $conversations->channel(),
            'owners' => Owner::where('active', true)->orderBy('name')->get(),
            'duplicates' => Lead::where('duplicate_of_id', $lead->id)->orderBy('id')->get(),
            // The ids the CRM answered with; in the native CRM they are the contact's and deal's public ids, so they can be linked.
            'crmContact' => $lead->crm_contact_id ? Contact::where('uuid', $lead->crm_contact_id)->first() : null,
            'crmDeal' => $lead->crm_deal_id ? Deal::where('uuid', $lead->crm_deal_id)->first() : null,
        ]);
    }

    public function retry(Request $request, Lead $lead, CrmSyncService $sync): RedirectResponse
    {
        if (! $lead->canRetry()) {
            return back()->with('error', 'This lead is not waiting on a CRM sync.');
        }
        $lead = $sync->retryNow($lead, $request->user()->name);

        return $lead->status === Lead::STATUS_SYNCED
            ? back()->with('status', 'Saved to the CRM.')
            : back()->with('error', 'The CRM still failed: '.$lead->last_error);
    }

    public function assign(AssignLeadRequest $request, Lead $lead, ReassignLead $reassign): RedirectResponse
    {
        $owner = $request->validated('owner_id') ? Owner::findOrFail($request->validated('owner_id')) : null;

        if (! $reassign->handle($lead, $owner, $request->user())) {
            return back()->with('error', 'Owner changed, but the CRM update failed. It will not be retried automatically.');
        }

        return back()->with('status', $owner ? "Assigned to {$owner->name}." : 'Lead unassigned.');
    }

    public function spam(Request $request, Lead $lead, MarkLeadSpam $markSpam): RedirectResponse
    {
        $markSpam->handle($lead, $request->user());

        return back()->with('status', 'Marked as spam.');
    }

    public function rescore(Request $request, Lead $lead, RescoreLead $rescore): RedirectResponse
    {
        $lead = $rescore->handle($lead, $request->user());

        return back()->with('status', "Score is now {$lead->score} ({$lead->tier}).");
    }

    /** A person records the first real contact: stops the response clock. */
    public function contacted(RecordContactRequest $request, Lead $lead, SlaService $sla): RedirectResponse
    {
        if ($lead->first_response_at !== null) {
            return back()->with('error', 'First contact was already recorded for this lead.');
        }
        $lead = $sla->markContacted($lead, $request->user()->name, $request->validated('channel'), $request->validated('note'));

        return back()->with('status', $lead->sla_status === 'met' ? 'First contact recorded within the deadline.' : 'First contact recorded (after the deadline).');
    }

    /** Reads the message (and any replies) again, for example after switching the AI provider. */
    public function requalify(Lead $lead, LeadQualifier $qualifier): RedirectResponse
    {
        $qualifier->qualify($lead, $lead->messages()->where('direction', 'in')->pluck('body')->all());

        return back()->with('status', 'Qualification updated ('.$lead->refresh()->ai_provider.').');
    }

    /** An agent writes to the lead on WhatsApp (recorded only, unless the WhatsApp Cloud API is configured). */
    public function message(MessageRequest $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        if (! $conversations->canMessage($lead)) {
            return back()->with('error', 'This lead cannot be messaged: it needs consent and a valid phone number.');
        }
        $message = $conversations->sendManual($lead, $request->validated('body'), $request->user()->name);

        return $message->status === 'failed'
            ? back()->with('error', 'The message could not be sent: '.$message->error)
            : back()->with('status', 'Message sent.');
    }

    /** Demo helper: records a reply "from the lead" so the conversation and re-qualification can be tried without WhatsApp. */
    public function simulateReply(MessageRequest $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        if (! $conversations->channel()->isSimulated() || ! $conversations->canMessage($lead)) {
            return back()->with('error', 'Replies can only be simulated for a messageable lead while the channel is simulated.');
        }
        $conversations->recordInbound($lead, $request->validated('body'));

        return back()->with('status', 'Reply recorded and the lead was read again.');
    }
}
