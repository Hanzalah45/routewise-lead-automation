{{-- Files kept on a lead: a quote, a photo of the job, a signed form. Everyone who can open the lead can download; people who can work leads can add and remove. --}}
@php
    $canFiles = auth()->user()->canAct() && ! $lead->erased_at;
    $files = \App\Models\LeadAttachment::where('lead_id', $lead->id)->orderBy('id')->get();
@endphp
@if ($files->isNotEmpty() || $canFiles)
    <section class="mb-8" aria-label="{{ __('Files') }}">
        <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Files') }}</h2>
        <ul class="mt-2 grid gap-1.5" role="list">
            @forelse ($files as $f)
                <li class="flex items-center gap-2 rounded-xl bg-surface-2 ps-3.5 pe-1.5 py-1.5">
                    <a href="{{ route('leads.files.download', [$lead->uuid, $f->uuid]) }}" class="min-w-0 flex-1 truncate text-[13.5px] font-medium hover:underline" title="Download {{ $f->name }}">{{ $f->name }}</a>
                    <span class="shrink-0 text-[12px] text-ink-3">{{ $f->humanSize() }}</span>
                    @if ($canFiles)
                        <form method="post" action="{{ route('leads.files.destroy', [$lead->uuid, $f->uuid]) }}">@csrf @method('DELETE')
                            <button type="submit" class="grid size-8 place-items-center rounded-full text-ink-3 transition hover:bg-surface hover:text-late" aria-label="Remove the file {{ $f->name }}"><svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="text-[13px] text-ink-3">{{ __('No files yet.') }}</li>
            @endforelse
        </ul>
        @if ($canFiles)
            <form method="post" action="{{ route('leads.files.store', $lead->uuid) }}" enctype="multipart/form-data" class="mt-2 flex items-center gap-2" novalidate>@csrf
                <label for="lead-file" class="sr-only">{{ __('Add a file (PDF, picture, Word, Excel, CSV or text, up to 10 MB)') }}</label>
                <input id="lead-file" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt" class="min-w-0 flex-1 text-[13px] text-ink-2 file:me-2 file:h-10 file:rounded-xl file:border file:border-line-strong file:bg-surface file:px-3 file:text-[13.5px] file:font-medium file:text-ink-2">
                <button type="submit" class="h-10 shrink-0 rounded-xl border border-line-strong px-3.5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Add') }}</button>
            </form>
            <p class="mt-1 text-[12px] text-ink-3">{{ __('PDF, pictures, Word, Excel, CSV or text. Up to 10 MB a file, 20 files a lead.') }}</p>
        @endif
    </section>
@endif
