@extends('layouts.shell')
@section('title', __('Workspace'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $inScope = ['own' => 'Only their own leads', 'team' => 'Their own and their team\'s leads', 'all' => 'Every lead'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Workspace') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('The basics of this account, and who can see and do what.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <div class="min-w-0 flex-1">
            <section class="px-5 py-6 md:px-8" aria-label="{{ __('Details') }}">
                <h2 class="{{ $h }}">{{ __('Details') }}</h2>
                <form method="post" action="{{ route('workspace.update') }}" novalidate class="mt-4 grid max-w-2xl gap-5 sm:grid-cols-2">@csrf @method('PUT')
                    <div class="sm:col-span-2"><x-ui.f-input name="name" label="{{ __('Name') }}" required minlength="2" maxlength="120" :value="$workspace->name" hint="{{ __('Shown to your team and in messages. Up to 120 characters.') }}"/></div>
                    <x-ui.f-select name="country" label="{{ __('Country') }}" required>@if (! old('country', $workspace->country))<option value="">{{ __('Choose a country') }}</option>@endif @foreach ($countries as $code => $text)<option value="{{ $code }}" @selected(old('country', $workspace->country) === $code)>{{ $text }}</option>@endforeach</x-ui.f-select>
                    <x-ui.f-select name="timezone" label="{{ __('Time zone') }}" required x-data="zoneGuess" :data-chosen="$workspace->timezone ? '1' : '0'" hint="{{ __('Used for every time you see in HizFlow, and for business hours unless you set another zone under Response time.') }}">@foreach ($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', $workspace->timezone) === $tz)>{{ str_replace(['_', '/'], [' ', ' / '], $tz) }} (UTC{{ now($tz)->format('P') }})</option>@endforeach</x-ui.f-select>
                    <div class="sm:col-span-2"><x-ui.f-select name="business_type" label="{{ __('Business type') }}" required>@if (! old('business_type', $workspace->business_type))<option value="">{{ __('Choose a business type') }}</option>@endif @foreach (\App\Models\Workspace::BUSINESS_TYPES as $k => $text)<option value="{{ $k }}" @selected(old('business_type', $workspace->business_type) === $k)>{{ $text }}</option>@endforeach</x-ui.f-select></div>
                    <div class="flex items-center gap-4 sm:col-span-2"><button type="submit" class="{{ $main }}">{{ __('Save details') }}</button><p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p></div>
                </form>
            </section>

            <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Who sees which leads') }}">
                <h2 class="{{ $h }}">{{ __('Who sees which leads') }}</h2>
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Members only. Managers, admins and owners always see all leads.') }}</p>
                <form method="post" action="{{ route('workspace.access') }}" novalidate class="mt-4 grid max-w-2xl gap-5">
                    @csrf @method('PUT')
                    <x-ui.f-select name="member_scope" label="{{ __('A member can see') }}" required hint="{{ __('Their own leads means the ones assigned to them and the ones they entered. Applies to leads, contacts, companies, deals, the dashboard and the reports. A member must be linked to a lead owner profile (Lead owners page) to see what is assigned to them. “Their team’s leads” needs teams: a member whose profile is in no team sees only their own.') }}">@foreach ($inScope as $k => $text)<option value="{{ $k }}" @selected(old('member_scope', $memberScope) === $k)>{{ $text }}</option>@endforeach</x-ui.f-select>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-[14px] md:min-h-0"><input type="hidden" name="member_reassign" value="0"><input type="checkbox" name="member_reassign" value="1" class="size-4 accent-[var(--accent)]" @checked(old('member_reassign', $memberReassign))>{{ __('Members can assign leads to other owners') }}</label>
                    <div>
                        <h3 class="mb-3 text-[13px] font-medium text-ink-2">{{ __('Lowest role that may…') }}</h3>
                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach (\App\Support\Permissions::KEYS as $pk => $plabel)
                                <x-ui.f-select :name="$pk.'_min_role'" :label="$plabel" required>@foreach (\App\Support\Permissions::ROLES as $rk => $rlabel)<option value="{{ $rk }}" @selected(old($pk.'_min_role', \App\Support\Permissions::minRole($pk)) === $rk)>{{ $rlabel }}</option>@endforeach</x-ui.f-select>
                            @endforeach
                        </div>
                        <p class="mt-3 text-[12.5px] text-ink-3">{{ __('Members and viewers can never be given these. A change applies at once, whichever screen is used.') }}</p>
                    </div>
                    <div class="flex items-center gap-4"><button type="submit" class="{{ $main }}">{{ __('Save access settings') }}</button><a href="{{ route('teams.index') }}" class="-my-2.5 py-2.5 text-[13.5px] font-medium text-accent hover:underline">{{ __('Manage teams') }}</a></div>
                </form>
            </section>
        </div>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[360px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Plan and sample data') }}">
            <h2 class="{{ $h }}">{{ __('Plan') }}</h2>
            <div class="mt-3 text-[13.5px] text-ink-2">
                @if ($workspace->isTrialing())
                    <span class="rounded-full bg-warn-soft px-2.5 py-1 text-[12.5px] font-medium text-warn">{{ __('Free trial') }}</span>
                    @if ($workspace->trialExpired())
                        <p class="mt-3"><b class="text-ink">The trial ended {{ $workspace->trial_ends_at->diffForHumans() }}.</b> {{ __('The workspace is read-only. Paid plans are not available yet.') }}</p>
                    @else
                        <p class="mt-3"><b class="text-ink">{{ $workspace->trialDaysLeft() }} {{ $workspace->trialDaysLeft() === 1 ? 'day' : 'days' }} left</b>, ending {{ $workspace->trial_ends_at->format('j M Y') }}. No card is on file and nothing will be charged.</p>
                    @endif
                @else
                    <span class="rounded-full bg-surface-3 px-2.5 py-1 text-[12.5px] font-medium text-ink-2">{{ ucfirst($workspace->plan) }}</span>
                @endif
                <p class="mt-3 text-ink-3">{{ __('See') }} <a href="{{ route('billing.show') }}" class="text-accent hover:underline">{{ __('Plan and usage') }}</a> {{ __('for limits and plans. Online payment is not available yet, and nothing is charged without your explicit agreement.') }}</p>
            </div>

            @if ($hasSample)
                <h2 id="sample-data" class="{{ $h }} mt-8">{{ __('Sample data') }}</h2>
                <p class="mt-3 text-[13.5px] text-ink-2">{{ __('This workspace contains sample leads (their ids start with') }} <span class="clock">{{ __('sample-') }}</span>{{ __('). Real leads are never touched.') }}</p>
                <div class="mt-3"><x-ui.confirm-delete :action="route('workspace.sample.remove')" message="{{ __('Only the sample leads and sample owners are removed.') }}" label="{{ __('Remove sample data') }}" confirm="{{ __('Yes, remove sample data') }}"/></div>
            @endif
        </aside>
    </div>
</div>
@endsection
