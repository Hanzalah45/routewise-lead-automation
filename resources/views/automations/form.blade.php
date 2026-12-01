@extends('layouts.shell')
@section('title', $automation->exists ? 'Edit automation' : 'New automation')

@php
    $conditions = old('conditions', $automation->conditions ?? []);
    $actions = old('actions', $automation->actions ?? []);
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $back = route('automations.index');
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-8 pb-5 md:px-10">
        <a href="{{ $back }}" class="text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Automations</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $automation->exists ? 'Edit '.$automation->name : 'New automation' }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Pick what starts it, optionally narrow it down, then say what it does.') }}</p>
    </header>
    @if ($errors->any())<p class="mx-5 mb-4 rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late md:mx-10" role="alert"><b>{{ __('Not saved.') }}</b> @if ($errors->count() > 1)Fix these:@endif @foreach ($errors->all() as $message)<span class="block">{{ $message }}</span>@endforeach</p>@endif

    <form method="post" action="{{ $automation->exists ? route('automations.update', $automation) : route('automations.store') }}" novalidate class="shrink-0 border-t border-line px-5 py-7 md:px-10">
        @csrf @if ($automation->exists) @method('PUT') @endif
        <div class="grid max-w-4xl gap-8">
            <section aria-label="{{ __('Name and trigger') }}" class="grid gap-5 sm:grid-cols-2">
                <x-ui.f-input name="name" label="{{ __('Name') }}" required minlength="2" maxlength="120" :value="$automation->name" hint="2 to 120 characters. Each automation needs its own name."/>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="trigger">{{ __('When this happens') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <select id="trigger" name="trigger" required class="h-11 w-full rounded-xl border border-line bg-surface px-3 text-[14.5px] outline-none focus:border-accent">@foreach (\App\Models\Automation::TRIGGERS as $key => $text)<option value="{{ $key }}" @selected(old('trigger', $automation->trigger) === $key)>{{ $text }}</option>@endforeach</select>
                </div>
            </section>

            <section aria-label="{{ __('Conditions') }}">
                <h2 class="{{ $h }}">{{ __('Only if') }} <span class="normal-case tracking-normal">{{ __('(optional, all must hold)') }}</span></h2>
                <p class="mt-1 text-[12.5px] text-ink-3">Lead facts go with the lead triggers. Deal facts go with the deal trigger. Up to {{ \App\Models\Automation::MAX_CONDITIONS }} conditions.</p>
                <div class="mt-3 grid gap-3">
                    @for ($i = 0; $i < \App\Models\Automation::MAX_CONDITIONS; $i++)
                        @php($c = $conditions[$i] ?? [])
                        <div class="grid gap-2 sm:grid-cols-[1.4fr_1fr_1fr]">
                            <div><label class="sr-only" for="cf{{ $i }}">Fact {{ $i + 1 }}</label>
                                <select class="{{ $field }}" id="cf{{ $i }}" name="conditions[{{ $i }}][field]"><option value="">{{ __('No condition') }}</option>
                                    @foreach (\App\Models\Automation::FIELDS as $group => $fields)<optgroup label="{{ ucfirst($group) }} facts">@foreach ($fields as $key => $text)<option value="{{ $key }}" @selected(($c['field'] ?? '') === $key)>{{ $text }}</option>@endforeach</optgroup>@endforeach
                                </select></div>
                            <div><label class="sr-only" for="co{{ $i }}">Operator {{ $i + 1 }}</label><select class="{{ $field }}" id="co{{ $i }}" name="conditions[{{ $i }}][op]">@foreach (\App\Models\Automation::OPERATORS as $key => $text)<option value="{{ $key }}" @selected(($c['op'] ?? 'eq') === $key)>{{ $text }}</option>@endforeach</select></div>
                            <div><label class="sr-only" for="cv{{ $i }}">Value {{ $i + 1 }}</label><input class="{{ $field }} @error('conditions.'.$i.'.value') border-late @enderror" id="cv{{ $i }}" name="conditions[{{ $i }}][value]" value="{{ $c['value'] ?? '' }}" maxlength="80" placeholder="{{ __('Value') }}"></div>
                            @error('conditions.'.$i.'.value')<p class="text-[12.5px] text-late sm:col-span-3">{{ $message }}</p>@enderror
                            @foreach (['type', 'body', 'due_in_hours', 'owner_id', 'stage_id'] as $part)@error('actions.'.$i.'.'.$part)<p class="text-[12.5px] text-late sm:col-span-3" role="alert">{{ $message }}</p>@enderror @endforeach
                        </div>
                    @endfor
                </div>
            </section>

            <section aria-label="{{ __('Actions') }}">
                <h2 class="{{ $h }}">{{ __('Then do') }} <span class="normal-case tracking-normal">{{ __('(in order)') }}</span></h2>
                <p class="mt-1 text-[12.5px] text-ink-3">Up to {{ \App\Models\Automation::MAX_ACTIONS }} actions. Leave "No action" to skip a slot.</p>
                <div class="mt-3 grid gap-3">
                    @for ($i = 0; $i < \App\Models\Automation::MAX_ACTIONS; $i++)
                        @php($a = $actions[$i] ?? [])
                        <div class="grid gap-3 rounded-2xl border border-line p-4 sm:grid-cols-3">
                            <div><label class="{{ $label }}" for="at{{ $i }}">Action {{ $i + 1 }}</label>
                                <select class="{{ $field }}" id="at{{ $i }}" name="actions[{{ $i }}][type]"><option value="">{{ __('No action') }}</option>@foreach (\App\Models\Automation::ACTIONS as $key => $text)<option value="{{ $key }}" @selected(($a['type'] ?? '') === $key)>{{ $text }}</option>@endforeach</select></div>
                            <div class="sm:col-span-2"><label class="{{ $label }}" for="ab{{ $i }}">{{ __('Text (for a task or a note)') }}</label><input class="{{ $field }}" id="ab{{ $i }}" name="actions[{{ $i }}][body]" value="{{ $a['body'] ?? '' }}" maxlength="500" placeholder="{{ __('For example: Call this lead and offer a demo') }}"></div>
                            <div><label class="{{ $label }}" for="ah{{ $i }}">{{ __('Task due in (hours)') }}</label><input class="{{ $field }} clock" id="ah{{ $i }}" type="number" inputmode="numeric" step="1" min="1" max="720" name="actions[{{ $i }}][due_in_hours]" value="{{ $a['due_in_hours'] ?? 24 }}"><p class="mt-1 text-[12px] text-ink-3">{{ __('1 to 720 hours') }}</p></div>
                            <div><label class="{{ $label }}" for="ao{{ $i }}">{{ __('Owner (to assign)') }}</label><select class="{{ $field }}" id="ao{{ $i }}" name="actions[{{ $i }}][owner_id]"><option value="">{{ __('Choose') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) ($a['owner_id'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                            <div><label class="{{ $label }}" for="as{{ $i }}">{{ __('Stage (to move to)') }}</label><select class="{{ $field }}" id="as{{ $i }}" name="actions[{{ $i }}][stage_id]"><option value="">{{ __('Choose') }}</option>@foreach ($stages as $s)<option value="{{ $s->id }}" @selected((string) ($a['stage_id'] ?? '') === (string) $s->id)>{{ $s->label ?? $s->name }}</option>@endforeach</select></div>
                            @foreach (['type', 'body', 'due_in_hours', 'owner_id', 'stage_id'] as $part)@error('actions.'.$i.'.'.$part)<p class="text-[12.5px] text-late sm:col-span-3" role="alert">{{ $message }}</p>@enderror @endforeach
                        </div>
                    @endfor
                </div>
            </section>

            <label class="flex min-h-11 cursor-pointer items-center gap-2.5 text-[14px] md:min-h-0"><input type="checkbox" name="enabled" value="1" class="size-4 accent-[var(--accent)]" @checked(old('enabled', $automation->enabled))>Turned on</label>
        </div>

        <p class="mt-6 max-w-4xl text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
        <div class="mt-4 flex max-w-4xl items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save automation') }}</button>
            <a href="{{ $back }}" class="h-11 content-center rounded-xl px-4 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
