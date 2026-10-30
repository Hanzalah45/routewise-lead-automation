{{-- Meetings planned with this lead. Times are typed and shown in the workspace's time zone. Planning one is not first contact. --}}
@php($meetings = \App\Models\Meeting::where('lead_id', $lead->id)->orderByDesc('starts_at')->get())
@php($canAct = auth()->user()->canAct())
<section class="panel mb-3" id="meetings">
    <div class="panel-head"><h2>Meetings</h2><span class="sub">{{ $time->zone() }}</span></div>
    <div class="panel-body">
        @foreach($meetings as $m)
            <div class="mb-3 pb-3 border-bottom fs-sm">
                <div class="d-flex justify-content-between gap-2"><b>{{ $m->title }}</b><span class="tag {{ ['scheduled' => 'info', 'done' => 'ok', 'no_show' => 'bad', 'cancelled' => ''][$m->status] }}">{{ \App\Models\Meeting::STATUSES[$m->status] }}</span></div>
                <div>{{ $time->show($m->starts_at) }} to {{ $time->show($m->ends_at, 'H:i') }}@if($m->reschedules) <span class="text-muted-2">moved {{ $m->reschedules }}×</span>@endif</div>
                @if($m->location)<div class="text-muted-2">{{ $m->location }}</div>@endif
                @if($m->outcome)<div class="text-muted-2">{{ $m->outcome }}</div>@endif
                <div class="d-flex flex-wrap gap-2 mt-1 align-items-start">
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('meetings.ics', $m) }}">Download .ics</a>
                    @if($canAct && $m->isOpen())
                        @if($m->starts_at->isPast())
                            <form method="post" action="{{ route('meetings.close', $m) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="outcome" maxlength="300" placeholder="What happened" aria-label="What happened">
                                <button class="btn btn-primary btn-sm" name="result" value="held" type="submit">It was held</button><button class="btn btn-outline-secondary btn-sm" name="result" value="no_show" type="submit">No-show</button></form>
                        @endif
                        <details><summary class="btn btn-outline-secondary btn-sm">Move</summary>
                            <form method="post" action="{{ route('meetings.reschedule', $m) }}" class="d-grid gap-1 mt-1">@csrf
                                <input class="form-control form-control-sm" type="datetime-local" name="starts_at" value="{{ $time->input($m->starts_at->isPast() ? now()->addDay() : $m->starts_at) }}" aria-label="New start" required>
                                <select class="form-select form-select-sm" name="minutes" aria-label="Length">@foreach(\App\Models\Meeting::MINUTES as $min)<option value="{{ $min }}" @selected($min === (int) $m->starts_at->diffInMinutes($m->ends_at))>{{ $min }} min</option>@endforeach</select>
                                <input class="form-control form-control-sm" name="reason" maxlength="300" placeholder="Reason" aria-label="Reason">
                                <label class="fs-sm"><input type="checkbox" name="overlap" value="1"> Book it anyway if it overlaps</label>
                                <button class="btn btn-outline-secondary btn-sm" type="submit">Move it</button></form></details>
                        <form method="post" action="{{ route('meetings.cancel', $m) }}">@csrf<button class="btn btn-link btn-sm text-muted-2" type="submit">Cancel</button></form>
                    @endif
                </div>
            </div>
        @endforeach
        @if($meetings->isEmpty())<p class="fs-sm text-muted-2 mb-3">No meeting is planned with this lead.</p>@endif

        @if($canAct && ! in_array($lead->status, ['spam', 'duplicate', 'held'], true))
            <form method="post" action="{{ route('leads.meetings.store', $lead) }}" class="row g-2 align-items-end" novalidate>
                @csrf
                <div class="col-12"><label class="form-label fs-sm" for="mt-title">Title</label><input class="form-control form-control-sm @error('title') is-invalid @enderror" id="mt-title" name="title" maxlength="150" value="{{ old('title', 'Call with '.$lead->fullName()) }}" required>@error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-sm-7"><label class="form-label fs-sm" for="mt-start">Start</label><input class="form-control form-control-sm @error('starts_at') is-invalid @enderror" id="mt-start" type="datetime-local" name="starts_at" value="{{ old('starts_at', $time->input(now()->addDay()->setTime(10, 0))) }}" required>@error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-sm-5"><label class="form-label fs-sm" for="mt-min">Length</label><select class="form-select form-select-sm" id="mt-min" name="minutes">@foreach(\App\Models\Meeting::MINUTES as $min)<option value="{{ $min }}" @selected((int) old('minutes', 30) === $min)>{{ $min }} min</option>@endforeach</select></div>
                <div class="col-12"><input class="form-control form-control-sm" name="location" maxlength="190" placeholder="Link or place (optional)" value="{{ old('location') }}" aria-label="Location"></div>
                <div class="col-12"><label class="fs-sm"><input type="checkbox" name="overlap" value="1"> Book it anyway if it overlaps another meeting of the owner</label></div>
                <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit">Plan meeting</button><span class="fs-sm text-muted-2 ms-2">Nobody is invited. Download the .ics file to add it to a calendar.</span></div>
            </form>
        @endif
    </div>
</section>
