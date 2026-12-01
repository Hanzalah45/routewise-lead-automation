@extends('layouts.shell')
@section('title', __('Privacy requests'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-10 items-center justify-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $c = $found['counts'] ?? [];
    $labels = ['leads' => 'Leads', 'contacts' => 'Contacts', 'messages' => 'Messages', 'files' => 'Files on their leads', 'events' => 'History lines', 'follow_ups' => 'Follow-ups', 'meetings' => 'Meetings', 'calls' => 'Calls',
        'notes' => 'Notes on contacts', 'deals' => 'Deals linked to them', 'unmatched' => 'Unmatched messages', 'in_trash' => 'Copies in the trash', 'merge_copies' => 'Saved copies of merged leads', 'demo_crm' => 'Demo CRM contacts'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Privacy requests') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('When someone asks to see or delete what you hold about them, find them here by email address or phone number. You can download a copy, or erase their personal data. Only admins and owners can use this page.') }}</p>
    </header>

    <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Find a person') }}">
        <form method="get" action="{{ route('privacy.index') }}" class="flex max-w-xl flex-wrap items-end gap-3" novalidate>
            <div class="min-w-0 flex-1 basis-64">
                <label for="q" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Their email address or phone number') }}<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                <input id="q" name="q" value="{{ $q }}" maxlength="254" required autocomplete="off" placeholder="priya@example.com or +1 415 555 0123" @if ($error) aria-invalid="true" aria-describedby="q-err" @endif
                       class="h-11 w-full rounded-xl border bg-surface px-3.5 text-[14.5px] outline-none transition placeholder:text-ink-3 focus:border-accent {{ $error ? 'border-late' : 'border-line' }}">
                @if ($error)<p id="q-err" class="mt-1.5 text-[12.5px] text-late">{{ $error }}</p>@endif
            </div>
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Find') }}</button>
        </form>
        <p class="mt-2 max-w-xl text-[12.5px] text-ink-3">{{ __('For a phone number, type the country code (for example +44). Spaces and dashes do not matter.') }}</p>
    </section>

    @if ($found !== null)
        <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('What is held') }}" aria-live="polite">
            @if ($nothing)
                <p class="max-w-xl rounded-xl bg-surface-2 px-4 py-3 text-[14px] text-ink-2" role="status">{{ __('Nothing is held about') }} <b class="text-ink">{{ $id['shown'] }}</b>{{ __('. Check the spelling, or try their other email address or phone number. Leads that were already erased do not show here.') }}</p>
            @else
                <h2 class="{{ $h }}">{{ __('Held about') }} <span class="normal-case tracking-normal text-ink-2">{{ $id['shown'] }}</span></h2>
                <dl class="mt-3 grid max-w-2xl grid-cols-2 gap-x-6 gap-y-2 sm:grid-cols-3">
                    @foreach ($labels as $key => $label)
                        @if (! empty($c[$key]))<div><dt class="text-[12.5px] text-ink-3">{{ $label }}</dt><dd class="text-[18px] font-semibold">{{ number_format($c[$key]) }}</dd></div>@endif
                    @endforeach
                </dl>

                <ul class="mt-5 grid max-w-2xl gap-1.5" role="list">
                    @foreach ($found['leads'] as $l)<li class="text-[13.5px] text-ink-2"><span class="rounded-full bg-surface-3 px-2 py-0.5 text-[11.5px] font-medium">{{ __('Lead') }}</span> {{ $l->fullName() }} · received {{ $l->received_at?->format('j M Y') }}</li>@endforeach
                    @foreach ($found['contacts'] as $ct)<li class="text-[13.5px] text-ink-2"><span class="rounded-full bg-surface-3 px-2 py-0.5 text-[11.5px] font-medium">{{ __('Contact') }}</span> {{ $ct->fullName() }}</li>@endforeach
                </ul>

                @if ($found['team_member'])
                    <p class="mt-5 max-w-2xl rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="note">{{ __('This address belongs to a member of your team. It cannot be erased here: remove them on the') }} <a href="{{ route('members.index') }}" class="font-medium underline">{{ __('People') }}</a> {{ __('page.') }}</p>
                @endif
                @if ($externalCrm && $found['sent_to_crm'] > 0)
                    <p class="mt-5 max-w-2xl rounded-xl bg-surface-2 px-4 py-3 text-[13.5px] text-ink-2" role="note">{{ $found['sent_to_crm'] }} of these leads {{ $found['sent_to_crm'] === 1 ? 'was' : 'were' }} sent to your CRM. If that is a CRM outside HizFlow, delete the person there too: erasing here cannot reach it.</p>
                @endif

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <a href="{{ route('privacy.export', ['q' => $q]) }}" class="{{ $btn }}">Download their data</a>
                    @unless ($found['team_member'])
                        <details class="relative" x-data="closer" @keydown.escape="close">
                            <summary class="inline-flex h-10 cursor-pointer list-none items-center rounded-xl border border-late px-4 text-[13.5px] font-medium text-late transition hover:bg-late-soft">{{ __('Erase their data…') }}</summary>
                            <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close without erasing') }}" tabindex="-1"></button>
                            <form method="post" action="{{ route('privacy.erase') }}" role="alertdialog" aria-label="{{ __('Erase their data') }}" class="fixed inset-x-4 top-[12%] z-50 mx-auto grid max-h-[80dvh] max-w-md gap-3 overflow-y-auto rounded-2xl border border-line bg-surface p-5 shadow-pop" novalidate>
                                @csrf
                                <input type="hidden" name="q" value="{{ $q }}">
                                <p class="text-[15px] font-semibold">Erase everything that identifies {{ $id['shown'] }}?</p>
                                <ul class="list-disc ps-5 text-[13.5px] text-ink-2">
                                    <li>{{ __('Their name, email, phone, what they wrote, and the text of their messages and calls are removed.') }}</li>
                                    <li>{{ __('Their leads stay as "Erased person", so your counts and reply times stay true.') }}</li>
                                    <li>{{ __('Contacts and their notes, and copies in the trash, are deleted.') }}</li>
                                    <li><b class="text-ink">{{ __('This cannot be undone.') }}</b> {{ __('Copies in backups and in other systems (your own CRM, WhatsApp, email and phone providers) are not touched.') }}</li>
                                </ul>
                                <div>
                                    <label for="reference" class="mb-1 block text-[13px] font-medium text-ink-2">{{ __('Request reference (optional)') }}</label>
                                    <input id="reference" name="reference" maxlength="120" placeholder="{{ __('Ticket number, or the date they asked') }}" class="h-10 w-full rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
                                    <p class="mt-1 text-[12px] text-ink-3">{{ __('Saved in the audit trail. Do not type their details here.') }}</p>
                                </div>
                                <div>
                                    <label for="confirm" class="mb-1 block text-[13px] font-medium text-ink-2">{{ __('Type ERASE to confirm') }}<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                                    <input id="confirm" name="confirm" required autocomplete="off" placeholder="{{ __('ERASE') }}" class="h-10 w-full rounded-xl border border-line bg-surface px-3.5 text-[14px] uppercase outline-none placeholder:text-ink-3 focus:border-late">
                                </div>
                                <button type="submit" class="h-11 rounded-xl bg-late text-[14px] font-medium text-late-ink transition hover:opacity-90">{{ __('Erase their data') }}</button>
                                <button type="button" @click="close" class="h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Keep it') }}</button>
                            </form>
                        </details>
                    @endunless
                </div>
            @endif
        </section>
    @endif

    <section class="border-t border-line" aria-label="{{ __('Recent requests') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('Recent requests') }}</h2>
        <ul role="list">
            @forelse ($recent as $a)
                <li class="border-t border-line px-5 py-3 text-[13.5px] md:px-8">
                    <span class="font-medium">{{ \App\Models\AuditLog::label($a->action) }}</span> · {{ $a->user?->name ?? 'Someone' }} · {{ $a->created_at->diffForHumans() }}
                    <span class="block text-[12.5px] text-ink-3">Reference code {{ $a->meta['fingerprint'] ?? 'n/a' }}@if (! empty($a->meta['reference'])) · {{ $a->meta['reference'] }}@endif</span>
                </li>
            @empty
                <li class="border-t border-line px-6 py-8 text-center text-[13.5px] text-ink-3">{{ __('No privacy requests handled yet.') }}</li>
            @endforelse
        </ul>
        @if ($recent->count() === 20)<p class="px-5 py-3 text-[12.5px] text-ink-3 md:px-8">Showing the latest 20. The full list is in the <a href="{{ route('audit.index') }}" class="font-medium text-accent hover:underline">{{ __('audit log') }}</a>.</p>@endif
    </section>
</div>
@endsection
