@extends('layouts.app')
@section('title', 'Team')

@section('content')
@php($me = auth()->user())
<x-page-head title="Team" sub="Who can use {{ $workspace->name }}, and what they may do."/>

<div class="row g-3">
    <div class="col-xl-8">
        <section class="panel panel-flush mb-3">
            <div class="panel-head"><h2>Members</h2><span class="sub">{{ $members->count() }} active</span></div>
            <div class="table-scroll">
            <table class="table table-clean align-middle">
                <thead><tr><th>Person</th><th>Role</th><th></th></tr></thead>
                <tbody>
                @foreach($members as $m)
                    <tr>
                        <td><div class="owner-cell"><span class="avatar">{{ $m->user->initials() }}</span><div><span class="cell-main">{{ $m->user->name }}@if($m->user_id === $me->id) <span class="tag">you</span>@endif</span><span class="cell-sub">{{ $m->user->email }}</span></div></div></td>
                        <td style="min-width:200px">
                            @if($m->rank() <= $myRank)
                                <form method="post" action="{{ route('members.role', $m->id) }}" class="d-flex gap-2">@csrf @method('PUT')
                                    <select name="role" class="form-select form-select-sm" aria-label="Role of {{ $m->user->name }}">@foreach($assignable as $role)<option value="{{ $role }}" @selected($m->role === $role)>{{ ucfirst($role) }}</option>@endforeach</select>
                                    <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button>
                                </form>
                            @else
                                <span class="tag">{{ ucfirst($m->role) }}</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @if($m->user_id !== $me->id && $m->rank() <= $myRank)
                                <form method="post" action="{{ route('members.remove', $m->id) }}" data-confirm="{{ $m->user->name }} will lose access to this workspace immediately." data-confirm-title="Remove member?" data-confirm-ok="Remove">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Remove</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </section>

        <section class="panel panel-flush">
            <div class="panel-head"><h2>Invitations</h2><span class="sub">Links work for {{ \App\Models\Invitation::VALID_DAYS }} days and only for the invited address.</span></div>
            @if($invitations->isEmpty())
                <div class="empty"><i class="bi bi-envelope"></i>No invitations yet.</div>
            @else
                <div class="table-scroll"><table class="table table-clean align-middle">
                    <thead><tr><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($invitations as $i)
                        <tr><td>{{ $i->email }}<span class="cell-sub">invited by {{ $i->inviter?->name ?? 'someone' }}, {{ $i->created_at->diffForHumans() }}</span></td>
                            <td>{{ ucfirst($i->role) }}</td>
                            <td><span class="tag {{ ['pending' => 'warn', 'accepted' => 'ok'][$i->statusLabel()] ?? '' }}">{{ $i->statusLabel() }}</span></td>
                            <td class="text-end">@if($i->isPending())<form method="post" action="{{ route('invitations.revoke', $i->id) }}">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Revoke</button></form>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>

    <div class="col-xl-4">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Invite someone</h2></div>
            <div class="panel-body">
                <form method="post" action="{{ route('members.invite') }}">@csrf
                    <div class="mb-3"><label class="form-label" for="inv-email">Email</label><input class="form-control @error('email') is-invalid @enderror" id="inv-email" type="email" name="email" value="{{ old('email') }}" required>@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="mb-3"><label class="form-label" for="inv-role">Role</label>
                        <select class="form-select" id="inv-role" name="role">@foreach($assignable as $role)<option value="{{ $role }}" @selected($role === 'member')>{{ ucfirst($role) }}</option>@endforeach</select></div>
                    <button class="btn btn-primary w-100" type="submit">Send invitation</button>
                </form>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Roles</h2></div>
            <div class="panel-body fs-sm">
                <dl class="mb-0 d-grid gap-2">
                    <div><dt class="d-inline">Owner</dt> <dd class="d-inline text-muted-2">everything, including other owners. A workspace always keeps one.</dd></div>
                    <div><dt class="d-inline">Admin</dt> <dd class="d-inline text-muted-2">settings, owners, rules, sources, team.</dd></div>
                    <div><dt class="d-inline">Manager</dt> <dd class="d-inline text-muted-2">works leads and sees reports.</dd></div>
                    <div><dt class="d-inline">Member</dt> <dd class="d-inline text-muted-2">works leads: contact, reassign, retry.</dd></div>
                    <div><dt class="d-inline">Viewer</dt> <dd class="d-inline text-muted-2">read-only.</dd></div>
                </dl>
                <hr>
                <form method="post" action="{{ route('members.leave') }}" data-confirm="You will lose access to {{ $workspace->name }}." data-confirm-title="Leave workspace?" data-confirm-ok="Leave">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Leave workspace</button></form>
            </div>
        </section>
    </div>
</div>
@endsection
