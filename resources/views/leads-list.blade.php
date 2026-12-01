@extends('layouts.shell')
@section('title', __('Leads'))

@php
    $hue = fn ($l) => crc32($l->fullName()) % 6;
    $initials = fn ($l) => strtoupper(mb_substr($l->first_name ?: $l->email, 0, 1).mb_substr($l->last_name ?? '', 0, 1));
    $tierDot = ['hot' => 'bg-late', 'warm' => 'bg-warn', 'cold' => 'bg-ink-3'];
    $needs = [\App\Models\Lead::STATUS_DEAD, \App\Models\Lead::STATUS_RETRYING, \App\Models\Lead::STATUS_HELD];
    $filtering = request()->hasAny(['q', 'status', 'tier', 'owner', 'source', 'sla', 'temperature', 'from', 'to', 'tag', 'since', 'field', 'fv']);
    // Saved views: the one whose filters are exactly the ones on screen is highlighted.
    $current = \App\Models\SavedView::clean(request()->query());
    $activeView = $current === [] ? null : $views->first(fn ($v) => $v->params === $current);
    $chip = 'inline-flex h-9 shrink-0 items-center rounded-full border px-3.5 text-[13px] font-medium transition';
    $canClose = auth()->user()->canAct();
    $canSelect = $canExport || $canReassign || $canClose;
    $statusOptions = ['' => 'Any status ('.number_format($total).')', 'attention' => 'Needs attention ('.number_format($attention).')'];
    foreach (['synced' => 'In CRM', 'retrying' => 'Retrying', 'dead' => 'Needs attention', 'held' => 'Held: no consent', 'duplicate' => 'Duplicates', 'spam' => 'Spam'] as $k => $text) { $statusOptions[$k] = $text.' ('.number_format($counts[$k] ?? 0).')'; }
    $select = 'h-10 rounded-xl border border-line bg-surface px-3 text-[13.5px] text-ink-2 outline-none transition hover:border-line-strong focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]" title="{{ __('A lead is an enquiry from a possible customer') }}">{{ __('Leads') }}</h1>
            <p class="mt-1 text-[14px] text-ink-2">{{ number_format($total) }} in total{!! $attention ? ', <a href="'.e(route('leads.list', ['status' => 'attention'])).'" class="font-medium text-warn hover:underline">'.e($attention).' need attention</a>' : '' !!}.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('contacts.index') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Contacts') }}</a>
            <a href="{{ route('companies.index') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Companies') }}</a>
            @if ($canExport && $leads->total() > 0)<a href="{{ route('leads.export', request()->query()) }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Export</a>@endif
            @if ($canAct)
                <a href="{{ route('leads.import') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Import') }}</a>
                <a href="{{ route('leads.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add lead</a>
            @endif
        </div>
    </header>

    @if ($unlinked ?? false)<p class="mx-5 mb-3 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">{{ __('Your login is not linked to a lead owner profile, so you only see leads you entered yourself. Ask an admin to link it under Owners.') }}</p>@elseif ($accessRestricted ?? false)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('You see the leads assigned to you and the ones you entered. Managers and admins see all leads.') }}</p>@endif

    {{-- Views: a name for a set of filters, shared by the whole workspace. --}}
    @if ($views->isNotEmpty() || ($filtering && $canAct))
        <nav class="flex flex-wrap items-center gap-2 px-5 pb-3 md:px-8" aria-label="{{ __('Saved views') }}">
            <a href="{{ route('leads.list') }}" class="{{ $chip }} {{ ! $filtering ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:bg-surface-3' }}" @if (! $filtering) aria-current="page" @endif>{{ __('All leads') }}</a>
            @foreach ($views as $v)
                <a href="{{ route('leads.list', $v->params) }}" class="{{ $chip }} {{ $activeView?->is($v) ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:bg-surface-3' }}" @if ($activeView?->is($v)) aria-current="page" @endif>{{ $v->name }}</a>
            @endforeach
            @if ($canAct && $views->isNotEmpty())
                <details class="relative" x-data="closer" @keydown.escape="close">
                    <summary class="{{ $chip }} cursor-pointer list-none border-transparent text-ink-3 hover:text-ink">{{ __('Edit views') }}</summary>
                    <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close') }}" tabindex="-1"></button>
                    <div role="dialog" aria-label="{{ __('Edit views') }}" class="fixed inset-x-4 top-[14%] z-50 mx-auto grid max-h-[70dvh] max-w-md gap-1 overflow-y-auto rounded-2xl border border-line bg-surface p-4 shadow-pop">
                        <p class="pb-2 text-[14px] font-semibold">{{ __('Your saved views') }}</p>
                        @foreach ($views as $v)
                            <div class="flex items-center justify-between gap-3 border-t border-line py-1.5 first:border-t-0">
                                <span class="min-w-0 truncate text-[14px]">{{ $v->name }}</span>
                                <x-ui.confirm-delete :action="route('views.destroy', $v)" message="{{ __('This view is deleted for everyone in the workspace. The leads are not affected.') }}" label="{{ __('Delete') }}" confirm="{{ __('Yes, delete view') }}"/>
                            </div>
                        @endforeach
                        <button type="button" @click="close" class="mt-2 h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Close') }}</button>
                    </div>
                </details>
            @endif
            @if ($filtering && $canAct && ! $activeView)
                <details class="relative" x-data="closer" @keydown.escape="close">
                    <summary class="{{ $chip }} cursor-pointer list-none border-dashed border-line-strong text-ink-2 hover:bg-surface-3">{{ __('Save this view') }}</summary>
                    <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close without saving') }}" tabindex="-1"></button>
                    <form method="post" action="{{ route('views.store') }}" role="dialog" aria-label="{{ __('Save this view') }}" novalidate class="fixed inset-x-4 top-[20%] z-50 mx-auto grid max-w-sm gap-3 rounded-2xl border border-line bg-surface p-5 shadow-pop">@csrf
                        @foreach ($current as $k => $val)<input type="hidden" name="filters[{{ $k }}]" value="{{ $val }}">@endforeach
                        <p class="text-[15px] font-semibold">{{ __('Save these filters as a view') }}</p>
                        <p class="text-[13px] text-ink-2">{{ collect($current)->map(fn ($val, $k) => match ($k) {
                            'since' => 'Received: '.(['today' => 'today', '7' => 'in the last 7 days', '30' => 'in the last 30 days'][$val] ?? $val),
                            'owner' => 'Owner: '.($val === 'none' ? 'unassigned' : ($owners->firstWhere('id', $val)?->name ?? $val)),
                            'source' => 'Source: '.($sources->firstWhere('id', $val)?->name ?? $val),
                            'sla' => 'Reply status: '.(['open' => 'waiting for a reply', 'breached' => 'missed the deadline'][$val] ?? $val),
                            'q' => 'Search: "'.$val.'"', 'tag' => 'Tag: '.$val, 'field' => 'Field: '.($customFields->firstWhere('id', (int) $val)?->name ?? $val), 'fv' => 'Value: '.$val, 'tier' => 'Score band: '.$val, 'status' => 'Status: '.$val, default => ucfirst($k).': '.$val,
                        })->implode(' · ') }}</p>
                        <div>
                            <label for="view-name" class="mb-1 block text-[13px] font-medium text-ink-2">{{ __('Name') }}<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                            <input id="view-name" name="name" required minlength="2" maxlength="40" autocomplete="off" placeholder="{{ __('Hot leads this week') }}" class="h-10 w-full rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
                        </div>
                        <button type="submit" class="h-11 rounded-xl bg-accent text-[14px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Save view') }}</button>
                        <button type="button" @click="close" class="h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</button>
                    </form>
                </details>
            @endif
        </nav>
    @endif

    <form method="get" action="{{ route('leads.list') }}" x-data="autoSubmit" class="flex flex-wrap items-center gap-2 px-5 pb-4 md:px-8">
        <div class="relative min-w-[220px] flex-1 md:max-w-xs">
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" @input="type" @search="type" maxlength="100" value="{{ request('q') }}" placeholder="{{ __('Search name, email or company') }}" aria-label="{{ __('Search leads') }}" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
        </div>
        <x-ui.pick name="status" label="{{ __('Status') }}" :value="request('status')" :options="$statusOptions"/>
        <x-ui.pick name="tier" label="{{ __('Score band') }}" :value="request('tier')" :options="['' => 'Any score band', 'hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold']"/>
        <x-ui.pick name="owner" label="{{ __('Owner') }}" :value="request('owner')" :options="collect(['' => 'Any owner', 'none' => 'Unassigned'])->union($owners->pluck('name', 'id')->all())->all()"/>
        <x-ui.pick name="source" label="{{ __('Source') }}" :value="request('source')" :options="collect(['' => 'Any source'])->union($sources->pluck('name', 'id')->all())->all()"/>
        <x-ui.pick name="sla" label="{{ __('Reply status') }}" :value="request('sla')" :options="['' => 'Any reply status', 'open' => 'Waiting for a reply', 'breached' => 'Missed the deadline']"/>
        <x-ui.pick name="since" label="{{ __('Received') }}" :value="request('since')" :options="['' => 'Any time', 'today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days']"/>
        @if ($tags->isNotEmpty() || request('tag'))<x-ui.pick name="tag" label="{{ __('Tag') }}" :value="request('tag')" :options="collect(['' => 'Any tag'])->union($tags->mapWithKeys(fn ($n) => [$n => $n])->all())->all()"/>@endif
        @if ($customFields->isNotEmpty())
            <x-ui.pick name="field" label="{{ __('Your own field') }}" :value="request('field')" :options="collect(['' => 'Any of your fields'])->union($customFields->pluck('name', 'id')->all())->all()"/>
            @if (request('field'))
                @php($pickedField = $customFields->firstWhere('id', (int) request('field')))
                <label for="fv" class="sr-only">Value of {{ $pickedField?->name ?? 'the field' }}</label>
                <input id="fv" type="text" name="fv" value="{{ is_string(request('fv')) ? request('fv') : '' }}" maxlength="100" list="fv-options" placeholder="{{ $pickedField?->kind === 'yes_no' ? 'yes or no' : 'Value' }}" class="h-10 w-40 rounded-xl border border-line bg-surface-2 px-3 text-[13.5px] outline-none placeholder:text-ink-3 focus:border-accent">
                @if ($pickedField?->kind === 'choice')<datalist id="fv-options">@foreach ((array) $pickedField->options as $opt)<option value="{{ $opt }}"></option>@endforeach</datalist>@endif
            @endif
        @endif
        <button class="sr-only" type="submit">{{ __('Apply') }}</button>
        @if ($filtering)<a href="{{ route('leads.list') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">{{ __('Clear') }}</a>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[11.5px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true">
            <span class="size-10 shrink-0"></span><span class="min-w-0 flex-1">{{ __('Lead and message') }}</span><span class="hidden w-40 shrink-0 xl:block">{{ __('Source') }}</span><span class="hidden w-36 shrink-0 xl:block">{{ __('Owner') }}</span><span class="w-24 shrink-0">{{ __('Temperature') }}</span><span class="w-20 shrink-0 text-end">{{ __('Received') }}</span>
        </div>
        <ul role="list">
            @forelse ($leads as $l)
                <li class="rise flex items-stretch border-b border-line transition-colors hover:bg-surface-2" style="--i: {{ min($loop->index, 8) }}">
                    @if ($canSelect)<label class="flex w-12 shrink-0 cursor-pointer items-center justify-center ps-5 md:ps-8"><input type="checkbox" name="ids[]" value="{{ $l->uuid }}" form="export-selected" class="size-4 accent-[var(--accent)]" aria-label="Select {{ $l->fullName() }}"></label>@endif
                    <a href="{{ route('leads.focus', $l->uuid) }}" class="group flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 md:flex-nowrap py-3.5 pe-5 {{ $canSelect ? 'ps-2' : 'ps-5 md:ps-8' }} md:pe-8">
                        <span class="av av-{{ $hue($l) }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $initials($l) }}</span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="flex items-center gap-2">
                                <span class="truncate text-[14.5px] font-semibold">{{ $l->fullName() }}</span>
                                @if (in_array($l->status, $needs, true))<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-medium text-warn">{{ __('Needs attention') }}</span>@endif
                                @if ($l->handover_at)<span class="shrink-0 rounded-md bg-late-soft px-1.5 py-0.5 text-[11px] font-medium text-late">{{ __('Needs a person') }}</span>@endif
                                @if ($l->awaitingFirstResponse())<span class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium {{ $l->sla_status === 'breached' ? 'bg-late-soft text-late' : 'bg-warn-soft text-warn' }}">{{ $l->sla_status === 'breached' ? 'Missed deadline' : 'Reply due in '.$l->first_response_due_at?->diffForHumans(null, true) }}</span>@endif
                                @if ($l->fast_track && $l->awaitingFirstResponse())<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-medium text-warn">{{ __('Fast track') }}</span>@elseif ($l->first_response_at)<span class="shrink-0 rounded-md bg-ok-soft px-1.5 py-0.5 text-[11px] font-medium text-ok">{{ __('Answered') }}</span>@endif
                            </span>
                            <span class="block truncate text-[13px] text-ink-3">{{ collect([$l->company, \Illuminate\Support\Str::limit(trim((string) $l->message), 70)])->filter()->implode(' · ') ?: 'No message' }}</span>
                            <span class="block truncate text-[12px] text-ink-3 xl:hidden">Owner: {{ $l->owner?->name ?? 'Unassigned' }} · {{ $l->source?->name ?? 'Direct' }}</span>
                            @if ($l->tags->isNotEmpty())<span class="mt-1 flex flex-wrap gap-1">@foreach ($l->tags->take(4) as $tg)<span class="rounded-md bg-surface-3 px-1.5 py-0.5 text-[11.5px] font-medium text-ink-2">{{ $tg->name }}</span>@endforeach @if ($l->tags->count() > 4)<span class="px-1 text-[11.5px] text-ink-3">+{{ $l->tags->count() - 4 }}</span>@endif</span>@endif
                        </span>
                        <span class="hidden w-40 shrink-0 truncate text-[13px] text-ink-2 xl:block">{{ $l->source?->name ?? 'Direct' }}</span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 xl:block">{{ $l->owner?->name ?? 'Unassigned' }}</span>
                        <span class="flex w-24 shrink-0 items-center gap-2 text-[13px] text-ink-2"><span class="size-2 rounded-full {{ $tierDot[$l->tier] ?? 'bg-ink-3' }}"></span>{{ ucfirst((string) $l->tier) }}</span>
                        <span class="w-20 shrink-0 text-end text-[12.5px] text-ink-3">{{ $l->received_at?->diffForHumans(null, true, true) }} ago</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <p class="text-[15px] font-medium">{{ $filtering ? 'No leads match these filters.' : 'No leads yet.' }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ $filtering ? 'Try fewer filters.' : 'New leads appear here the moment they arrive.' }}</p>
                </li>
            @endforelse
        </ul>
        @if ($canSelect && $leads->total() > 0)
            {{-- Tick leads, then either export them or give them to someone (that opens a page to check the list and choose the person before anything changes). --}}
            <form id="export-selected" method="get" action="{{ route('leads.export') }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 md:px-8">
                <input type="hidden" name="selected" value="1">
                @if ($canExport)<button type="submit" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Export selected (CSV)') }}</button>@endif
                @if ($canReassign)<button type="submit" formaction="{{ route('leads.bulk-assign') }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Give selected to someone…') }}</button>@endif
                @if ($canClose)<button type="submit" formaction="{{ route('leads.bulk-close') }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Close selected…') }}</button>@endif
                <span class="text-[12.5px] text-ink-3">Tick leads on the left. If none is ticked, nothing happens.@if ($canExport) Export takes up to 500 leads.@endif @if ($canReassign) Giving takes up to {{ \App\Http\Controllers\BulkAssignController::MAX }} at a time.@endif</span>
            </form>
        @endif
        <x-ui.pager :page="$leads" noun="leads"/>
    </div>
</div>
@endsection
