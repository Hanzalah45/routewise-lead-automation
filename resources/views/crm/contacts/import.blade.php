@extends('layouts.shell')
@section('title', __('Import contacts'))

@php
    $result = session('import_result');
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('contacts.index') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>All contacts</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Import contacts') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Upload a CSV file. Contacts are matched by email: existing ones are updated, new ones are created.') }}</p>
    </header>

    @if ($result)
        @if ($result['fatal'])
            <p class="mx-5 mb-4 shrink-0 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late md:mx-8" role="alert"><b>{{ __('Nothing was imported.') }}</b> {{ $result['fatal'] }}</p>
        @else
            <p class="mx-5 mb-4 shrink-0 rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok md:mx-8" role="status"><b>{{ __('Import finished.') }}</b> {{ number_format($result['created']) }} created, {{ number_format($result['updated']) }} updated, {{ number_format($result['skipped']) }} skipped.</p>
            @if ($result['errors'])
                <section class="shrink-0 border-t border-line" aria-label="{{ __('Skipped rows') }}">
                    <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8">Skipped rows · {{ number_format($result['skipped']) }}</h2>
                    <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8">@if ($result['skipped'] > count($result['errors'])){{ 'Showing the first '.count($result['errors']).' of '.number_format($result['skipped']).' skipped rows. ' }}@endif Fix these lines in your file and import it again. Rows that were fine are already saved; skipped rows are not.</p>
                    <ul role="list">@foreach ($result['errors'] as $e)<li class="flex gap-4 border-t border-line px-5 py-2.5 text-[13.5px] md:px-8"><span class="clock w-20 shrink-0 text-ink-3">Line {{ $e['line'] }}</span><span>{{ $e['message'] }}</span></li>@endforeach</ul>
                </section>
            @endif
        @endif
    @endif

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="{{ __('Upload') }}">
            <h2 class="{{ $h }}">{{ __('Upload') }}</h2>
            <form method="post" action="{{ route('contacts.import.store') }}" enctype="multipart/form-data" novalidate class="mt-4 grid max-w-xl gap-3" x-data="busyForm" @submit="start" data-busy="Importing…">@csrf
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="file">{{ __('CSV file') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <input id="file" type="file" name="file" accept=".csv,text/csv" required aria-required="true" class="block w-full rounded-xl border @error('file') border-late @else border-line @enderror bg-surface text-[14px] file:me-3 file:h-11 file:border-0 file:bg-surface-3 file:px-4 file:text-[13.5px] file:font-medium file:text-ink-2">
                    @error('file')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Import') }}</button>
                    @can('export')<a href="{{ route('contacts.export') }}" class="inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Export current contacts') }}</a>@else<span class="text-[12.5px] text-ink-3">{{ __('Ask a manager to export contacts.') }}</span>@endcan
                </div>
            </form>
        </section>
        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[420px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('File format') }}">
            <h2 class="{{ $h }}">{{ __('File format') }}</h2>
            <p class="mt-3 text-[13.5px] text-ink-2">{{ __('The first row is a header.') }} <b class="text-ink">{{ __('email') }}</b> is required on every row; rows without an email address are skipped. Other columns are optional. A semicolon-separated file from Excel is fine.</p>
            <p class="clock mt-2 break-words rounded-lg bg-surface-2 px-3 py-2 text-[12.5px]">{{ implode(', ', $columns) }}</p>
            <ul class="mt-3 grid list-disc gap-1 ps-5 text-[13px] text-ink-2">
                <li>Up to {{ number_format($maxRows) }} rows and 1 MB per file.</li>
                <li>{{ __('A blank cell leaves an existing value unchanged.') }}</li>
                <li>{{ __('Country is a two-letter code such as US or DE.') }}</li>
                <li>{{ __('A company is matched by name or created.') }}</li>
            </ul>
        </aside>
    </div>
</div>
@endsection
