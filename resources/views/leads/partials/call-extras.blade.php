{{-- What people and tools added to one call: the outcome, the Zoom transcript with plain-text flags, an AI summary draft, and scorecards. --}}
@php($review = auth()->user()->can('review'))
@php($mineScore = $c->scores->firstWhere('scorer_id', auth()->id()))

@if($c->isFinal())
    @if($c->outcome)
        <div class="mt-1"><span class="tag">{{ \App\Models\CallRecord::OUTCOMES[$c->outcome] }}</span> <span class="text-muted-2">recorded{{ $c->outcome_at ? ' '.$c->outcome_at->diffForHumans() : '' }}@if($c->outcome_note): {{ $c->outcome_note }}@endif</span></div>
    @elseif(auth()->user()->canAct())
        <details class="mt-2"><summary class="fs-sm">Record what happened</summary>
            <form method="post" action="{{ route('calls.outcome', $c) }}" class="row g-2 mt-1">@csrf
                <div class="col-md-5"><label class="form-label fs-sm" for="oc-{{ $c->id }}">Outcome</label>
                    <select class="form-select form-select-sm" id="oc-{{ $c->id }}" name="outcome" required><option value="">Choose…</option>@foreach(\App\Models\CallRecord::OUTCOMES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-7"><label class="form-label fs-sm" for="on-{{ $c->id }}">Note (optional)</label><input class="form-control form-control-sm" id="on-{{ $c->id }}" name="note" maxlength="500"></div>
                <div class="col-md-6"><label class="form-label fs-sm" for="cb-{{ $c->id }}">Call back at ({{ $time->zone() }})</label><input class="form-control form-control-sm" type="datetime-local" id="cb-{{ $c->id }}" name="callback_at"><div class="form-text">Only for "Asked for a callback". It becomes a follow-up.</div></div>
                <div class="col-md-6 d-flex align-items-end"><button class="btn btn-outline-secondary btn-sm" type="submit">Save outcome</button></div>
            </form></details>
    @endif
@endif

@if($review && $c->has_recording)
    <div class="mt-2">
        @if($c->transcript_state === 'fetched')
            <details><summary class="fs-sm">{{ $c->transcript_source ? 'Machine transcript ('.$c->transcript_source.', a draft: check it against the recording)' : 'Transcript from Zoom' }}{{ $c->transcript_at ? ', fetched '.$c->transcript_at->diffForHumans() : '' }}</summary>
                <pre class="fs-sm mt-1 mb-1" style="white-space:pre-wrap;max-height:260px;overflow:auto">{{ $c->transcript }}</pre>
                <div class="text-muted-2">Spoken by strangers and kept as text. Anyone who may review calls can read it; every fetch is in the audit log.</div></details>
            @php($f = $c->flags ?? [])
            <div class="mt-1 d-flex flex-wrap gap-1 fs-sm">
                @if($f['recording_mentioned'] ?? false)<span class="tag">The word "recording" appears</span>@else<span class="tag warn">The word "recording" does not appear</span>@endif
                @if($f['price_mentioned'] ?? false)<span class="tag warn">A price is mentioned</span>@endif
                @foreach($f['watch_words'] ?? [] as $w)<span class="tag warn">Watch word: {{ $w }}</span>@endforeach
            </div>
            <div class="text-muted-2 fs-xs">These are plain text checks. "recording" appearing does not show that anyone asked for or gave consent.</div>
            @if($c->summary)
                <div class="mt-2 p-2 border rounded fs-sm"><b>AI summary draft</b> <span class="text-muted-2">({{ $c->summary_label }}, check it against the transcript)</span><div style="white-space:pre-line">{{ $c->summary }}</div></div>
            @endif
            <form method="post" action="{{ route('calls.summary', $c) }}" class="mt-1">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">{{ $c->summary ? 'Draft the summary again' : 'Draft an AI summary' }}</button></form>
        @else
            <form method="post" action="{{ route('calls.transcript', $c) }}" class="d-flex align-items-center gap-2">@csrf
                <button class="btn btn-outline-secondary btn-sm" type="submit">Fetch transcript</button>
                @if($c->transcript_state === 'unavailable')<span class="text-muted-2 fs-sm">Zoom had none the last time.</span>@elseif($c->transcript_state === 'failed')<span class="text-muted-2 fs-sm">The last try failed.</span>@endif
            </form>
        @endif
    </div>
@endif

@foreach($c->scores as $s)
    @if($review || $s->coachee?->user_id === auth()->id())
        <div class="mt-2 fs-sm"><span class="tag {{ $s->percent >= 75 ? 'ok' : ($s->percent >= 50 ? 'warn' : 'bad') }}">Scorecard {{ $s->percent }}%</span> <span class="text-muted-2">by {{ $s->scorer?->name }}@if($s->note): {{ $s->note }}@endif</span>
            @if($s->coaching_note)<div class="mt-1"><b>Coaching:</b> {{ $s->coaching_note }}</div>@endif</div>
    @endif
@endforeach

@if($review && $c->isFinal() && $c->wasAnswered())
    <details class="mt-2"><summary class="fs-sm">{{ $mineScore ? 'Change your scorecard' : 'Score this call' }}</summary>
        <form method="post" action="{{ route('calls.score', $c) }}" class="mt-1">@csrf
            @foreach(\App\Support\CallSettings::rubric() as $crit)
                @php($was = collect($mineScore?->ratings ?? [])->firstWhere('label', $crit['label'])['rating'] ?? null)
                <div class="row g-2 align-items-center mb-1"><label class="col-8 fs-sm" for="sc-{{ $c->id }}-{{ $crit['key'] }}">{{ $crit['label'] }} <span class="text-muted-2">(weight {{ $crit['weight'] }})</span></label>
                    <div class="col-4"><select class="form-select form-select-sm" id="sc-{{ $c->id }}-{{ $crit['key'] }}" name="ratings[{{ $crit['key'] }}]" required><option value="">—</option>@for($i = 1; $i <= 5; $i++)<option value="{{ $i }}" @selected($was === $i)>{{ $i }}</option>@endfor</select></div></div>
            @endforeach
            <div class="row g-2 mt-1">
                <div class="col-md-6"><label class="form-label fs-sm" for="sn-{{ $c->id }}">Note (optional)</label><input class="form-control form-control-sm" id="sn-{{ $c->id }}" name="note" maxlength="500" value="{{ $mineScore?->note }}"></div>
                <div class="col-md-6"><label class="form-label fs-sm" for="sk-{{ $c->id }}">Coaching note for the lead's owner (optional)</label><input class="form-control form-control-sm" id="sk-{{ $c->id }}" name="coaching_note" maxlength="1000" value="{{ $mineScore?->coaching_note }}"></div>
            </div>
            <button class="btn btn-outline-secondary btn-sm mt-2" type="submit">Save scorecard</button>
            <div class="text-muted-2 fs-xs mt-1">1 is poor, 5 is excellent. The score is your own judgement and is kept with the rubric as it is today.</div>
        </form></details>
@endif
