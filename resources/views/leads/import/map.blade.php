@extends('layouts.shell')
@section('title', __('Choose columns'))

@php
    $mapping = old('mapping', $import->mapping ?? []);
    $options = old() ? ['duplicates' => old('duplicates'), 'owner_id' => old('owner_id'), 'temperature' => old('temperature')] : ($import->options ?? []);
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.import') }}" class="text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Import or export</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]"><span class="text-ink-3">{{ __('2 of 4 ·') }}</span> {{ __('Choose the columns') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $import->filename }} · {{ number_format($import->total_rows) }} rows. Tell HizFlow which column holds which field. A first guess is filled in; correct it where needed.</p>
    </header>
    @error('mapping')<p class="mx-5 mb-3 rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late md:mx-8" role="alert">{{ $message }}</p>@enderror

    <form method="post" action="{{ route('leads.import.mapping', $import) }}" novalidate class="shrink-0">
        @csrf
        <div class="flex flex-col border-t border-line lg:flex-row">
            <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="{{ __('Lead fields') }}">
                <h2 class="{{ $h }}">{{ __('Lead fields') }}</h2>
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Needed: a name, and an email or a phone number.') }}</p>
                <div class="mt-4 grid max-w-xl gap-3">
                    @foreach (\App\Models\LeadImport::targets() as $target => $text)
                        <div class="grid grid-cols-[1fr_1.2fr] items-center gap-3">
                            <label class="text-[13.5px] font-medium" for="m-{{ $target }}">{{ $text }}</label>
                            <select class="{{ $field }}" id="m-{{ $target }}" name="mapping[{{ $target }}]"><option value="">{{ __('Not in the file') }}</option>@foreach ($import->headers as $hd)<option value="{{ $hd }}" @selected(($mapping[$target] ?? null) === $hd)>{{ $hd }}</option>@endforeach</select>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="w-full shrink-0 border-t border-line lg:w-[400px] lg:border-s lg:border-t-0">
                <section class="px-5 py-6 lg:px-6" aria-label="{{ __('If a person is already a lead') }}">
                    <h2 class="{{ $h }}">{{ __('If a person is already a lead') }}</h2>
                    <fieldset class="mt-3 grid gap-2.5 border-0 p-0">
                        <legend class="sr-only">{{ __('If a person is already a lead') }}</legend>
                        @foreach (\App\Models\LeadImport::POLICIES as $key => $text)
                            <label class="flex cursor-pointer items-start gap-2.5 text-[14px]"><input type="radio" name="duplicates" value="{{ $key }}" class="mt-1 size-4 accent-[var(--accent)]" @checked(($options['duplicates'] ?? 'skip') === $key)>{{ $text }}</label>
                        @endforeach
                    </fieldset>
                    <p class="mt-3 text-[12.5px] text-ink-3">{{ __('A person counts as already a lead when the email or the phone number matches. Nothing already on a lead is ever overwritten.') }}</p>
                </section>
                <section class="border-t border-line px-5 py-6 lg:px-6" aria-label="{{ __('For every new lead') }}">
                    <h2 class="{{ $h }}">{{ __('For every new lead') }}</h2>
                    <div class="mt-3 grid gap-4">
                        <div><label class="{{ $label }}" for="owner_id">{{ __('Owner') }}</label><select class="{{ $field }}" id="owner_id" name="owner_id"><option value="">{{ __('Choose by the routing rules') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) ($options['owner_id'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select><p class="mt-1 text-[12.5px] text-ink-3">{{ __('An owner email column in the file wins over this.') }}</p></div>
                        <div><label class="{{ $label }}" for="temperature">{{ __('Temperature') }}</label><select class="{{ $field }}" id="temperature" name="temperature"><option value="">{{ __('Not set: show the calculated tier') }}</option>@foreach (['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected(($options['temperature'] ?? null) === $t)>{{ ucfirst($t) }}</option>@endforeach</select></div>
                    </div>
                    <label class="mt-4 flex cursor-pointer items-start gap-2.5 text-[14px]"><input type="checkbox" name="start_clock" value="1" class="mt-1 size-4 accent-[var(--accent)]" @checked(! empty($options['start_clock']))><span>{{ __('Start the reply timer and tell the owners') }}<span class="block text-[12.5px] text-ink-3">{{ __('Leave this off for a list of past customers or leads someone is already handling: nobody is alerted and nothing shows as overdue. Turn it on for fresh leads that are still waiting for a first reply.') }}</span></span></label>
                </section>
            </div>
        </div>

        <section class="border-t border-line" aria-label="{{ __('The first rows of your file') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('The first rows of your file') }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-[13px]">
                <thead><tr class="border-y border-line bg-surface-2"><th class="px-3 py-2 ps-5 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3 md:ps-8">{{ __('Line') }}</th>@foreach ($import->headers as $hd)<th class="px-3 py-2 text-start text-[12px] font-medium tracking-wide text-ink-3">{{ $hd }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($preview as $line => $row)<tr class="border-b border-line"><td class="clock px-3 py-2.5 ps-5 text-ink-3 md:ps-8">{{ $line }}</td>@foreach ($import->headers as $hd)<td class="px-3 py-2.5">{{ \Illuminate\Support\Str::limit($row[$hd] ?? '', 40) }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
        </section>

        <div class="flex items-center gap-3 border-t border-line px-5 py-5 md:px-8">
            <button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Check the file') }}</button>
            <a href="{{ route('leads.import') }}" class="h-11 content-center rounded-xl px-4 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
