<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Actions\Leads\CreateManualLead;
use App\Actions\Leads\MarkLeadSpam;
use App\Actions\Leads\ReassignLead;
use App\Actions\Leads\RescoreLead;
use App\Actions\Leads\SendLeadEmail;
use App\Actions\Leads\SetLeadTemperature;
use App\Http\Requests\Leads\AssignLeadRequest;
use App\Http\Requests\Leads\CreateLeadRequest;
use App\Http\Requests\Leads\LeadFilterRequest;
use App\Http\Requests\Leads\MessageRequest;
use App\Http\Requests\Leads\RecordContactRequest;
use App\Http\Requests\Leads\SendEmailRequest;
use App\Http\Requests\Leads\SetTemperatureRequest;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\User;
use App\Support\Countries;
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
    public function show(Lead $lead, ConversationService $conversations): View
    {
        $lead->load(['owner', 'source', 'attempts', 'duplicateOf']);
        // A lead with a long history must not load all of it: the newest rows are shown and the rest is one click away.
        $size = max(40, min(400, (int) request()->query('history', 40)));
        $newest = fn ($relation) => $lead->{$relation}()->reorder('id', 'desc')->limit($size)->get()->reverse()->values();
        $lead->setRelation('events', $newest('events'));
        $lead->setRelation('messages', $newest('messages'));

        $step = app(\App\Services\Engage\NextStep::class);

        return view('leads.show', [
            'lead' => $lead,
            'whyOwner' => $step->why($lead),
            'nextStep' => $step->next($lead),
            'historySize' => $size,
            'eventsTotal' => $lead->events()->count(),
            'messagesTotal' => $lead->messages()->count(),
            'followUps' => $lead->followUps()->with('owner')->where('status', 'open')->orderBy('due_at')->get(),
            'doneFollowUps' => $lead->followUps()->whereIn('status', ['done', 'cancelled'])->latest('completed_at')->limit(5)->get(),
            'time' => app(\App\Support\WorkspaceTime::class),
            'temperatureSetBy' => $lead->temperature_set_by ? User::find($lead->temperature_set_by)?->name : null,
            'canMessage' => $conversations->canMessage($lead),
            'channel' => $conversations->channel(),
            'owners' => Owner::where(fn ($q) => $q->where('active', true)->orWhere('id', $lead->owner_id))->orderBy('name')->get(),
            'duplicates' => Lead::visible()->where('duplicate_of_id', $lead->id)->orderBy('id')->get(),
            // The ids the CRM answered with; in the native CRM they are the contact's and deal's public ids, so they can be linked.
            'crmContact' => $lead->crm_contact_id ? Contact::visible()->where('uuid', $lead->crm_contact_id)->first() : null,
            'crmDeal' => $lead->crm_deal_id ? Deal::visible()->where('uuid', $lead->crm_deal_id)->first() : null,
        ]);
    }

    public function create(): View
    {
        return view('leads.create', ['owners' => Owner::where('active', true)->orderBy('name')->get(), 'countries' => Countries::all()]);
    }

    public function store(CreateLeadRequest $request, CreateManualLead $create): RedirectResponse
    {
        $lead = $create->handle($request->validated(), $request->user());

        $note = match ($lead->status) {
            Lead::STATUS_DUPLICATE => 'This person already exists, so it was linked to the earlier lead and not sent again.',
            Lead::STATUS_SPAM => 'The scoring rules flagged this as spam, so it was stored but not routed or sent to the CRM.',
            Lead::STATUS_HELD => 'Stored, but not routed: the lead is marked as not consenting.',
            default => 'Lead created.',
        };

        return redirect()->route('leads.show', $lead)->with($lead->status === Lead::STATUS_ROUTED || $lead->status === Lead::STATUS_SYNCED ? 'status' : 'notice', $note);   // a duplicate or a held lead is news, not a failure: no red box
    }

    /** A person sets or clears the Hot/Warm/Cold label. The score and the calculated tier are not touched. */
    public function temperature(SetTemperatureRequest $request, Lead $lead, SetLeadTemperature $set): RedirectResponse
    {
        $set->handle($lead, $request->validated('temperature') ?: null, $request->validated('reason'), $request->user());

        return back()->with('status', $lead->refresh()->temperature ? __('Temperature set to :temperature.', ['temperature' => __(ucfirst($lead->temperature))]) : __('Manual temperature removed.'));
    }
    /** A person emails the lead. The result says what really happened to the message. */
    public function email(SendEmailRequest $request, Lead $lead, SendLeadEmail $send): RedirectResponse
    {
        $message = $send->handle($lead, $request->validated('subject'), $request->validated('body'), $request->user());
        $this->noteReviewAsked($request, $lead, $message->status, 'email');

        return match ($message->status) {
            'failed' => back()->with('error', __('The email could not be sent: :error', ['error' => $message->error])),
            'recorded' => back()->with('error', __('The email was recorded but not delivered: the mail service in use sends nothing.')),
            default => back()->with('status', __('Email handed to the mail service.')),
        };
    }
    /**
     * A message that started as a review request counts as "asked" only if it really went out: recorded-only and failed messages do not, so a customer is
     * never marked as asked when nothing reached the mail service or WhatsApp.
     */
    private function noteReviewAsked(Request $request, Lead $lead, string $status, string $channel): void
    {
        if (! $request->boolean('review_request') || ! in_array($status, ['sent', 'delivered', 'read'], true)) {
            return;
        }
        $lead->forceFill(['review_requested_at' => now()])->save();
        $lead->record('review_requested', Say::t(':user asked for a review by :channel.', ['user' => $request->user()->name, 'channel' => $channel], words: ['channel']));
    }

    /** Suggests a reply. Nothing is sent: the text goes into the normal form for the person to change and send. */
    public function draft(Request $request, Lead $lead, \App\Services\Ai\ReplyDrafter $drafter): RedirectResponse
    {
        $channel = $request->validate(['channel' => ['required', 'in:'.implode(',', \App\Services\Ai\ReplyDrafter::CHANNELS)]])['channel'];
        $draft = $drafter->draft($lead, $channel, $request->user());
        $lead->record('draft_suggested', Say::t(':user asked for a :channel draft (:provider). Nothing was sent.', ['user' => $request->user()->name, 'channel' => $channel, 'provider' => (string) $draft['label']], words: ['channel']), ['channel' => $channel, 'provider' => $draft['label']]);
        \App\Models\AuditLog::record('lead.draft_suggested', $request->user(), $lead, ['channel' => $channel, 'provider' => $draft['label'], 'ai' => $draft['is_ai']]);

        return back()->with('draft', ['channel' => $channel] + $draft);
    }

    /** A person says they have dealt with what the lead asked, without sending anything. */
    public function handled(Request $request, Lead $lead): RedirectResponse
    {
        \App\Services\Engage\HandoverDetector::clear($lead, $request->user()->name);

        return back()->with('status', __('Marked as handled.'));
    }

    /** A plain note on the lead's history, written by a person. */
    public function note(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:1000'], 'mention' => ['nullable', 'integer']], [], ['mention' => 'teammate']);
        $me = $request->user();
        $body = trim($data['body']);

        // A note that tells a teammate is all or nothing: if they cannot be told, nothing is saved, so no one believes they were.
        $person = null;
        if (! empty($data['mention'])) {
            $person = \App\Services\Leads\Mentions::people($me)->firstWhere('id', (int) $data['mention']);
            if (! $person) {
                return back()->withInput()->with('error', __('That teammate is not in this workspace, so they were not told and the note was not saved.'));
            }
            if (! \App\Services\Leads\Mentions::canOpen($lead, $person)) {
                return back()->withInput()->with('error', __(':name cannot open this lead, so they cannot be told about it. Nothing was saved. Give the lead to them first, or choose someone else.', ['name' => $person->name]));
            }
        }

        // Anyone named with @ inside the text is told too, but only if they can open the lead; the others are named in the answer, never told.
        $told = collect($person ? [$person] : []);
        $cannot = [];
        foreach (\App\Services\Leads\Mentions::named($body, $me) as $named) {
            if ($told->contains('id', $named->id)) {
                continue;
            }
            \App\Services\Leads\Mentions::canOpen($lead, $named) ? $told->push($named) : $cannot[] = $named->name;
        }

        $lead->record('note', $body, ['by' => $me->name] + ($told->isNotEmpty() ? ['mention' => $told->pluck('name')->implode(', '), 'mention_user_id' => $told->first()->id] : []));
        foreach ($told as $who) {
            \App\Models\OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'kind' => 'mention', 'recipient' => $who->email, 'subject' => "{$me->name} mentioned you on {$lead->fullName()}",
                'body' => "{$me->name} wrote on {$lead->fullName()} and asked you to look:

\"{$body}\"

Open the lead: ".route('leads.focus', $lead->uuid)]);
            \App\Models\Mention::create(['user_id' => $who->id, 'lead_id' => $lead->id, 'by_name' => mb_substr($me->name, 0, 100), 'excerpt' => \Illuminate\Support\Str::limit($body, 280)]);
        }

        $text = $told->isEmpty() ? 'Note saved.' : 'Note saved. '.$told->pluck('name')->join(', ', ' and ').($told->count() === 1 ? ' will' : ' will all').' be told.';
        if ($cannot) {
            $text .= ' '.collect($cannot)->join(', ', ' and ').(count($cannot) === 1 ? ' cannot' : ' cannot').' open this lead, so '.(count($cannot) === 1 ? 'they were' : 'they were').' not told.';
        }

        return back()->with('status', $text);
    }

    public function retry(Request $request, Lead $lead, CrmSyncService $sync): RedirectResponse
    {
        if (! $lead->canRetry()) {
            return back()->with('error', __('This lead is not waiting on a CRM sync.'));
        }
        $lead = $sync->retryNow($lead, $request->user()->name);

        return $lead->status === Lead::STATUS_SYNCED
            ? back()->with('status', __('Saved to the CRM.'))
            : back()->with('error', __('The CRM still failed: :last_error', ['last_error' => $lead->last_error]));
    }

    public function assign(AssignLeadRequest $request, Lead $lead, ReassignLead $reassign): RedirectResponse
    {
        $owner = $request->validated('owner_id') ? Owner::findOrFail($request->validated('owner_id')) : null;

        if (! $reassign->handle($lead, $owner, $request->user(), $request->validated('reason'))) {
            return back()->with('error', __('Owner changed, but the CRM update failed. It will not be retried automatically.'));
        }

        return back()->with('status', $owner ? __('Assigned to :name.', ['name' => $owner->name]) : __('Lead unassigned.'));
    }

    public function spam(Request $request, Lead $lead, MarkLeadSpam $markSpam): RedirectResponse
    {
        $markSpam->handle($lead, $request->user());

        return back()->with('status', __('Marked as spam.'));
    }

    public function rescore(Request $request, Lead $lead, RescoreLead $rescore): RedirectResponse
    {
        $lead = $rescore->handle($lead, $request->user());

        return back()->with('status', __('Score is now :score (:tier).', ['score' => $lead->score, 'tier' => $lead->tier]));
    }

    /** A person records the first real contact: stops the response clock. */
    public function contacted(RecordContactRequest $request, Lead $lead, SlaService $sla): RedirectResponse
    {
        if ($lead->first_response_at !== null) {
            return back()->with('error', __('First contact was already recorded for this lead.'));
        }
        $lead = $sla->markContacted($lead, $request->user()->name, $request->validated('channel'), $request->validated('note'));

        return back()->with('status', $lead->sla_status === 'met' ? __('First contact recorded within the deadline.') : __('First contact recorded (after the deadline).'));
    }

    /** Reads the message (and any replies) again, for example after switching the AI provider. */
    public function requalify(Lead $lead, LeadQualifier $qualifier): RedirectResponse
    {
        $qualifier->qualify($lead, $lead->messages()->where('direction', 'in')->pluck('body')->all());

        return back()->with('status', __('Qualification updated (:ai_provider).', ['ai_provider' => $lead->refresh()->ai_provider]));
    }

    /** An agent writes to the lead on WhatsApp (recorded only, unless the WhatsApp Cloud API is configured). */
    public function message(MessageRequest $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        if (! $conversations->canMessage($lead)) {
            return back()->with('error', __('This lead cannot be messaged: it needs consent and a valid phone number.'));
        }
        $message = $conversations->sendManual($lead, $request->validated('body'), $request->user()->name);
        $this->noteReviewAsked($request, $lead, $message->status, 'WhatsApp');

        if ($message->status === 'failed') {
            return back()->with('error', __('The message could not be sent: :error', ['error' => $message->error]));
        }

        return in_array($message->status, ['sent', 'delivered', 'read'], true)
            ? back()->with('status', __('Message sent.'))
            : back()->with('error', __('The message was recorded but not delivered: WhatsApp is not connected, so nothing was sent. It does not count as first contact.'));
    }

    /** Demo helper: records a reply "from the lead" so the conversation and re-qualification can be tried without WhatsApp. */
    public function simulateReply(MessageRequest $request, Lead $lead, ConversationService $conversations): RedirectResponse
    {
        if (! $conversations->channel()->isSimulated() || ! $conversations->canMessage($lead)) {
            return back()->with('error', __('Replies can only be simulated for a messageable lead while the channel is simulated.'));
        }
        $conversations->recordInbound($lead, $request->validated('body'));

        return back()->with('status', __('Reply recorded and the lead was read again.'));
    }
}
