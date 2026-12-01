@extends('layouts.shell')
@section('title', __('Import or export leads'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.index') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>All leads</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Import or export leads') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Bring leads in from a file, with a preview before anything is saved. Owners, admins and managers can also download leads.') }}</p>
        <p class="mt-2 max-w-2xl text-[14px] text-ink-2">{{ __('Only want to know how fast your team replies?') }} <a href="{{ route('leads.audit') }}" class="font-medium text-accent underline">{{ __('Check reply speed from a file') }}</a>{{ __(', without importing anything.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <div class="min-w-0 flex-1">
            <section class="px-5 py-6 md:px-8" aria-label="{{ __('Upload a file') }}">
                <h2 class="{{ $h }}">{{ __('Step 1 of 4 · Upload a file') }}</h2>
                <form method="post" action="{{ route('leads.import.store') }}" enctype="multipart/form-data" novalidate class="mt-4 grid max-w-xl gap-3" x-data="busyForm" @submit="start" data-busy="Uploading…">@csrf
                    <div>
                        <label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="file">{{ __('CSV or Excel file (up to 2 MB, 5,000 rows)') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                        <input id="file" type="file" name="file" accept=".csv,.xlsx,text/csv" required aria-required="true" class="block w-full rounded-xl border @error('file') border-late @else border-line @enderror bg-surface text-[14px] file:me-3 file:h-11 file:border-0 file:bg-surface-3 file:px-4 file:text-[13.5px] file:font-medium file:text-ink-2">
                        @error('file')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                        <p class="mt-1.5 text-[12.5px] text-ink-3">Up to {{ number_format($maxRows) }} rows and 2 MB. The first row is the header. From Excel or Sheets, save the sheet as CSV. Nothing is saved until you have seen a preview and confirmed.</p>
                    </div>
                    <div><button type="submit" class="{{ $main }}">{{ __('Upload and continue') }}</button></div>
                </form>
            </section>

            <section class="border-t border-line" aria-label="{{ __('Recent imports') }}">
                <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Recent imports · {{ number_format($imports->total()) }}</h2>
                <ul role="list">
                    @forelse ($imports as $i)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-5 py-3 md:px-8">
                            <span class="min-w-0 flex-1 basis-48"><a href="{{ route('leads.import.show', $i) }}" class="block truncate text-[14px] font-medium text-accent hover:underline">{{ $i->filename }}</a><span class="block text-[12.5px] text-ink-3">{{ $i->user?->name ?? 'Removed user' }} · {{ number_format($i->total_rows) }} rows · {{ $i->created_at->diffForHumans() }}</span></span>
                            <span class="text-[13px] text-ink-2">@if ($i->status === 'done'){{ $i->created_count }} created, {{ $i->updated_count }} updated, {{ $i->skipped_count }} skipped, {{ $i->failed_count }} failed @else<span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $i->status === 'failed' ? 'bg-late-soft text-late' : 'bg-surface-3 text-ink-2' }}">{{ ucfirst($i->status) }}</span>@endif</span>
                        </li>
                    @empty
                        <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No imports yet.') }}</li>
                    @endforelse
                </ul>
                <x-ui.pager :page="$imports" noun="imports"/>
            </section>
        </div>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[400px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Export leads') }}">
            <h2 class="{{ $h }}">{{ __('Export leads') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Owners, admins and managers.') }}</p>
            @can('export')
                <form method="get" action="{{ route('leads.export') }}" novalidate class="mt-4 grid grid-cols-2 gap-3">
                    <div><label class="{{ $label }}" for="x-status">{{ __('Status') }}</label><select class="{{ $field }}" id="x-status" name="status"><option value="">{{ __('Any') }}</option>@foreach (\App\Models\Lead::STATUSES as $s)<option value="{{ $s }}">{{ ['received' => 'Received', 'routed' => 'Waiting for CRM', 'synced' => 'In CRM', 'retrying' => 'Retrying', 'dead' => 'Needs attention', 'duplicate' => 'Duplicate', 'spam' => 'Spam', 'held' => 'Held: no consent'][$s] ?? ucfirst($s) }}</option>@endforeach</select></div>
                    <div><label class="{{ $label }}" for="x-source">{{ __('Source') }}</label><select class="{{ $field }}" id="x-source" name="source"><option value="">{{ __('Any') }}</option>@foreach ($sources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                    <div><label class="{{ $label }}" for="x-tier">{{ __('Score band') }}</label><select class="{{ $field }}" id="x-tier" name="tier"><option value="">{{ __('Any') }}</option>@foreach (['hot', 'warm', 'cold', 'spam'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach</select></div>
                    <div><label class="{{ $label }}" for="x-temp">{{ __('Set by a person (hot, warm or cold)') }}</label><select class="{{ $field }}" id="x-temp" name="temperature"><option value="">{{ __('Any') }}</option>@foreach (['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach</select></div>
                    <div class="col-span-2"><label class="{{ $label }}" for="x-owner">{{ __('Owner') }}</label><select class="{{ $field }}" id="x-owner" name="owner"><option value="">{{ __('Any') }}</option><option value="none">{{ __('Unassigned') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
                    <div><label class="{{ $label }}" for="x-from">{{ __('Received from') }}</label><input class="{{ $field }}" id="x-from" type="date" name="from" min="2000-01-01" max="{{ now()->toDateString() }}"></div>
                    <div><label class="{{ $label }}" for="x-to">{{ __('Received until') }}</label><input class="{{ $field }}" id="x-to" type="date" name="to" min="2000-01-01" max="{{ now()->toDateString() }}"></div>
                    <div class="col-span-2"><button type="submit" class="inline-flex h-10 items-center rounded-xl border border-line-strong px-5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Download CSV') }}</button><p class="mt-2 text-[12.5px] text-ink-3">{{ __('Only leads you may read. The customer\'s own message is left out.') }}</p></div>
                </form>
            @else
                <p class="mt-4 text-[13.5px] text-ink-2">{{ __('Exporting is limited to managers, admins and owners. Ask one of them if you need a list.') }}</p>
            @endcan
        </aside>
    </div>
</div>
@endsection
