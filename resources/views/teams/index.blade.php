@extends('layouts.shell')
@section('title', __('Teams'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $field = 'h-10 min-w-0 flex-1 rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition placeholder:text-ink-3 focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Teams') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Group lead owners. When access is set to the team, a member sees the leads of everyone in their team.') }}</p>
    </header>
    @if ($scope !== 'team')<p class="mx-5 mb-3 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">Teams do not limit what people see right now: members see {{ $scope === 'own' ? 'only their own leads' : 'every lead' }}. Choose "Their own and their team's leads" in <a href="{{ route('workspace.edit') }}" class="font-medium underline">{{ __('Workspace settings') }}</a>.</p>@endif

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1" aria-label="{{ __('Teams') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Teams · {{ $teams->count() }}</h2>
            <ul role="list">
                @forelse ($teams as $t)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-line px-5 py-3 md:px-8">
                        <form method="post" action="{{ route('teams.update', $t) }}" novalidate class="flex min-w-0 flex-1 basis-56 items-center gap-2">@csrf @method('PUT')
                            <input class="{{ $field }}" name="name" value="{{ $t->name }}" maxlength="80" required aria-label="Name of team {{ $t->name }}">
                            <button type="submit" class="{{ $btn }}">{{ __('Rename') }}</button>
                        </form>
                        <span class="text-[13px] text-ink-3">{{ $t->owners_count }} {{ $t->owners_count === 1 ? 'owner' : 'owners' }}</span>
                        <x-ui.confirm-delete :action="route('teams.destroy', $t)" message="{{ __('Its lead owners stay, in no team.') }}" label="{{ __('Delete') }}" confirm="{{ __('Yes, delete team') }}"/>
                    </li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No teams yet.') }}</li>
                @endforelse
            </ul>
            <div class="border-t border-line px-5 py-5 md:px-8">
                @error('name')<p class="mb-2 text-[13px] text-late" role="alert">{{ $message }}</p>@enderror
                <form method="post" action="{{ route('teams.store') }}" novalidate class="flex max-w-lg items-center gap-2">@csrf
                    <label class="sr-only" for="new-team">{{ __('New team name (required)') }}</label>
                    <input id="new-team" class="{{ $field }}" name="name" maxlength="80" placeholder="{{ __('New team name') }}" required aria-required="true">
                    <button type="submit" class="h-10 shrink-0 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Add team') }}</button>
                </form>
                <p class="mt-1.5 text-[12.5px] text-ink-3">{{ __('Up to 80 characters.') }}</p>
            </div>
        </section>

        <section class="w-full shrink-0 border-t border-line lg:w-[460px] lg:border-s lg:border-t-0" aria-label="{{ __('Owner profiles') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-6">Owner profiles · {{ number_format($owners->total()) }}</h2>
            <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-6">{{ __('Each profile is in one team, or none.') }}</p>
            <ul role="list">
                @foreach ($owners as $o)
                    <li class="border-t border-line px-5 py-3 md:px-6">
                        <form method="post" action="{{ route('teams.assign', $o) }}" class="flex items-center gap-2">@csrf @method('PUT')
                            <span class="min-w-0 flex-1 truncate text-[14px] font-medium">{{ $o->name }}</span>
                            <label class="sr-only" for="team-{{ $o->id }}">Team of {{ $o->name }}</label>
                            <select id="team-{{ $o->id }}" name="team" class="h-9 w-40 rounded-lg border border-line bg-surface px-2 text-[13px] outline-none focus:border-accent"><option value="">{{ __('No team') }}</option>@foreach ($teams as $t)<option value="{{ $t->uuid }}" @selected($o->team_id === $t->id)>{{ $t->name }}</option>@endforeach</select>
                            <button type="submit" class="{{ $btn }}" aria-label="Save team of {{ $o->name }}">Save</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <x-ui.pager :page="$owners" noun="lead owners"/>
        </section>
    </div>
</div>
@endsection
