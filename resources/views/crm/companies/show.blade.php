@extends('layouts.shell')
@section('title', $company->name)

@php
    $canAct = auth()->user()->canAct();
    $btn = 'inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <div class="flex h-[52px] shrink-0 items-center gap-2 px-5 text-[13px] md:px-8">
        <a href="{{ route('companies.index') }}" class="text-ink-3 transition hover:text-ink">{{ __('Companies') }}</a>
        <span class="text-ink-3">/</span>
        <span class="truncate font-medium">{{ $company->name }}</span>
    </div>

    <header class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4 border-t border-line px-5 pt-7 pb-6 md:px-8">
        <div class="flex min-w-0 gap-5">
            <span class="av av-{{ crc32($company->name) % 6 }} hidden size-[64px] shrink-0 place-items-center rounded-2xl text-[20px] font-semibold sm:grid">{{ strtoupper(mb_substr($company->name, 0, 2)) }}</span>
            <div class="min-w-0">
                <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em] md:text-[32px] md:leading-[38px]">{{ $company->name }}</h1>
                <p class="mt-1 text-[14px] text-ink-3">{{ collect([$company->domain, $company->industry])->filter()->implode(' · ') ?: 'No domain or industry on file' }}</p>
            </div>
        </div>
        @if ($canAct)
        <div class="flex flex-wrap items-center gap-1">
            <a href="{{ route('companies.edit', $company) }}" class="{{ $btn }}">{{ __('Edit') }}</a>
            @if (app(\App\Support\RecordVisibility::class)->canDelete($company))<x-ui.confirm-delete :action="route('companies.destroy', $company)" :message="$company->name.' will move to the trash. Its contacts and deals are kept. You can bring it back for 30 days.'"/>@endif
        </div>
        @endif
    </header>

    <div class="flex min-h-0 flex-1 flex-col border-t border-line lg:flex-row">
        <div class="min-w-0 flex-1 px-5 py-6 md:px-8"><div class="max-w-2xl">
            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">Contacts · {{ $company->contacts->count() }}</h2>
            @forelse ($company->contacts as $c)
                <a href="{{ route('contacts.show', $c) }}" class="mt-3 flex items-center gap-3.5 rounded-xl border border-line px-3.5 py-3 transition hover:bg-surface-2">
                    <span class="av av-{{ crc32($c->fullName()) % 6 }} grid size-9 shrink-0 place-items-center rounded-full text-[12px] font-semibold">{{ $c->initials() }}</span>
                    <span class="min-w-0"><span class="block truncate text-[14px] font-medium">{{ $c->fullName() }}</span><span class="block truncate text-[12.5px] text-ink-3">{{ $c->job_title ?? $c->email }}</span></span>
                </a>
            @empty
                <p class="mt-3 text-[13.5px] text-ink-3">{{ __('No contacts at this company yet.') }}</p>
            @endforelse

            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">Deals · {{ $company->deals->count() }}</h2>
            @forelse ($company->deals as $d)
                <a href="{{ route('deals.show', $d) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-line px-3.5 py-3 transition hover:bg-surface-2">
                    <span class="min-w-0"><span class="block truncate text-[14px] font-medium">{{ $d->name }}</span><span class="block text-[12.5px] text-ink-3">{{ $d->stage->name }}</span></span>
                    <span class="shrink-0 text-[13.5px] text-ink-2">{{ \App\Support\Money::format($d->amount_cents, $d->currency) }}</span>
                </a>
            @empty
                <p class="mt-3 text-[13.5px] text-ink-3">{{ __('No deals yet.') }}</p>
            @endforelse
        </div></div>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[340px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('About this company') }}">
            @include('crm.partials.tags', ['record' => $company, 'routeBase' => 'companies'])
            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('About') }}</h2>
            <dl class="mt-4 grid gap-4 text-[13.5px]">
                @foreach ([['Domain', $company->domain], ['Industry', $company->industry], ['Country', $company->country], ['Owner', $company->owner?->name]] as [$label, $value])
                    <div><dt class="text-[12px] text-ink-3">{{ $label }}</dt><dd class="truncate {{ $value ? '' : 'text-ink-3' }}">{{ $value ?: 'Not on file' }}</dd></div>
                @endforeach
                @if ($company->notes)<div><dt class="text-[12px] text-ink-3">{{ __('Notes') }}</dt><dd class="whitespace-pre-line">{{ $company->notes }}</dd></div>@endif
            </dl>
        </aside>
    </div>
</div>
@endsection
