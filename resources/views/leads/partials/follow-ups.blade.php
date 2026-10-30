{{-- Next actions on a lead: what was promised, when, and what happened. Times are shown in the workspace's time zone. --}}
@php($canAct = auth()->user()->canAct())
@php($defaultDue = $time->input(now()->addDay()->setTime(9, 0)))
<section class="panel mb-3" id="follow-ups">
    <div class="panel-head"><h2>Next actions</h2><span class="sub">{{ $time->zone() }}</span></div>
    <div class="panel-body">
        @forelse($followUps as $f)
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3 pb-3 border-bottom">
                <div>
                    <div class="fw-medium">{{ \App\Models\FollowUp::KINDS[$f->kind] }}
                        @if($f->isOverdue())<span class="tag bad">Overdue</span>@else<span class="tag info">Planned</span>@endif
                        @if($f->reschedules)<span class="fs-xs text-muted-2">moved {{ $f->reschedules }}×</span>@endif</div>
                    <div class="fs-sm">{{ $time->show($f->due_at) }} · {{ $f->owner?->name ?? 'No owner' }}</div>
                    @if($f->note)<div class="fs-sm text-muted-2">{{ $f->note }}</div>@endif
                </div>
                @if($canAct)
                    <div class="d-flex gap-1 flex-wrap align-items-start">
                        <form method="post" action="{{ route('followups.complete', $f) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="outcome" maxlength="300" placeholder="What happened" aria-label="What happened"><button class="btn btn-primary btn-sm" type="submit">Done</button></form>
                        <details><summary class="btn btn-outline-secondary btn-sm">Move</summary>
                            <form method="post" action="{{ route('followups.reschedule', $f) }}" class="d-grid gap-1 mt-1">@csrf
                                <input class="form-control form-control-sm" type="datetime-local" name="due_at" value="{{ $time->input($f->due_at->isPast() ? now()->addDay() : $f->due_at) }}" aria-label="New time" required>
                                <input class="form-control form-control-sm" name="reason" maxlength="300" placeholder="Reason" aria-label="Reason">
                                <button class="btn btn-outline-secondary btn-sm" type="submit">Move it</button></form></details>
                        <form method="post" action="{{ route('followups.cancel', $f) }}">@csrf<button class="btn btn-link btn-sm text-muted-2" type="submit">Cancel</button></form>
                    </div>
                @endif
            </div>
        @empty
            <p class="fs-sm text-muted-2 mb-3">Nothing is planned for this lead. Write down the next step so it is not forgotten.</p>
        @endforelse

        @if($canAct)
            <form method="post" action="{{ route('leads.followups.store', $lead) }}" class="row g-2 align-items-end" novalidate>
                @csrf
                <div class="col-sm-4"><label class="form-label fs-sm" for="fu-kind">What</label><select class="form-select form-select-sm" id="fu-kind" name="kind">@foreach(\App\Models\FollowUp::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-sm-8"><label class="form-label fs-sm" for="fu-due">When</label><input class="form-control form-control-sm @error('due_at') is-invalid @enderror" id="fu-due" type="datetime-local" name="due_at" value="{{ old('due_at', $defaultDue) }}" required>@error('due_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><input class="form-control form-control-sm" name="note" maxlength="300" placeholder="Note (optional)" value="{{ old('note') }}" aria-label="Note"></div>
                <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit">Schedule</button></div>
            </form>
        @endif

        @if($doneFollowUps->isNotEmpty())
            <div class="mt-3 pt-3 border-top fs-sm text-muted-2">
                @foreach($doneFollowUps as $d)<div>{{ \App\Models\FollowUp::KINDS[$d->kind] }} {{ $d->status === 'done' ? 'done' : 'cancelled' }} {{ $time->show($d->completed_at) }}@if($d->outcome): {{ $d->outcome }}@endif</div>@endforeach
            </div>
        @endif
    </div>
</section>
