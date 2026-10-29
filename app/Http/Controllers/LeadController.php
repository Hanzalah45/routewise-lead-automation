<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Services\Crm\CrmGateway;
use App\Services\Crm\CrmException;
use App\Services\Crm\CrmSyncService;
use App\Services\Ai\LeadQualifier;
use App\Services\Engage\SlaService;
use App\Services\Messaging\ConversationService;
use App\Services\Leads\LeadNormalizer;
use App\Services\Leads\LeadScorer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $q = Lead::with(['owner', 'source']);

        if ($status = $request->query('status')) {
            $status === 'attention'
                ? $q->whereIn('status', [Lead::STATUS_DEAD, Lead::STATUS_RETRYING, Lead::STATUS_HELD])
                : $q->where('status', $status);
        }
        if ($tier = $request->query('tier')) {
            $q->where('tier', $tier);
        }
        if ($source = $request->query('source')) {
            $q->where('lead_source_id', $source);
        }
        if ($owner = $request->query('owner')) {
            $owner === 'none' ? $q->whereNull('owner_id') : $q->where('owner_id', $owner);
        }
        if ($sla = $request->query('sla')) {
            match ($sla) {
                'breached' => $q->where('sla_status', 'breached'),
                'open' => $q->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached']),
                'fast' => $q->where('fast_track', true),
                default => null,
            };
        }
        if ($term = trim((string) $request->query('q'))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('uuid', 'like', $like));
        }

        $counts = Lead::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('leads.index', [
            'leads' => $q->orderByDesc('received_at')->orderByDesc('id')->paginate(15)->withQueryString(),
            'counts' => $counts,
            'attention' => ($counts[Lead::STATUS_DEAD] ?? 0) + ($counts[Lead::STATUS_RETRYING] ?? 0) + ($counts[Lead::STATUS_HELD] ?? 0),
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
        ]);
    }

    public function retry(Request $request, Lead $lead, CrmSyncService $sync): RedirectResponse
    {
        if (! $lead->canRetry()) {
            return back()->with('error', 'This lead is not waiting on a CRM sync.');
        }
        $lead = $sync->retryNow($lead, $request->user()->name);

        return back()->with($lead->status === Lead::STATUS_SYNCED ? 'status' : 'error', $lead->status === Lead::STATUS_SYNCED
            ? 'Saved to the CRM.'
            : 'The CRM still failed: '.$lead->last_error);
    }

    public function assign(Request $request, Lead $lead, CrmGateway $crm): RedirectResponse
    {
        $data = $request->validate(['owner_id' => ['nullable', 'exists:owners,id']]);
        $owner = $data['owner_id'] ? Owner::findOrFail($data['owner_id']) : null;

        $lead->update(['owner_id' => $owner?->id]);
        $lead->record('reassigned', $owner ? "Reassigned to {$owner->name} by {$request->user()->name}." : "Unassigned by {$request->user()->name}.");
        if ($owner && $lead->first_response_at === null) {
            app(SlaService::class)->start($lead->refresh(), now(), true);   // the new owner gets a fresh response window
        }

        if ($lead->crm_contact_id) {
            try {
                $crm->upsertContact($lead->refresh()->load('owner', 'source'));
                $lead->record('crm_owner_updated', 'CRM contact owner updated.');
            } catch (CrmException $e) {
                $lead->record('crm_owner_update_failed', 'Owner changed here, but the CRM update failed: '.$e->getMessage());

                return back()->with('error', 'Owner changed, but the CRM update failed. It will not be retried automatically.');
            }
        }

        return back()->with('status', $owner ? "Assigned to {$owner->name}." : 'Lead unassigned.');
    }

    public function spam(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update(['status' => Lead::STATUS_SPAM, 'tier' => 'spam', 'next_retry_at' => null]);
        $lead->record('spam', "Marked as spam by {$request->user()->name}. It stays in the CRM if it was already synced.");

        return back()->with('status', 'Marked as spam.');
    }

    public function rescore(Request $request, Lead $lead, LeadNormalizer $normalizer, LeadScorer $scorer): RedirectResponse
    {
        $result = $scorer->score($normalizer->normalise($lead->raw_payload ?? []));
        $before = $lead->score;
        $lead->update(['score' => $result['score'], 'tier' => $result['spam'] ? 'spam' : $result['tier'], 'score_breakdown' => $result['breakdown']]);
        $lead->record('rescored', "Re-scored by {$request->user()->name}: {$before} to {$lead->score}.");

        return back()->with('status', "Score is now {$lead->score} ({$lead->tier}).");
    }

    /** A person records the first real contact: stops the response clock. */
    public function contacted(Request $request, Lead $lead, SlaService $sla): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', 'in:call,whatsapp,email,meeting'], 'note' => ['nullable', 'string', 'max:200']]);
        if ($lead->first_response_at !== null) {
            return back()->with('error', 'First contact was already recorded for this lead.');
        }
        $lead = $sla->markContacted($lead, $request->user()->name, $data['channel'], $data['note'] ?? null);

        return back()->with('status', $lead->sla_status === 'met' ? 'First contact recorded within the deadline.' : 'First contact recorded (after the deadline).');
    }

    /** Reads the message (and any replies) again, for example after switching the AI provider. */
    public function requalify(Request $request, Lead $lead, LeadQualifier $qualifier): RedirectResponse
    {
        $qualifier->qualify($lead, $lead->messages()->where('direction', 'in')->pluck('body')->all());

        return back()->with('status', 'Qualification updated ('.$lead->refresh()->ai_provider.').');
    }

    /** An agent writes to the lead on WhatsApp (recorded only, unless the WhatsApp Cloud API is configured). */
    public function message(Request $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        if (! $conversations->canMessage($lead)) {
            return back()->with('error', 'This lead cannot be messaged: it needs consent and a valid phone number.');
        }
        $message = $conversations->sendManual($lead, $data['body'], $request->user()->name);

        return back()->with($message->status === 'failed' ? 'error' : 'status', $message->status === 'failed' ? 'The message could not be sent: '.$message->error : 'Message sent.');
    }

    /** Demo helper: records a reply "from the lead" so the conversation and re-qualification can be tried without WhatsApp. */
    public function simulateReply(Request $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        if (! $conversations->channel()->isSimulated() || ! $conversations->canMessage($lead)) {
            return back()->with('error', 'Replies can only be simulated for a messageable lead while the channel is simulated.');
        }
        $conversations->recordInbound($lead, $data['body']);

        return back()->with('status', 'Reply recorded and the lead was read again.');
    }}
