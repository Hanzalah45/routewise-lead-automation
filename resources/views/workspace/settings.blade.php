@extends('layouts.app')
@section('title', 'Workspace')

@section('content')
<x-page-head title="Workspace" sub="The basics of this account."/>

<div class="row g-3">
    <div class="col-xl-7">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Details</h2></div>
            <div class="panel-body">
                <form method="post" action="{{ route('workspace.update') }}">@csrf @method('PUT')
                    <div class="mb-3"><label class="form-label" for="w-name">Name</label><input class="form-control @error('name') is-invalid @enderror" id="w-name" name="name" value="{{ old('name', $workspace->name) }}" required maxlength="120">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="row g-3 mb-3">
                        <div class="col-6"><label class="form-label" for="w-country">Country</label><select class="form-select" id="w-country" name="country">@foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $workspace->country) === $code)>{{ $label }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label" for="w-tz">Time zone</label><select class="form-select" id="w-tz" name="timezone">@foreach($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', $workspace->timezone) === $tz)>{{ $tz }}</option>@endforeach</select></div>
                    </div>
                    <div class="mb-4"><label class="form-label" for="w-bt">Business type</label><select class="form-select" id="w-bt" name="business_type">@foreach(\App\Models\Workspace::BUSINESS_TYPES as $k => $label)<option value="{{ $k }}" @selected(old('business_type', $workspace->business_type) === $k)>{{ $label }}</option>@endforeach</select></div>
                    <button class="btn btn-primary" type="submit">Save</button>
                </form>
            </div>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Plan</h2></div>
            <div class="panel-body fs-sm">
                @if($workspace->isTrialing())
                    <div class="mb-2"><span class="tag warn">Free trial</span></div>
                    @if($workspace->trialExpired())
                        <p class="mb-2"><b>The trial ended {{ $workspace->trial_ends_at->diffForHumans() }}.</b> The workspace is read-only. Paid plans are not available yet.</p>
                    @else
                        <p class="mb-2"><b>{{ $workspace->trialDaysLeft() }} day{{ $workspace->trialDaysLeft() === 1 ? '' : 's' }} left</b> (ends {{ $workspace->trial_ends_at->format('j M Y') }}). No card is on file and nothing will be charged.</p>
                    @endif
                @else
                    <div class="mb-2"><span class="tag">{{ ucfirst($workspace->plan) }}</span></div>
                @endif
                <p class="text-muted-2 mb-0">See <a href="{{ route('billing.show') }}">Billing and usage</a> for limits and plans. Online payment is not available yet, and nothing is charged without your explicit agreement.</p>
            </div>
        </section>
        <section class="panel mb-3">
            <div class="panel-head"><h2>Who sees which leads</h2><span class="sub">Members only. Managers, admins and owners always see all leads.</span></div>
            <div class="panel-body">
                <form method="post" action="{{ route('workspace.access') }}" class="d-grid gap-3" style="max-width:34rem">
                    @csrf @method('PUT')
                    <div>
                        <label class="form-label" for="member_scope">A member can see</label>
                        <select class="form-select" id="member_scope" name="member_scope">
                            <option value="own" @selected($memberScope === 'own')>Only their own leads</option>
                            <option value="team" @selected($memberScope === 'team')>Their own and their team's leads</option>
                            <option value="all" @selected($memberScope === 'all')>Every lead</option>
                        </select>
                        <div class="form-text">Their own leads means the ones assigned to them and the ones they entered. Applies to leads, contacts, companies, deals, the dashboard and the reports. A member must be linked to an owner profile (Owners page) to see the records assigned to them. "Their team's leads" needs <a href="{{ route('teams.index') }}">teams</a>: a member whose profile is in no team sees only their own.</div>
                    </div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="member_reassign" name="member_reassign" value="1" @checked($memberReassign)><label class="form-check-label" for="member_reassign">Members can assign leads to other owners</label></div>
                    <div class="row g-2">
                        @foreach(\App\Support\Permissions::KEYS as $pk => $plabel)
                            <div class="col-md-6"><label class="form-label" for="{{ $pk }}_min_role">{{ $plabel }}</label><select class="form-select" id="{{ $pk }}_min_role" name="{{ $pk }}_min_role">@foreach(\App\Support\Permissions::ROLES as $rk => $rlabel)<option value="{{ $rk }}" @selected(\App\Support\Permissions::minRole($pk) === $rk)>{{ $rlabel }}</option>@endforeach</select></div>
                        @endforeach
                        <div class="form-text">Members and viewers can never be given these. A change applies at once, whichever screen is used.</div>
                    </div>
                    <div><button class="btn btn-primary btn-sm" type="submit">Save access settings</button> <a class="btn btn-link btn-sm" href="{{ route('teams.index') }}">Teams</a></div>
                </form>
            </div>
        </section>        @if($hasSample)
            <section class="panel">
                <div class="panel-head"><h2>Sample data</h2></div>
                <div class="panel-body fs-sm">
                    <p>This workspace contains sample leads (their ids start with <span class="mono">sample-</span>). Real leads are never touched.</p>
                    <form method="post" action="{{ route('workspace.sample.remove') }}" data-confirm="Only the sample leads and sample owners are removed." data-confirm-title="Remove sample data?" data-confirm-ok="Remove">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Remove sample data</button></form>
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
