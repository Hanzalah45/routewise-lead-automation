@extends('layouts.shell')
@section('title', __('Import result'))

@php $btn = 'inline-flex h-10 items-center rounded-xl border border-line-strong px-5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3'; @endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.import') }}" class="text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Import or export</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]"><span class="text-ink-3">{{ __('4 of 4 ·') }}</span> {{ __('Import result') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $import->filename }} · started by {{ $import->user?->name ?? 'a removed user' }} · {{ app(\App\Support\WorkspaceTime::class)->show($import->created_at, 'j M Y, H:i') }}</p>
    </header>

    @if ($import->status === 'failed')
        <p class="mx-5 mb-4 shrink-0 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late md:mx-8" role="alert"><b>{{ __('The import did not finish.') }}</b> {{ $import->fatal }} Leads saved before it stopped are kept. Run the file again: rows that were already saved are not created twice.</p>
    @elseif (in_array($import->status, ['queued', 'running'], true))
        <p class="mx-5 mb-4 shrink-0 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn md:mx-8" role="status"><b>{{ $import->status === 'queued' ? 'Waiting to start.' : 'Importing.' }}</b> {{ number_format($import->processed_rows) }} of {{ number_format($import->total_rows) }} rows done so far. Reload this page to see progress. If the number does not move after a few minutes, ask your admin to check that background jobs are running.</p>
    @else
        <p class="mx-5 mb-4 shrink-0 rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok md:mx-8" role="status"><b>{{ __('Import finished.') }}</b> {{ __('Every row is accounted for below.') }}</p>
    @endif

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-5 md:px-8">
        <x-ui.stat label="{{ __('Created') }}">{{ number_format($import->created_count) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Updated') }}">{{ number_format($import->updated_count) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Skipped (already leads)') }}">{{ number_format($import->skipped_count) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Not imported (missing or invalid details)') }}" :alert="$import->failed_count > 0">{{ number_format($import->failed_count) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Rows in the file') }}">{{ number_format($import->total_rows) }}</x-ui.stat>
    </div>

    <div class="flex shrink-0 flex-wrap gap-2 border-t border-line px-5 py-5 md:px-8">
        @if ($import->errors_path)<a href="{{ route('leads.import.problems', $import) }}" class="inline-flex h-10 items-center rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Download the skipped and failed rows') }}</a>@endif
        <a href="{{ route('leads.index') }}" class="{{ $btn }}">{{ __('See the leads') }}</a>
        <a href="{{ route('leads.import') }}" class="{{ $btn }}">{{ __('Import another file') }}</a>
    </div>
</div>
@endsection
