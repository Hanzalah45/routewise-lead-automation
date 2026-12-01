@extends('layouts.shell')
@section('title', __('How fast do you reply?'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.import') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><span class="inline-block rtl:rotate-180" aria-hidden="true">&larr;</span> {{ __('Import or export leads') }}</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('How fast do you reply?') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Upload a file of past leads. You get how long people waited for a first reply, how many were never answered, and who waited longest. Nothing is saved as a lead and nobody is contacted.') }}</p>
    </header>

    <div class="border-t border-line px-5 py-6 md:px-8">
        <h2 class="{{ $h }}">{{ __('Your file') }}</h2>
        <form method="post" action="{{ route('leads.audit.store') }}" enctype="multipart/form-data" novalidate class="mt-4 grid max-w-xl gap-3" x-data="busyForm" @submit="start" data-busy="Reading the file...">
            @csrf
            <div>
                <label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="file">CSV or Excel file (up to 2 MB, {{ number_format($maxRows) }} rows) <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                <input id="file" type="file" name="file" accept=".csv,.xlsx,text/csv" required aria-required="true" @error('file') aria-invalid="true" @enderror class="block w-full rounded-xl border @error('file') border-late @else border-line @enderror bg-surface px-3 py-2 text-[13.5px]">
                @error('file')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
            </div>
            <div><button type="submit" class="{{ $main }}">{{ __('Upload and continue') }}</button></div>
        </form>
    </div>

    <div class="border-t border-line px-5 py-6 md:px-8">
        <h2 class="{{ $h }}">{{ __('What the file needs') }}</h2>
        <ul class="mt-3 max-w-2xl list-disc space-y-1.5 ps-5 text-[14px] text-ink-2">
            <li>{{ __('One row per lead, with a header row on top.') }}</li>
            <li>{{ __('A column with') }} <b>{{ __('when the lead arrived') }}</b>{{ __(', for example "Created" or "Date received".') }}</li>
            <li>{{ __('A column with') }} <b>{{ __('when someone first replied') }}</b>{{ __('. Leave it empty for leads nobody replied to.') }}</li>
            <li>{{ __('Optional: a name column and a value column.') }}</li>
        </ul>
        <p class="mt-3 max-w-2xl text-[13px] text-ink-3">{{ __('Only the dates in your file are counted. Evenings and weekends are counted like any other time, so a lead that arrived overnight will look slow.') }}</p>
    </div>
</div>
@endsection
