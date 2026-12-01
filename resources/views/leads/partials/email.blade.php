{{-- Email to a lead. Says exactly what happened to each message; replies go to the sender's own inbox, not into HizFlow. --}}
@php
    $emails = $lead->messages->where('channel', 'email');
    $canEmail = \App\Actions\Leads\SendLeadEmail::canEmail($lead);
    $delivers = \App\Actions\Leads\SendLeadEmail::delivers();
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $in = 'w-full rounded-lg border bg-surface px-3 text-[14px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $tone = ['sent' => 'bg-ok-soft text-ok', 'failed' => 'bg-late-soft text-late', 'recorded' => 'bg-warn-soft text-warn', 'received' => 'bg-accent-soft text-accent'];
    $words = ['sent' => 'Handed to the mail service', 'failed' => 'Failed', 'recorded' => 'Recorded, not delivered', 'received' => 'Received from the customer'];
@endphp
<section class="border-t border-line px-5 py-6 lg:px-6" id="email" aria-label="{{ __('Email') }}">
    <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Email') }}</h2>
    <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Customer replies appear here only when forwarded to the inbound address. HizFlow does not read mailboxes.') }}</p>
    @unless ($delivers)
        <p class="mt-3 rounded-xl bg-warn-soft px-3 py-2 text-[13px] text-warn">{{ __('Email sending is switched off for this workspace, so an email written here is saved on the lead and marked not delivered. Ask your admin to turn email sending on.') }}</p>
    @endunless
    <ul role="list" class="mt-3">
        @foreach ($emails as $m)
            <li class="border-t border-line py-3 text-[13px] first:border-0">
                <div class="flex items-start justify-between gap-2"><b class="min-w-0 break-words text-[14px]">{{ $m->subject }}</b>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone[$m->status] ?? 'bg-surface-3 text-ink-2' }}">{{ $words[$m->status] ?? $m->status }}</span></div>
                <p class="text-ink-3">{{ $m->sender }} · {{ app(\App\Support\WorkspaceTime::class)->show($m->created_at, 'j M Y, H:i') }}</p>
                <p class="mt-1 whitespace-pre-wrap break-words">{{ \Illuminate\Support\Str::limit($m->body, 400) }}</p>
                @if ($m->error)<p class="mt-1 text-late">{{ $m->error }}</p>@endif
            </li>
        @endforeach
    </ul>
    @if (auth()->user()->canAct())
        @if ($canEmail)
            @php($draft = session('draft.channel') === 'email' ? session('draft') : null)
            <div class="mt-2">@include('leads.partials.draft-notice', ['draft' => $draft])</div>
            <form method="post" action="{{ route('leads.email', $lead) }}" class="mt-2 grid gap-2" novalidate x-data="busyForm" @submit="start" data-busy="Sending…">
                @csrf<input type="hidden" name="_f" value="email">@if (($draft["kind"] ?? null) === "review" || (old("_f") === "email" && old("review_request")))<input type="hidden" name="review_request" value="1">@endif
                <p class="text-[13px] text-ink-3">To {{ $lead->email }}</p>
                <label class="sr-only" for="em-subject">{{ __('Subject (required)') }}</label>
                <input id="em-subject" class="{{ $in }} h-10 @error('subject') border-late @else border-line @enderror" name="subject" maxlength="150" placeholder="{{ __('Subject (required, up to 150 characters)') }}" value="{{ old('subject', $draft['subject'] ?? '') }}" required>@error('subject')<p class="text-[12.5px] text-late">{{ $message }}</p>@enderror
                <label class="sr-only" for="em-body">{{ __('Email text (required)') }}</label>
                <textarea id="em-body" class="{{ $in }} py-2 {{ old('_f') === 'email' && $errors->has('body') ? 'border-late' : 'border-line' }}" name="body" rows="5" maxlength="5000" placeholder="Write the email (required, up to 5,000 characters)" required>{{ old('_f') === 'email' ? old('body') : ($draft['body'] ?? '') }}</textarea>@if (old('_f') === 'email')@error('body')<p class="text-[12.5px] text-late">{{ $message }}</p>@enderror @endif
                <div><button type="submit" class="h-10 rounded-xl border border-line-strong px-5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Send email') }}</button></div>
            </form>
            <form method="post" action="{{ route('leads.draft', $lead) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf<input type="hidden" name="channel" value="email"><button type="submit" class="{{ $btn }}">{{ __('Suggest a draft') }}</button><span class="text-[12.5px] text-ink-3">{{ __('Nothing is sent until you press Send.') }}</span></form>
            @include('leads.partials.saved-reply-picker', ['channel' => 'email'])
        @else
            <p class="mt-3 text-[13.5px] text-ink-3">{{ $lead->consent === false ? 'This lead did not agree to be contacted.' : 'This lead has no usable email address, or is spam, held or a duplicate.' }}</p>
        @endif
    @endif
</section>
