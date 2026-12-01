@extends('layouts.shell')
@section('title', __('Saved replies'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $blank = new \App\Models\SavedReply(['channel' => 'any']);
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Saved replies') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Wording your team uses again and again. On a lead, choose one and it appears in the email or WhatsApp box with the person\'s name filled in. You read it, change it if you like, and press Send yourself: choosing a saved reply never sends anything.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1" aria-label="{{ __('Your saved replies') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Your saved replies · {{ $replies->count() }} of {{ \App\Models\SavedReply::MAX_PER_WORKSPACE }}</h2>
            <ul role="list">
                @forelse ($replies as $r)
                    <li class="flex flex-wrap items-start gap-x-4 gap-y-2 border-t border-line px-5 py-4 md:px-8">
                        <div class="min-w-0 flex-1 basis-64">
                            <p class="truncate text-[15px] font-semibold">{{ $r->title }}</p>
                            <p class="mt-0.5 text-[12.5px] text-ink-3">{{ \App\Models\SavedReply::CHANNELS[$r->channel] ?? $r->channel }}@if ($r->subject) · Subject: {{ $r->subject }}@endif</p>
                            <p class="mt-1 whitespace-pre-line break-words text-[13.5px] text-ink-2">{{ \Illuminate\Support\Str::limit($r->body, 220) }}</p>
                        </div>
                        <div class="ms-auto flex items-center gap-2">
                            <a href="{{ route('saved-replies.edit', $r) }}" class="{{ $btn }}" aria-label="Edit the saved reply {{ $r->title }}">Edit</a>
                            <x-ui.confirm-delete :action="route('saved-replies.destroy', $r)" message="{{ __('This saved reply will be deleted. Messages already sent are not changed.') }}" label="{{ __('Delete') }}" confirm="{{ __('Yes, delete reply') }}"/>
                        </div>
                    </li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No saved replies yet. Add the first one with the form (beside this list, or below it on a small screen), for example a thank-you that asks when it suits them to talk.') }}</li>
                @endforelse
            </ul>
        </section>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[400px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('New saved reply') }}">
            <h2 class="{{ $h }}">{{ __('New saved reply') }}</h2>
            @if ($full)
                <p class="mt-3 text-[13.5px] text-ink-2">You have reached the limit of {{ \App\Models\SavedReply::MAX_PER_WORKSPACE }} saved replies. Delete one you no longer use to add another.</p>
            @else
                <form method="post" action="{{ route('saved-replies.store') }}" novalidate class="mt-4 grid gap-4">@csrf
                    @include('saved-replies._fields', ['reply' => $blank])
                    <button type="submit" class="h-11 rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Add saved reply') }}</button>
                </form>
            @endif
        </aside>
    </div>
</div>
@endsection
