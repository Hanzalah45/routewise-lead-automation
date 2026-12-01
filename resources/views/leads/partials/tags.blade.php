{{-- Tags on one lead: plain words the team filters by ("VIP", "Quote sent"). Adding or removing one is written to the lead's history. --}}
@php($canTag = auth()->user()->canAct())
<section class="mb-8" aria-label="{{ __('Tags') }}">
    <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Tags') }}</h2>
    <ul class="mt-2 flex flex-wrap gap-1.5" role="list">
        @forelse ($lead->tags as $t)
            <li class="inline-flex items-center rounded-full bg-surface-3 ps-3 text-[13px] {{ $canTag ? 'pe-0.5' : 'pe-3' }}">
                <a href="{{ route('leads.list', ['tag' => $t->name]) }}" class="py-1 hover:underline" title="Show every lead with this tag">{{ $t->name }}</a>
                @if ($canTag)
                    <form method="post" action="{{ route('leads.tags.destroy', [$lead->uuid, $t->id]) }}">@csrf @method('DELETE')
                        <button type="submit" class="grid size-8 place-items-center rounded-full text-ink-3 transition hover:bg-surface hover:text-late" aria-label="Remove the tag {{ $t->name }}"><svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                    </form>
                @endif
            </li>
        @empty
            <li class="text-[13px] text-ink-3">{{ __('No tags yet.') }}</li>
        @endforelse
    </ul>
    @if ($canTag)
        @php($known = \App\Models\Tag::orderBy('name')->pluck('name'))
        <form method="post" action="{{ route('leads.tags.store', $lead->uuid) }}" class="mt-2 flex items-center gap-2" novalidate>@csrf
            <label for="tag-name" class="sr-only">{{ __('Add a tag (1 to 30 characters)') }}</label>
            <input id="tag-name" name="name" maxlength="30" required autocomplete="off" list="tag-options" placeholder="{{ __('Add a tag, e.g. VIP') }}" class="h-10 min-w-0 flex-1 rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
            <datalist id="tag-options">@foreach ($known as $k)<option value="{{ $k }}"></option>@endforeach</datalist>
            <button type="submit" class="h-10 shrink-0 rounded-xl border border-line-strong px-3.5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Add') }}</button>
        </form>
    @endif
</section>
