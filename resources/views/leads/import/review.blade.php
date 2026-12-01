@extends('layouts.shell')
@section('title', __('Review import'))

@php
    $a = $analysis;
    $policy = $import->options['duplicates'] ?? 'skip';
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $th = 'px-3 py-2 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3';
    $blocked = $a['ready'] + ($policy === 'review' ? $a['existing_duplicates'] : 0) + ($policy === 'fill_blanks' ? $a['existing_duplicates'] : 0) === 0;
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.import') }}" class="text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Import or export</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]"><span class="text-ink-3">{{ __('3 of 4 ·') }}</span> {{ __('Review before importing') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $import->filename }}. Nothing has been saved yet.</p>
    </header>

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-5 md:px-8">
        <x-ui.stat label="{{ __('Rows in the file') }}">{{ number_format($a['total']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Ready to import') }}" note="{{ __('New people with valid details') }}">{{ number_format($a['ready']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Already leads') }}" :note="\App\Models\LeadImport::POLICIES[$policy]">{{ number_format($a['existing_duplicates']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Repeated in the file') }}" note="{{ __('Only the first one is used') }}">{{ number_format($a['in_file_duplicates']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Will not import') }}" note="{{ __('Missing or invalid details') }}" :alert="$a['invalid'] > 0">{{ number_format($a['invalid']) }}</x-ui.stat>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-[1.4fr_1fr]">
        <section class="min-w-0 xl:border-e xl:border-line" aria-label="{{ __('How the first rows will look') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('How the first rows will look') }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[780px] text-[13.5px]">
                <thead><tr class="border-y border-line bg-surface-2"><th class="{{ $th }} ps-5 md:ps-8">{{ __('Line') }}</th><th class="{{ $th }}">{{ __('Name') }}</th><th class="{{ $th }}">{{ __('Email or phone') }}</th><th class="{{ $th }}">{{ __('Owner') }}</th><th class="{{ $th }}">{{ __('Temperature') }}</th><th class="{{ $th }} pe-5 md:pe-8">{{ __('Check') }}</th></tr></thead>
                <tbody>@foreach ($a['sample'] as $r)
                    <tr class="border-b border-line align-top">
                        <td class="clock px-3 py-3 ps-5 text-ink-3 md:ps-8">{{ $r['line'] }}</td>
                        <td class="px-3 py-3">{{ $r['name'] ?: 'No name' }}<span class="block text-[12px] text-ink-3">{{ $r['company'] }}</span></td>
                        <td class="min-w-[12rem] px-3 py-3 [overflow-wrap:anywhere]">{{ $r['email'] ?: ($r['phone'] ?: 'None') }}</td>
                        <td class="px-3 py-3">{{ $r['owner'] ?? ($owner?->name ?? 'By routing rules') }}</td>
                        <td class="px-3 py-3">{{ ucfirst($r['temperature'] ?? ($import->options['temperature'] ?? '')) ?: 'Not set' }}</td>
                        <td class="px-3 py-3 pe-5 md:pe-8">@if ($r['problem'])<span class="block min-w-[10rem] text-[13px] text-late">{{ $r['problem'] }}</span>@else<span class="rounded-full bg-ok-soft px-2 py-0.5 text-[12px] font-medium text-ok">{{ __('Ready') }}</span>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        </section>
        <section class="min-w-0 border-t border-line xl:border-t-0" aria-label="{{ __('What needs attention') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8 xl:px-6">{{ __('What needs attention') }}</h2>
            <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8 xl:px-6">@if (count($a['problems']) < $a['invalid'] + $a['in_file_duplicates'])The first {{ count($a['problems']) }} are shown here. Every problem row is in the file you can download after the import.@else All problems are shown.@endif</p>
            <ul role="list">
                @forelse ($a['problems'] as $p)
                    <li class="border-t border-line px-5 py-2.5 text-[13px] md:px-8 xl:px-6"><b>Line {{ $p['line'] }}</b> <span class="text-ink-2">{{ $p['message'] }}</span></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No problems found.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    <p class="max-w-4xl shrink-0 border-t border-line px-5 py-5 text-[12.5px] leading-5 text-ink-3 md:px-8">Rows that are skipped or fail are listed in a file you can download after the import, with the reason for each. Imported leads are scored and routed like any other lead, saved to the CRM, and no automatic message is sent to them. Plan limits still apply.@if ($import->total_rows > 500) This file is large, so it imports in the background. You can leave this page and come back to see progress.@endif</p>

    <form method="post" action="{{ route('leads.import.confirm', $import) }}" x-data="busyForm" x-on:submit="start" data-busy="Importing…" class="flex shrink-0 items-center gap-3 border-t border-line px-5 py-5 md:px-8">
        @csrf
        <button type="submit" @disabled($blocked) class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98] disabled:cursor-not-allowed disabled:opacity-50">Import {{ number_format($a['ready']) }} {{ $a['ready'] === 1 ? 'lead' : 'leads' }}</button>
        <a href="{{ route('leads.import.map', $import) }}" class="inline-flex h-11 items-center rounded-xl border border-line-strong px-5 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Change the columns') }}</a>
        @if ($blocked)<span class="text-[12.5px] text-ink-3">{{ __('Nothing here can be imported. Change the columns or the file.') }}</span>@endif
    </form>
</div>
@endsection
