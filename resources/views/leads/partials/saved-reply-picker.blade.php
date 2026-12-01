{{-- Choose a saved reply: it fills the box above with the lead's name in place, and nothing is sent. $channel is "email" or "whatsapp". --}}
@php($savedReplies = \App\Models\SavedReply::forChannel($channel)->orderBy('title')->get(['id', 'title']))
@if (auth()->user()->canAct())
    @if ($savedReplies->isEmpty())
        <p class="mt-2 text-[12.5px] text-ink-3">{{ __('Same words again and again?') }} <a href="{{ route('saved-replies.index') }}" class="font-medium text-accent hover:underline">{{ __('Add a saved reply') }}</a>.</p>
    @else
        <form method="post" action="{{ route('leads.saved-reply', $lead) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf
            <input type="hidden" name="channel" value="{{ $channel }}">
            <label class="sr-only" for="sr-{{ $channel }}">{{ __('Saved reply (required)') }}</label>
            <select id="sr-{{ $channel }}" name="saved_reply_id" required class="h-9 min-w-0 max-w-full rounded-lg border border-line bg-surface px-2.5 text-[13px]"><option value="" selected disabled>{{ __('Saved reply…') }}</option>@foreach ($savedReplies as $sr)<option value="{{ $sr->id }}">{{ $sr->title }}</option>@endforeach</select>
            <button type="submit" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Use it') }}</button>
            <a href="{{ route('saved-replies.index') }}" class="text-[12.5px] text-ink-3 hover:text-ink">{{ __('Manage') }}</a>
        </form>
    @endif
@endif
