@extends('layouts.app')
@section('title', 'Response SLA')

@section('content')
@php($admin = auth()->user()->isAdmin())
@php($dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])
<x-page-head title="Response SLA" sub="How quickly a person must make first contact, what happens when they do not, and the instant reply a lead receives."/>

@unless($admin)<div class="demo-banner sim-note" role="note"><i class="bi bi-lock"></i><div>Read-only. Only admins can change the response rules.</div></div>@endunless

<form method="post" action="{{ route('engage.update') }}" class="row g-3">
    @csrf @method('PUT')
    <fieldset @disabled(! $admin) class="col-xl-7 border-0 p-0 m-0">
        <section class="panel mb-3">
            <div class="panel-head"><div><h2>First-contact deadlines</h2><div class="sub">Minutes from the moment a lead is routed to its owner.</div></div></div>
            <div class="panel-body">
                <div class="row g-3">
                    @foreach($tiers as $t)
                        <div class="col-4"><label class="form-label" for="m-{{ $t }}">{{ ucfirst($t) }} lead</label><div class="input-group"><input class="form-control @error('minutes_'.$t) is-invalid @enderror" id="m-{{ $t }}" type="number" min="1" name="minutes_{{ $t }}" value="{{ old('minutes_'.$t, $minutes[$t]) }}"><span class="input-group-text">min</span></div>@error('minutes_'.$t)<div class="text-danger fs-xs mt-1">{{ $message }}</div>@enderror</div>
                    @endforeach
                    <div class="col-6"><label class="form-label" for="ft">Fast track</label><div class="input-group"><input class="form-control" id="ft" type="number" min="1" name="fast_track_minutes" value="{{ old('fast_track_minutes', $fast) }}"><span class="input-group-text">min</span></div><div class="form-text">Buying intent with high urgency, whatever the tier.</div></div>
                    <div class="col-6"><label class="form-label" for="sl">Second window</label><div class="input-group"><input class="form-control" id="sl" type="number" min="1" name="second_level_minutes" value="{{ old('second_level_minutes', $second) }}"><span class="input-group-text">min</span></div><div class="form-text">Given to the new owner after a reassignment.</div></div>
                    <div class="col-12"><label class="form-label" for="mgr">Manager email</label><input class="form-control @error('manager_email') is-invalid @enderror" id="mgr" type="email" name="manager_email" value="{{ old('manager_email', $manager) }}"><div class="form-text">Gets an alert when a deadline is missed. Alerts are recorded in the outbox; this app does not send email.</div></div>
                </div>
            </div>
        </section>

        <section class="panel mb-3">
            <div class="panel-head"><div><h2>Business hours</h2><div class="sub">Off by default: the clock runs around the clock.</div></div></div>
            <div class="panel-body">
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="bh" name="hours_enabled" value="1" @checked(old('hours_enabled', $hours['enabled']))><label class="form-check-label" for="bh">Only count minutes inside working hours</label></div>
                <div class="row g-3">
                    <div class="col-4"><label class="form-label" for="hs">From</label><input class="form-control" id="hs" type="time" name="hours_start" value="{{ old('hours_start', $hours['start']) }}"></div>
                    <div class="col-4"><label class="form-label" for="he">To</label><input class="form-control @error('hours_end') is-invalid @enderror" id="he" type="time" name="hours_end" value="{{ old('hours_end', $hours['end']) }}">@error('hours_end')<div class="text-danger fs-xs mt-1">{{ $message }}</div>@enderror</div>
                    <div class="col-4"><label class="form-label" for="tz">Time zone</label><input class="form-control @error('hours_timezone') is-invalid @enderror" id="tz" name="hours_timezone" value="{{ old('hours_timezone', $hours['timezone']) }}" placeholder="Asia/Karachi"></div>
                    <div class="col-12 d-flex flex-wrap gap-3">
                        @foreach($dayNames as $n => $label)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="hours_days[]" value="{{ $n }}" id="d{{ $n }}" @checked(in_array($n, old('hours_days', $hours['days'])))><label class="form-check-label" for="d{{ $n }}">{{ $label }}</label></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <section class="panel mb-3">
            <div class="panel-head"><div><h2>Instant reply</h2><div class="sub">Sent within seconds to leads who gave consent and a valid phone number.</div></div></div>
            <div class="panel-body">
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="ar" name="auto_reply" value="1" @checked(old('auto_reply', $autoReply))><label class="form-check-label" for="ar">Send an automatic first reply</label></div>
                <label class="form-label" for="brand">Name used in the message</label><input class="form-control @error('brand') is-invalid @enderror" id="brand" name="brand" maxlength="60" value="{{ old('brand', $brand) }}">
                <div class="form-text">"Hi Elena, thanks for contacting <b>{{ $brand }}</b>! ..." The assistant's reply never counts as first contact: only a person does.</div>
            </div>
        </section>

        @if($admin)<button class="btn btn-primary" type="submit">Save settings</button>@endif
    </fieldset>

    <div class="col-xl-5">
        <section class="panel">
            <div class="panel-head"><h2>How escalation works</h2></div>
            <div class="panel-body fs-sm">
                <ol class="ps-3 mb-0 d-grid gap-2">
                    <li>The clock starts when a lead is routed to an owner.</li>
                    <li>A person records first contact (a call, a WhatsApp message, an email). The assistant's automatic reply does not count.</li>
                    <li><b>Deadline missed:</b> the lead is marked as missed, reassigned to the next best owner (region, segment, capacity), the CRM owner is updated, and the new owner and the manager are alerted.</li>
                    <li><b>Missed again:</b> the manager is alerted a second time. Nothing is reassigned twice.</li>
                    <li>A late contact still counts as contact, but the lead keeps its "missed" mark so reports stay honest.</li>
                </ol>
                <hr>
                <p class="mb-0 text-muted-2">Checked every minute by <span class="mono">sla:check</span> (the scheduler) and also whenever someone uses the app.</p>
            </div>
        </section>
    </div>
</form>
@endsection
