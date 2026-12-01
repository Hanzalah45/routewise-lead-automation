@extends('layouts.shell')
@section('title', __('Reviews'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Reviews') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">Ask happy customers for a Google review. Paste your review link once; then, on a customer's page, one press writes the request with their name in it. You read it and press Send yourself: nothing is ever sent for you, only people who agreed to be contacted can be asked, and the same customer is not asked again within {{ \App\Services\Leads\ReviewRequests::REPEAT_DAYS }} days.</p>
    </header>

    <form method="post" action="{{ route('reviews.save') }}" novalidate class="max-w-xl border-t border-line px-5 py-6 md:px-8">@csrf @method('PUT')
        <div class="flex flex-col gap-5">
            <x-ui.f-input name="link" label="{{ __('Your review link') }}" type="url" :value="$link" maxlength="300" placeholder="https://g.page/r/your-business/review" hint="{{ __('In Google Business Profile choose \'Ask for reviews\' and copy the short link. It must start with https://.') }}"/>
            <x-ui.f-area name="message" label="{{ __('What the request says') }}" rows="7" :value="$message" maxlength="800" hint="You can use {first_name}, {my_name}, {business} and {link}. It must contain {link}. Leave it as it is to use the standard wording."/>
        </div>
        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save') }}</button>
            <a href="{{ route('settings.hub') }}" class="text-[13.5px] text-ink-3 hover:text-ink">{{ __('Cancel') }}</a>
        </div>
        @if (! $link)<p class="mt-5 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="note">{{ __('No review link yet, so nobody can send a review request.') }}</p>@endif
    </form>
</div>
@endsection
