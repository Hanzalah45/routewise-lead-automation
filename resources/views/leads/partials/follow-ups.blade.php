{{-- Next actions on a lead: what was promised, when, and what happened. Times are shown in the workspace's time zone. --}}
@php
    $canAct = auth()->user()->canAct();
    $defaultDue = $time->input(now()->addDay()->setTime(9, 0));
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $in = 'h-9 w-full rounded-lg border border-line bg-surface px-2.5 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent';
@endphp
<section class="border-t border-line px-5 py-6 md:px-8" id="follow-ups" aria-label="{{ __('Next actions') }}">
    <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Next actions') }} <span class="normal-case tracking-normal">· times in {{ $time->zone() }}</span></h2>
    <ul role="list" class="mt-3">
        @forelse ($followUps as $f)
            <li class="border-t border-line py-3 first:border-0">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="text-[14px] font-medium">{{ \App\Models\FollowUp::KINDS[$f->kind] }}</span>
                    @if ($f->isOverdue())<span class="rounded-full bg-late-soft px-2 py-0.5 text-[12px] font-medium text-late">{{ __('Overdue') }}</span>@else<span class="rounded-full bg-surface-3 px-2 py-0.5 text-[12px] font-medium text-ink-2">{{ __('Planned') }}</span>@endif
                    @if ($f->reschedules)<span class="text-[12px] text-ink-3">moved {{ $f->reschedules }} {{ $f->reschedules === 1 ? 'time' : 'times' }}</span>@endif</div>
                <p class="text-[13px] text-ink-2">{{ $time->show($f->due_at) }} · {{ $f->owner?->name ?? 'Unassigned' }}</p>
                @if ($f->note)<p class="text-[13px] text-ink-3">{{ $f->note }}</p>@endif
                @if ($canAct)
                    <div class="mt-2 flex flex-wrap items-start gap-2">
                        <form method="post" action="{{ route('followups.complete', $f) }}" class="flex min-w-0 flex-1 basis-64 gap-2">@csrf<input class="{{ $in }}" name="outcome" maxlength="300" placeholder="{{ __('What happened (optional)') }}" aria-label="{{ __('What happened') }}"><button type="submit" class="{{ $btn }} shrink-0">{{ __('Done') }}</button></form>
                        <details class="relative"><summary class="{{ $btn }} cursor-pointer list-none">{{ __('Move') }}</summary>
                            <form method="post" action="{{ route('followups.reschedule', $f) }}" class="absolute end-0 z-10 mt-2 grid w-64 gap-2 rounded-2xl border border-line bg-surface p-3 shadow-pop">@csrf
                                <label class="sr-only" for="fm-{{ $f->id }}">New time</label><input id="fm-{{ $f->id }}" class="{{ $in }}" type="datetime-local" name="due_at" value="{{ $time->input($f->due_at->isPast() ? now()->addDay() : $f->due_at) }}" required>
                                <label class="sr-only" for="fr-{{ $f->id }}">Reason</label><input id="fr-{{ $f->id }}" class="{{ $in }}" name="reason" maxlength="300" placeholder="Reason (optional)">
                                <button type="submit" class="h-9 rounded-lg bg-accent text-[13px] font-medium text-accent-ink">{{ __('Move it') }}</button></form></details>
                        <x-ui.confirm-delete :action="route('followups.cancel', $f)" method="POST" message="{{ __('This follow-up will be cancelled.') }}" label="{{ __('Cancel follow-up') }}" confirm="{{ __('Yes, cancel it') }}"/>
                    </div>
                @endif
            </li>
        @empty
            <li class="text-[13.5px] text-ink-3">{{ __('Nothing is planned for this lead. Write down the next step so it is not forgotten.') }}</li>
        @endforelse
    </ul>

    @if ($canAct)
        <form method="post" action="{{ route('leads.followups.store', $lead) }}" class="mt-4 grid max-w-xl gap-3 sm:grid-cols-[1fr_1.4fr]" novalidate x-data="busyForm" @submit="start" data-busy="Saving…">
            @csrf
            <div><label class="mb-1 block text-[12.5px] font-medium text-ink-2" for="fu-kind">{{ __('What to do') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label><select class="{{ $in }} @error('kind') border-late @enderror" @error('kind') aria-invalid="true" @enderror id="fu-kind" name="kind" required><option value="" @selected(! old('kind'))>{{ __('Choose…') }}</option>@foreach (\App\Models\FollowUp::KINDS as $k => $text)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $text }}</option>@endforeach</select>@error('kind')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror</div>
            <div><label class="mb-1 block text-[12.5px] font-medium text-ink-2" for="fu-due">{{ __('When') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label><input class="{{ $in }} @error('due_at') border-late @enderror" @error('due_at') aria-invalid="true" @enderror id="fu-due" type="datetime-local" name="due_at" value="{{ $errors->getBag('move')->any() ? $defaultDue : old('due_at', $defaultDue) }}" required>@error('due_at')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label class="sr-only" for="fu-note">{{ __('Note (optional)') }}</label><input class="{{ $in }}" id="fu-note" name="note" maxlength="300" placeholder="{{ __('Note (optional, up to 300 characters)') }}" value="{{ old('note') }}"></div>
            <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Schedule') }}</button></div>
        </form>
    @endif

    @if ($doneFollowUps->isNotEmpty())
        <ul class="mt-4 grid gap-1 border-t border-line pt-3 text-[12.5px] text-ink-3" role="list">
            @foreach ($doneFollowUps as $d)<li>{{ \App\Models\FollowUp::KINDS[$d->kind] }} {{ $d->status === 'done' ? 'done' : 'cancelled' }} {{ $time->show($d->completed_at) }}@if ($d->outcome): {{ $d->outcome }}@endif</li>@endforeach
        </ul>
    @endif
</section>
