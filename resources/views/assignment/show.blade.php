@extends('layouts.shell')
@section('title', __('Assignment'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $in = 'h-11 w-full rounded-xl border border-line bg-surface px-3 text-[14.5px] outline-none transition focus:border-accent focus-visible:ring-2 focus-visible:ring-accent/30';
    $stateChip = ['next' => 'bg-accent-soft text-accent', 'ready' => 'bg-surface-3 text-ink-2', 'other' => 'bg-surface-3 text-ink-2', 'out' => 'bg-warn-soft text-warn'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col md:overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Assignment') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Who gets the next lead, and why. HizFlow does this by itself the moment a lead arrives; nobody has to press anything.') }}</p>
    </header>

    <div class="grid gap-x-10 gap-y-8 border-t border-line px-5 py-7 md:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <section aria-labelledby="rules">
            <h2 id="rules" class="{{ $h }}">{{ __('The rules, in order') }}</h2>
            <ol class="mt-4 grid list-decimal gap-3 ps-5 text-[14px] text-ink-2">
                <li><b class="font-medium text-ink">{{ __('Who is available.') }}</b> {{ __('Not paused, not away, and under their daily limit.') }}</li>
                <li><b class="font-medium text-ink">{{ __('Who covers the country.') }}</b> {{ __('An owner with no countries listed covers anywhere. If nobody covers it, owners who cover anywhere are used.') }}</li>
                <li><b class="font-medium text-ink">{{ __('Who handles this kind of customer.') }}</b> Hot leads and senior job titles count as large; the rest as small and mid-size.</li>
                <li><b class="font-medium text-ink">{{ __('Fewest leads today.') }}</b> {{ __('The person with the fewest leads so far today gets it. A tie goes to the one added first.') }}</li>
                <li><b class="font-medium text-ink">{{ __('If nobody qualifies.') }}</b> @if ($catchAll)The lead goes to <b class="font-medium text-ink">{{ $catchAll->name }}</b>, the backup owner (never someone who is paused or away).@else The lead stays unassigned and the manager address is told. You can choose a backup owner on the Lead owners page. A lead nobody has still gets a deadline: when it passes, HizFlow tries again and tells the manager address.@endif</li>
            </ol>
            <p class="mt-5 text-[13px] text-ink-3">{{ __('A lead that nobody answers in time moves to the next best owner by the same rules (see') }} <a href="{{ route('alerts.edit') }}" class="underline">{{ __('Alerts') }}</a>{{ __('). A manager or admin can also give any lead to someone by hand on its page.') }}</p>
            @if ($canChange)
                <p class="mt-3 text-[13px] text-ink-3">{{ __('You can change who takes leads, their countries, daily limits, leave and the backup owner on the') }} <a href="{{ route('owners.index') }}" class="underline">{{ __('Lead owners') }}</a> {{ __('page.') }}</p>
            @else
                <p class="mt-3 text-[13px] text-ink-3">{{ __('Admins change who takes leads on the') }} <a href="{{ route('owners.index') }}" class="underline">{{ __('Lead owners') }}</a> {{ __('page.') }}</p>
            @endif
        </section>

        <section aria-labelledby="try">
            <h2 id="try" class="{{ $h }}">{{ __('Try it: who would get a lead like this?') }}</h2>
            <form method="get" action="{{ route('assignment.show') }}" class="mt-4 grid max-w-md gap-4" novalidate>
                <div>
                    <label for="country" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Country of the lead') }}</label>
                    <select id="country" name="country" class="{{ $in }}"><option value="">{{ __('Not known') }}</option>@foreach ($countries as $code => $name)<option value="{{ $code }}" @selected($country === $code)>{{ $name }}</option>@endforeach</select>
                </div>
                <div>
                    <label for="kind" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Kind of customer') }}</label>
                    <select id="kind" name="kind" class="{{ $in }}"><option value="small" @selected($kind === 'small')>{{ __('Small or mid-size') }}</option><option value="large" @selected($kind === 'large')>{{ __('Large (hot lead or senior title)') }}</option></select>
                </div>
                <div class="grid gap-2 sm:flex sm:items-center sm:gap-3"><button type="submit" class="inline-flex h-11 items-center justify-center rounded-xl border border-line-strong px-5 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Show who would get it') }}</button><span class="text-[12.5px] text-ink-3">{{ __('Nothing is saved or sent.') }}</span></div>
            </form>
            @if ($tried)
                <div class="mt-5 max-w-xl rounded-2xl border border-line bg-surface-2 p-4" role="status">
                    @if ($choice['owner'])
                        <p class="text-[15px] font-semibold">{{ $choice['owner']->name }}</p>
                    @else
                        <p class="text-[15px] font-semibold">{{ __('Nobody. The lead would stay unassigned.') }}</p>
                    @endif
                    <p class="mt-1 text-[13.5px] text-ink-2">{{ $choice['reason'] }}</p>
                </div>
            @endif
        </section>
    </div>

    <section class="border-t border-line px-5 py-7 md:px-8" aria-labelledby="who">
        <h2 id="who" class="{{ $h }}">{{ __('Everyone who can take leads') }}</h2>
        @if ($rows->isEmpty())
            <p class="mt-3 text-[14px] text-ink-2">{{ __('Nobody has been added yet. Add lead owners on the') }} <a href="{{ route('owners.index') }}" class="underline">{{ __('Lead owners') }}</a> {{ __('page.') }}</p>
        @else
            <ul class="mt-3 divide-y divide-line" role="list">
                @foreach ($rows as $r)
                    <li class="py-3">
                        <p class="text-[14.5px] font-semibold">{{ $r['owner']->name }}</p>
                        <p class="text-[12.5px] text-ink-3">Covers {{ $r['covers'] }} · {{ $r['handles'] }} · {{ $r['today'] }} of {{ $r['owner']->capacity_per_day }} leads today</p>
                        <span class="mt-1.5 inline-block rounded-md px-2 py-1 text-[12.5px] font-medium {{ $stateChip[$r['state']] }}">{{ $r['note'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
