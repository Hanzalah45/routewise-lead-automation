@extends('layouts.app')
@section('title', $lead->fullName())

@section('content')
@php($canRetry = $lead->canRetry())
<nav aria-label="breadcrumb" class="mb-2"><a href="{{ route('leads.index') }}" class="fs-sm text-muted-2"><i class="bi bi-arrow-left me-1"></i>All leads</a></nav>

<div class="page-head">
    <div class="d-flex gap-3 align-items-center">
        <span class="avatar lg">{{ strtoupper(mb_substr($lead->first_name ?: ($lead->email ?? '?'), 0, 1)) }}{{ strtoupper(mb_substr($lead->last_name ?? '', 0, 1)) }}</span>
        <div>
            <h1 class="mb-1">{{ $lead->fullName() }}</h1>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <x-tier :tier="$lead->tier"/><x-status :status="$lead->status"/>
                <span class="text-muted-2 fs-sm">{{ collect([$lead->job_title, $lead->company])->filter()->implode(' at ') ?: 'No company given' }}</span>
            </div>
        </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @if($canRetry)
            <form method="post" action="{{ route('leads.retry', $lead) }}" data-busy="Retrying">@csrf<button class="btn btn-accent btn-sm" type="submit"><i class="bi bi-arrow-repeat me-1"></i>Retry CRM sync</button></form>
        @endif
        <form method="post" action="{{ route('leads.rescore', $lead) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-calculator me-1"></i>Re-score</button></form>
        @unless($lead->status === 'spam')
            <form method="post" action="{{ route('leads.spam', $lead) }}" data-confirm="This lead will be marked as spam and removed from the retry queue. It stays in the CRM if it was already saved there." data-confirm-title="Mark as spam?" data-confirm-ok="Mark as spam">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-slash-circle me-1"></i>Mark as spam</button></form>
        @endunless
    </div>
</div>

@if($lead->handover_at)
    <div class="notice mb-3 d-flex justify-content-between align-items-center gap-3 flex-wrap" role="alert">
        <div><b>Needs a person.</b> {{ $lead->handover_reason }}. Flagged {{ $lead->handover_at->diffForHumans() }}. Routewise does not reply to this on its own.</div>
        @if(auth()->user()->canAct())<form method="post" action="{{ route('leads.handled', $lead) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Mark as handled</button></form>@endif
    </div>
@endif

@if($lead->status === 'dead')
    <div class="demo-banner" style="background:var(--bad-bg);border-color:#f1c4bd;color:#7c231a" role="alert"><i class="bi bi-x-octagon-fill"></i><div><strong>This lead is not in the CRM.</strong> {{ $lead->last_error }} Fix the cause, then use <b>Retry CRM sync</b>.</div></div>
@elseif($lead->status === 'retrying')
    <div class="demo-banner" role="status"><i class="bi bi-arrow-repeat"></i><div><strong>Waiting to retry.</strong> Attempt {{ $lead->sync_attempts }} of {{ config('routewise.crm.max_attempts') }} failed: {{ $lead->last_error }} Next attempt {{ $lead->next_retry_at?->diffForHumans() }}.</div></div>
@elseif($lead->status === 'held')
    <div class="demo-banner" role="note"><i class="bi bi-hand-index-thumb"></i><div><strong>Held.</strong> This person did not consent to be contacted, so the lead is stored but never routed or sent to the CRM.</div></div>
@elseif($lead->status === 'duplicate' && $lead->duplicateOf)
    <div class="demo-banner sim-note" role="note"><i class="bi bi-files"></i><div><strong>Duplicate.</strong> Same person as <a href="{{ route('leads.show', $lead->duplicateOf) }}">{{ $lead->duplicateOf->fullName() }}</a>. It was not sent to the CRM again.</div></div>
@endif

<div class="row g-3">
    <div class="col-xl-7">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Contact</h2><span class="mono text-muted-2">{{ $lead->uuid }}</span></div>
            <div class="panel-body">
                <dl class="kv">
                    <dt>Email</dt><dd>{{ $lead->email ?? '—' }} @if($lead->is_free_email)<span class="tag ms-1">personal provider</span>@endif @if($lead->company_domain)<span class="tag ok ms-1">company domain</span>@endif</dd>
                    <dt>Phone</dt><dd>{{ $lead->phone ?? '—' }} @if($lead->phone_e164)<span class="mono text-muted-2 ms-1">{{ $lead->phone_e164 }}</span>@elseif($lead->phone)<span class="tag warn ms-1">could not normalise</span>@endif</dd>
                    <dt>Company</dt><dd>{{ $lead->company ?? '—' }}</dd>
                    <dt>Job title</dt><dd>{{ $lead->job_title ?? '—' }}</dd>
                    <dt>Country</dt><dd>{{ $lead->country ?? '—' }}</dd>
                    <dt>Consent</dt><dd>@if($lead->consent === true)<span class="tag ok">Given</span>@elseif($lead->consent === false)<span class="tag bad">Refused</span>@else<span class="tag">Not stated</span>@endif</dd>
                    <dt>Source</dt><dd>{{ $lead->source?->name }} @if($lead->external_id)<span class="mono text-muted-2 ms-1">{{ $lead->external_id }}</span>@endif</dd>
                    <dt>Received</dt><dd>{{ $lead->received_at->format('D j M Y, H:i:s') }} <span class="text-muted-2">({{ $lead->received_at->diffForHumans() }})</span></dd>
                </dl>
                @if($lead->message)
                    <hr>
                    <div class="eyebrow mb-1">Message</div>
                    <p class="mb-0" style="white-space: pre-line">{{ $lead->message }}</p>
                @endif
            </div>
        </section>

        @if($lead->ai)
            @php($ai = $lead->ai)
            <section class="panel mb-3">
                <div class="panel-head">
                    <div><h2>Qualification</h2><div class="sub">{{ $lead->ai_provider }}@unless($ai['is_ai'] ?? false) &middot; keyword rules, not a model @endunless</div></div>
                    <form method="post" action="{{ route('leads.requalify', $lead) }}" data-busy="Reading">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-stars me-1"></i>Read again</button></form>
                </div>
                <div class="panel-body">
                    <p class="fw-medium mb-3">{{ $ai['summary'] }}</p>
                    <div class="ai-grid mb-3">
                        <div class="ai-cell"><span class="k">Intent</span><span class="v">{{ \App\Services\Ai\LeadQualifier::INTENT_LABELS[$ai['intent']] ?? ucfirst($ai['intent']) }}</span></div>
                        <div class="ai-cell"><span class="k">Urgency</span><span class="v">{{ ucfirst($ai['urgency']) }}</span></div>
                        <div class="ai-cell"><span class="k">Budget</span><span class="v">{{ ['explicit' => 'Stated', 'implied' => 'Implied', 'none' => 'None'][$ai['budget_signal']] ?? '—' }}</span></div>
                        <div class="ai-cell"><span class="k">Timeline</span><span class="v">{{ $ai['timeline'] ?? '—' }}</span></div>
                        <div class="ai-cell"><span class="k">Team size</span><span class="v">{{ $ai['team_size'] ?? '—' }}</span></div>
                        <div class="ai-cell"><span class="k">Confidence</span><span class="v">{{ (int) round(($ai['confidence'] ?? 0) * 100) }}%</span></div>
                    </div>
                    <div class="fs-sm"><b>Suggested next step:</b> {{ $ai['next_step'] }}</div>
                    @if($ai['fallback'] ?? false)<div class="mt-2"><span class="tag warn">The AI provider failed, so the keyword reader answered</span></div>@endif
                    @if(in_array($ai['intent'], ['job_seeker', 'support', 'spam'], true))<div class="mt-2"><span class="tag bad">Probably not a sales lead. Check before spending time.</span></div>@endif
                </div>
            </section>
        @endif

        @include('leads.partials.follow-ups')

        <section class="panel mb-3">
            <div class="panel-head"><h2>Temperature</h2><span class="sub">Your judgement, kept apart from the score.</span></div>
            <div class="panel-body">
                <div class="d-flex gap-2 align-items-center flex-wrap mb-2"><span class="fs-sm text-muted-2">Calculated</span><x-tier :tier="$lead->tier"/><span class="fs-sm text-muted-2 ms-2">Set by hand</span>@if($lead->temperature)<x-tier :tier="$lead->temperature"/>@else<span class="fs-sm">Not set</span>@endif</div>
                @if($lead->temperature)<div class="fs-sm text-muted-2 mb-2">Set by {{ $temperatureSetBy ?? 'a person who has since been removed' }} on {{ $lead->temperature_set_at?->format('j M Y, H:i') }}.@if($lead->temperature_reason) Reason: {{ $lead->temperature_reason }}@endif</div>@endif
                @can('act')
                    <form method="post" action="{{ route('leads.temperature', $lead) }}" class="d-grid gap-2">
                        @csrf
                        <select name="temperature" class="form-select form-select-sm" aria-label="Temperature"><option value="">Not set: show the calculated tier</option>@foreach(['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected($lead->temperature === $t)>{{ ucfirst($t) }}</option>@endforeach</select>
                        <input name="reason" class="form-control form-control-sm" maxlength="200" placeholder="Reason (optional)" aria-label="Reason">
                        <button class="btn btn-outline-secondary btn-sm" type="submit">Save temperature</button>
                    </form>
                @endcan
            </div>
        </section>
        <section class="panel mb-3">
            <div class="panel-head"><h2>Score</h2><span class="sub">Rule based. Every point is listed.</span></div>
            <div class="panel-body">
                <div class="score-total mb-3"><span class="big">{{ $lead->score }}</span><x-tier :tier="$lead->tier"/><span class="text-muted-2 fs-sm">hot from {{ config('routewise.tiers.hot') }}, warm from {{ config('routewise.tiers.warm') }}</span></div>
                @forelse($lead->score_breakdown ?? [] as $line)
                    <div class="score-line"><div><div class="fw-medium">{{ $line['label'] }}</div><div class="fs-xs text-muted-2">{{ $line['detail'] }}</div></div><div class="pts {{ $line['points'] >= 0 ? 'pos' : 'neg' }}">{{ $line['points'] > 0 ? '+' : '' }}{{ $line['points'] }}</div></div>
                @empty
                    <div class="text-muted-2">No scoring rule matched this lead.</div>
                @endforelse
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Original payload</h2><button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#payload">Show</button></div>
            <div class="collapse" id="payload"><div class="panel-body relative">
                <button class="btn btn-sm btn-outline-secondary copy-btn" type="button" data-copy="#payloadText" style="background:#fff"><i class="bi bi-clipboard"></i> Copy</button>
                <pre class="code" id="payloadText">{{ json_encode($lead->raw_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            </div></div>
        </section>
    </div>

    <div class="col-xl-5">
        @if($lead->sla_status !== 'none')
            @php($due = $lead->first_response_due_at)
            <section class="panel mb-3">
                <div class="panel-head"><h2>Speed to lead</h2>@if($lead->fast_track)<span class="tag warn"><i class="bi bi-lightning-charge-fill"></i> Fast track</span>@endif</div>
                <div class="panel-body">
                    @if($lead->first_response_at)
                        <div class="sla-state {{ $lead->sla_status }}"><i class="bi {{ $lead->sla_status === 'met' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' }}"></i>
                            <div><div class="big">{{ \App\Services\Engage\SlaMetrics::human((int) $lead->received_at->diffInSeconds($lead->first_response_at, true)) }}</div>
                            <div class="fs-sm">to first contact by {{ $lead->first_response_by }} ({{ $lead->first_response_channel }}), {{ $lead->sla_status === 'met' ? 'within the deadline' : 'after the deadline' }}</div></div></div>
                    @elseif($due)
                        <div class="sla-state {{ $due->isPast() ? 'breached' : 'pending' }}"><i class="bi bi-stopwatch"></i>
                            <div><div class="big">{{ $due->isPast() ? 'Overdue by '.$due->diffForHumans(null, true) : 'Due in '.$due->diffForHumans(null, true) }}</div>
                            <div class="fs-sm">{{ $lead->owner?->name }} should make first contact by {{ $due->format('j M, H:i') }}.</div></div></div>
                    @else
                        <div class="sla-state breached"><i class="bi bi-exclamation-octagon-fill"></i><div><div class="big">Missed twice</div><div class="fs-sm">The manager has been alerted. Contact the lead to close this.</div></div></div>
                    @endif
                    @if($lead->escalation_level >= 1)<div class="fs-sm text-muted-2 mt-2"><i class="bi bi-arrow-up-right-circle me-1"></i>Escalated {{ $lead->escalated_at?->diffForHumans() }} (level {{ $lead->escalation_level }}).</div>@endif
                    @unless($lead->first_response_at)
                        <form method="post" action="{{ route('leads.contacted', $lead) }}" class="d-flex gap-2 mt-3">@csrf
                            <select name="channel" class="form-select form-select-sm" style="max-width:120px" aria-label="Channel"><option value="call">Call</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option><option value="meeting">Meeting</option></select>
                            <input name="note" class="form-control form-control-sm" maxlength="200" placeholder="Optional note" aria-label="Note">
                            <button class="btn btn-accent btn-sm text-nowrap" type="submit"><i class="bi bi-check2 me-1"></i>Mark contacted</button>
                        </form>
                    @endunless
                </div>
            </section>
        @endif

        <section class="panel mb-3">
            <div class="panel-head"><h2>Owner and CRM</h2></div>
            <div class="panel-body">
                <form method="post" action="{{ route('leads.assign', $lead) }}" class="d-flex gap-2 mb-3">
                    @csrf
                    <select name="owner_id" class="form-select form-select-sm" aria-label="Owner"><option value="">Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected($lead->owner_id === $o->id)>{{ $o->name }}@if($o->regions) ({{ $o->regions }})@endif</option>@endforeach</select>
                    <button class="btn btn-outline-secondary btn-sm" type="submit">Reassign</button>
                </form>
                <dl class="kv">
                    <dt>Contact</dt><dd>@if($crmContact)<a href="{{ route('contacts.show', $crmContact) }}">{{ $crmContact->fullName() }}</a> <span class="text-muted-2">in your CRM</span>@elseif($lead->crm_contact_id)<span class="mono">{{ $lead->crm_contact_id }}</span>@else<span class="text-muted-2">Not created</span>@endif</dd>
                    <dt>Deal</dt><dd>@if($crmDeal)<a href="{{ route('deals.show', $crmDeal) }}">{{ $crmDeal->name }}</a> <span class="text-muted-2">({{ $crmDeal->stage->name ?? '' }})</span>@elseif($lead->crm_deal_id)<span class="mono">{{ $lead->crm_deal_id }}</span>@else<span class="text-muted-2">Not created</span>@endif</dd>
                    <dt>Attempts</dt><dd>{{ $lead->sync_attempts }} of {{ config('routewise.crm.max_attempts') }}</dd>
                    @if($lead->synced_at)<dt>Saved</dt><dd>{{ $lead->synced_at->format('j M, H:i:s') }}</dd>@endif
                </dl>
            </div>
        </section>

        @unless(in_array($lead->status, ['spam', 'duplicate'], true))
            @include('leads.partials.meetings')
            @include('leads.partials.calls')
@include('leads.partials.email')

            <section class="panel mb-3" id="conversation">
                <div class="panel-head"><div><h2>Conversation</h2><div class="sub">{{ $channel->name() }}@if($channel->isSimulated()) &middot; nothing is actually sent @endif</div></div></div>
                @if($lead->messages->where('channel', 'whatsapp')->isEmpty())
                    <div class="empty"><i class="bi bi-chat-dots"></i>No messages yet.</div>
                @else
                    <div class="chat">
                        @foreach($lead->messages->where('channel', 'whatsapp') as $m)
                            <div class="bubble {{ $m->direction }}">{{ $m->body }}<span class="meta">{{ $m->sender }} &middot; {{ $m->created_at->format('j M, H:i') }} &middot; {{ $m->status === 'recorded' ? 'simulated' : $m->status }}@if($m->error) &middot; {{ $m->error }}@endif</span></div>
                        @endforeach
                    </div>
                @endif
                @if($canMessage)
                    @php($waDraft = session('draft.channel') === 'whatsapp' ? session('draft') : null)
                    @if($waDraft)<div class="px-3 pt-3">@include('leads.partials.draft-notice', ['draft' => $waDraft])</div>@endif
                    <form method="post" action="{{ route('leads.message', $lead) }}" class="d-flex gap-2 p-3 border-top">@csrf
                        <input name="body" class="form-control form-control-sm" maxlength="1000" required value="{{ old('body', $waDraft['body'] ?? '') }}" placeholder="Write to {{ $lead->first_name ?: 'the lead' }}. Sending counts as first contact." aria-label="Message">
                        <button class="btn btn-accent btn-sm" type="submit"><i class="bi bi-send me-1"></i>Send</button>
                    </form>
                    @if(auth()->user()->canAct())
                        <form method="post" action="{{ route('leads.draft', $lead) }}" class="px-3 pb-3">@csrf<input type="hidden" name="channel" value="whatsapp"><button class="btn btn-link btn-sm p-0" type="submit">Suggest a draft</button><span class="fs-sm text-muted-2 ms-2">Nothing is sent until you press Send.</span></form>
                    @endif
                    @if($channel->isSimulated())
                        <form method="post" action="{{ route('leads.simulate-reply', $lead) }}" class="d-flex gap-2 px-3 pb-3">@csrf
                            <input name="body" class="form-control form-control-sm" maxlength="1000" required placeholder="Demo: reply as the customer, e.g. We are 25 people and want to start next month" aria-label="Simulated customer reply">
                            <button class="btn btn-outline-secondary btn-sm text-nowrap" type="submit">Simulate reply</button>
                        </form>
                    @endif
                @else
                    <div class="p-3 border-top fs-sm text-muted-2">This lead cannot be messaged: it needs consent and a valid phone number.</div>
                @endif
            </section>
        @endunless

        <section class="panel mb-3">
            <div class="panel-head"><h2>Timeline</h2></div>
            <ul class="timeline">
                @foreach($lead->events as $event)
                    <li class="t-{{ $event->type }}"><span class="when">{{ $event->created_at->format('j M, H:i:s') }}</span>{{ $event->message }}</li>
                @endforeach
            </ul>
        </section>

        <section class="panel">
            <div class="panel-head"><h2>CRM attempts</h2></div>
            @if($lead->attempts->isEmpty())
                <div class="empty"><i class="bi bi-cloud-slash"></i>No CRM call has been made for this lead.</div>
            @else
                <div class="table-scroll"><table class="table table-clean">
                    <thead><tr><th>#</th><th>Result</th><th>HTTP</th><th class="text-end">Time</th></tr></thead>
                    <tbody>
                    @foreach($lead->attempts as $a)
                        <tr><td>{{ $a->attempt }}</td>
                            <td><span class="tag {{ $a->outcome === 'success' ? 'ok' : ($a->outcome === 'retry' ? 'warn' : 'bad') }}">{{ str_replace('_', ' ', $a->outcome) }}</span>@if($a->error)<span class="cell-sub">{{ $a->error }}</span>@endif</td>
                            <td class="mono">{{ $a->http_status ?? '—' }}</td><td class="text-end num">{{ $a->duration_ms }} ms</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</div>
@endsection
