@extends('layouts.app')
@section('title', 'Teams')

@section('content')
<x-page-head title="Teams" sub="Group owner profiles. With the access setting set to the team, a member sees the leads of everyone in their team."/>

@if($scope !== 'team')<div class="notice mb-3">Teams change nothing yet: members currently see {{ $scope === 'own' ? 'only their own leads' : 'every lead' }}. Choose "Their own and their team's leads" in <a href="{{ route('workspace.edit') }}">Workspace settings</a>.</div>@endif

<div class="row g-3">
    <div class="col-lg-5">
        <section class="panel">
            <div class="panel-head"><h2>Teams</h2></div>
            <div class="panel-body">
                @forelse($teams as $t)
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                        <form method="post" action="{{ route('teams.update', $t) }}" class="d-flex gap-1 grow">@csrf @method('PUT')<input class="form-control form-control-sm" name="name" value="{{ $t->name }}" maxlength="80" aria-label="Team name"><button class="btn btn-outline-secondary btn-sm" type="submit">Rename</button></form>
                        <span class="fs-sm text-muted-2 text-nowrap">{{ $t->owners_count }} owner{{ $t->owners_count === 1 ? '' : 's' }}</span>
                        <form method="post" action="{{ route('teams.destroy', $t) }}" data-confirm="Its owner profiles stay, in no team." data-confirm-title="Delete this team?" data-confirm-ok="Delete">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-muted-2" type="submit">Delete</button></form>
                    </div>
                @empty
                    <p class="fs-sm text-muted-2">No teams yet.</p>
                @endforelse
                @error('name')<div class="text-danger fs-sm mb-2">{{ $message }}</div>@enderror
                <form method="post" action="{{ route('teams.store') }}" class="d-flex gap-1 mt-3">@csrf<input class="form-control form-control-sm" name="name" maxlength="80" placeholder="New team name" aria-label="New team name" required><button class="btn btn-primary btn-sm" type="submit">Add team</button></form>
            </div>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="panel panel-flush">
            <div class="panel-head"><h2>Owner profiles</h2><span class="sub">Each profile is in one team or none.</span></div>
            <div class="table-scroll"><table class="table table-clean align-middle">
                <thead><tr><th>Owner</th><th>Team</th></tr></thead>
                <tbody>
                @foreach($owners as $o)
                    <tr><td>{{ $o->name }}</td><td>
                        <form method="post" action="{{ route('teams.assign', $o) }}" class="d-flex gap-1">@csrf @method('PUT')
                            <select class="form-select form-select-sm" name="team" aria-label="Team of {{ $o->name }}"><option value="">No team</option>@foreach($teams as $t)<option value="{{ $t->uuid }}" @selected($o->team_id === $t->id)>{{ $t->name }}</option>@endforeach</select>
                            <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button></form></td></tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    </div>
</div>
@endsection
