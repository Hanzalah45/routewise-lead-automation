{{-- Meetings planned with this lead. Times are typed and shown in the workspace's time zone. Planning one is not first contact. --}}
@php
    $meetings = \App\Models\Meeting::where('lead_id', $lead->id)->orderByDesc('starts_at')->limit(30)->get();
    $meetingsTotal = \App\Models\Meeting::where('lead_id', $lead->id)->count();
    $canAct = auth()->user()->canAct();
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $in = 'h-9 w-full rounded-lg border border-line bg-surface px-2.5 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $tone = ['scheduled' => 'bg-accent-soft text-accent', 'done' => 'bg-ok-soft text-ok', 'no_show' => 'bg-late-soft text-late', 'cancelled' => 'bg-surface-3 text-ink-2'];
@endphp
<section class="border-t border-line px-5 py-6 lg:px-6" id="meetings" aria-label="{{ __('Meetings') }}">
    <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Meetings') }} <span class="normal-case tracking-normal">· times in {{ $time->zone() }}</span></h2>
    <ul role="list" class="mt-3">
        @foreach ($meetings as $m)
            <li class="border-t border-line py-3 text-[13px] first:border-0">
                <div class="flex items-start justify-between gap-2"><b class="text-[14px]">{{ $m->title }}</b><span class="shrink-0 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone[$m->status] ?? 'bg-surface-3 text-ink-2' }}">{{ \App\Models\Meeting::STATUSES[$m->status] }}</span></div>
                <p class="text-ink-2">{{ $time->show($m->starts_at) }} to {{ $time->show($m->ends_at, 'H:i') }}@if ($m->reschedules) <span class="text-ink-3">· moved {{ $m->reschedules }} {{ $m->reschedules === 1 ? 'time' : 'times' }}</span>@endif</p>
                @if ($m->location)<p class="break-all text-ink-3">{{ $m->location }}</p>@endif
                @if ($m->outcome)<p class="text-ink-3">{{ $m->outcome }}</p>@endif
                <div class="mt-2 flex flex-wrap items-start gap-2">
                    <a class="{{ $btn }}" href="{{ route('meetings.ics', $m) }}">{{ __('Download .ics') }}</a>
                    @if ($canAct && $m->isOpen())
                        @if ($m->starts_at->isPast())
                            <form method="post" action="{{ route('meetings.close', $m) }}" class="flex flex-wrap gap-2">@csrf<label class="sr-only" for="mo-{{ $m->id }}">What happened</label><input id="mo-{{ $m->id }}" class="{{ $in }} w-44" name="outcome" maxlength="300" placeholder="What happened">
                                <button class="{{ $btn }}" name="result" value="held" type="submit">{{ __('It was held') }}</button><button class="{{ $btn }}" name="result" value="no_show" type="submit">{{ __('No-show') }}</button></form>
                        @endif
                        <details class="relative"><summary class="{{ $btn }} cursor-pointer list-none">{{ __('Move') }}</summary>
                            <form method="post" action="{{ route('meetings.reschedule', $m) }}" class="absolute end-0 z-10 mt-2 grid w-64 gap-2 rounded-2xl border border-line bg-surface p-3 shadow-pop">@csrf
                                <label class="sr-only" for="ms-{{ $m->id }}">New start</label><input id="ms-{{ $m->id }}" class="{{ $in }}" type="datetime-local" name="starts_at" value="{{ $time->input($m->starts_at->isPast() ? now()->addDay() : $m->starts_at) }}" required>
                                <label class="sr-only" for="ml-{{ $m->id }}">Length</label><select id="ml-{{ $m->id }}" class="{{ $in }}" name="minutes">@foreach (\App\Models\Meeting::MINUTES as $min)<option value="{{ $min }}" @selected($min === (int) $m->starts_at->diffInMinutes($m->ends_at))>{{ $min }} min</option>@endforeach</select>
                                <label class="sr-only" for="mr-{{ $m->id }}">Reason</label><input id="mr-{{ $m->id }}" class="{{ $in }}" name="reason" maxlength="300" placeholder="Reason (optional)">
                                <label class="flex items-center gap-2 text-[12.5px]"><input type="checkbox" name="overlap" value="1" class="size-4 accent-[var(--accent)]"> {{ __('Book it anyway if it overlaps') }}</label>
                                <button type="submit" class="h-9 rounded-lg bg-accent text-[13px] font-medium text-accent-ink">{{ __('Move it') }}</button></form></details>
                        <x-ui.confirm-delete :action="route('meetings.cancel', $m)" method="POST" message="{{ __('This meeting will be cancelled. Nobody is notified.') }}" label="{{ __('Cancel meeting') }}" confirm="{{ __('Yes, cancel it') }}"/>
                    @endif
                </div>
            </li>
        @endforeach
        @if ($meetings->isEmpty())<li class="text-[13.5px] text-ink-3">{{ __('No meeting is planned with this lead.') }}</li>@endif
    </ul>
    @if ($meetingsTotal > $meetings->count())<p class="mt-2 text-[12.5px] text-ink-3">Showing the latest {{ $meetings->count() }} of {{ number_format($meetingsTotal) }}. All of them are on the <a href="{{ route('meetings.index') }}" class="text-accent hover:underline">{{ __('Meetings') }}</a> page.</p>@endif

    @if ($canAct && ! in_array($lead->status, ['spam', 'duplicate', 'held'], true))
        <form method="post" action="{{ route('leads.meetings.store', $lead) }}" class="mt-4 grid gap-3 sm:grid-cols-[1.4fr_1fr]" novalidate x-data="busyForm" @submit="start" data-busy="Planning…">
            @csrf
            <div class="sm:col-span-2"><label class="mb-1 block text-[12.5px] font-medium text-ink-2" for="mt-title">{{ __('Title') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label><input class="{{ $in }} @error('title') border-late @enderror" id="mt-title" name="title" maxlength="150" value="{{ old('title', 'Call with '.$lead->fullName()) }}" required>@error('title')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror</div>
            <div><label class="mb-1 block text-[12.5px] font-medium text-ink-2" for="mt-start">{{ __('Start') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label><input class="{{ $in }} @error('starts_at') border-late @enderror" id="mt-start" type="datetime-local" name="starts_at" value="{{ ($errors->getBag('move')->any() ? $time->input(now()->addDay()->setTime(10, 0)) : old('starts_at', $time->input(now()->addDay()->setTime(10, 0)))) }}" required>@error('starts_at')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror</div>
            <div><label class="mb-1 block text-[12.5px] font-medium text-ink-2" for="mt-min">{{ __('Length') }}</label><select class="{{ $in }}" id="mt-min" name="minutes">@foreach (\App\Models\Meeting::MINUTES as $min)<option value="{{ $min }}" @selected((int) old('minutes', 30) === $min)>{{ $min }} min</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="sr-only" for="mt-loc">{{ __('Link or place (optional)') }}</label><input class="{{ $in }}" id="mt-loc" name="location" maxlength="190" placeholder="{{ __('Link or place (optional)') }}" value="{{ old('location') }}"></div>
            <label class="flex items-center gap-2 text-[13px] sm:col-span-2"><input type="checkbox" name="overlap" value="1" class="size-4 accent-[var(--accent)]"> {{ __('Book it anyway if it overlaps another meeting of the owner') }}</label>
            <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Plan meeting') }}</button><p class="mt-1.5 text-[12.5px] text-ink-3">{{ __('Nobody is invited. Download the .ics file to add it to a calendar.') }}</p></div>
        </form>
    @endif
</section>
