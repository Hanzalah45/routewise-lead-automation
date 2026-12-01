@extends('layouts.shell')
@section('title', __('Pipeline stages'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $icon = 'grid size-9 place-items-center rounded-lg border border-line-strong text-ink-2 transition hover:bg-surface-3';
    $field = 'h-10 w-full rounded-lg border bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('deals.focus') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Pipeline</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Pipeline stages') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $pipeline->name }}. Win probability is your estimate of how often a deal in that stage is won; the pipeline report uses it. Save your name changes before you move or delete a stage: moving reloads the page.</p>
    </header>

    <section class="shrink-0 border-t border-line px-5 py-4 md:px-8" aria-label="{{ __('Your pipelines') }}">
        <nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('Pipelines') }}">
            @foreach ($pipelines as $p)
                <a href="{{ route('pipeline.edit', ['pipeline' => $p->id]) }}" @if ($p->id === $pipeline->id) aria-current="page" @endif class="inline-flex h-9 items-center rounded-full border px-3.5 text-[13px] font-medium transition {{ $p->id === $pipeline->id ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:bg-surface-3' }}">{{ $p->name }}@if ($p->is_default)<span class="ms-1.5 text-[11px] font-normal text-ink-3">{{ __('default') }}</span>@endif</a>
            @endforeach
        </nav>
        <div class="mt-3 flex flex-wrap items-end gap-x-6 gap-y-3">
            <form method="post" action="{{ route('pipelines.rename', $pipeline) }}" class="flex items-end gap-2" novalidate>@csrf @method('PUT')
                <div><label for="pipeline-name" class="mb-1 block text-[12.5px] font-medium text-ink-2">{{ __('Name of this pipeline') }}</label><input id="pipeline-name" name="name" value="{{ old('name', $pipeline->name) }}" required minlength="2" maxlength="60" class="h-10 w-56 rounded-xl border border-line bg-surface px-3 text-[14px] outline-none focus:border-accent"></div>
                <button type="submit" class="h-10 rounded-xl border border-line-strong px-3.5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Rename') }}</button>
            </form>
            @if (! $pipeline->is_default)
                @if ($dealCount === 0)
                    <x-ui.confirm-delete :action="route('pipelines.destroy', $pipeline)" :message="'The pipeline \''.$pipeline->name.'\' and its stages are deleted. It has no deals.'" label="{{ __('Delete this pipeline') }}" confirm="{{ __('Yes, delete it') }}"/>
                @else
                    <p class="text-[12.5px] text-ink-3">{{ number_format($dealCount) }} {{ $dealCount === 1 ? 'deal is' : 'deals are' }} in this pipeline, so it cannot be deleted yet.</p>
                @endif
            @endif
        </div>
        @if ($pipelines->count() < $maxPipelines)
            <form method="post" action="{{ route('pipelines.store') }}" class="mt-4 flex flex-wrap items-end gap-2" novalidate>@csrf
                <div><label for="new-pipeline" class="mb-1 block text-[12.5px] font-medium text-ink-2">Add another pipeline (up to {{ $maxPipelines }})</label><input id="new-pipeline" name="name" required minlength="2" maxlength="60" placeholder="{{ __('Renewals') }}" class="h-10 w-56 rounded-xl border border-line bg-surface px-3 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent"></div>
                <button type="submit" class="h-10 rounded-xl border border-line-strong px-3.5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Add pipeline') }}</button>
            </form>
        @endif
        <p class="mt-3 max-w-2xl text-[12.5px] text-ink-3">{{ __('A deal stays in the pipeline it was made in. New deals that come from leads go into the default pipeline. Reports add up every pipeline.') }}</p>
    </section>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1" aria-label="{{ __('Stages') }}">
            <form method="post" action="{{ route('pipeline.update') }}" novalidate>
                @csrf @method('PUT')
                <input type="hidden" name="pipeline" value="{{ $pipeline->id }}">
                <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Stages · {{ $pipeline->stages->count() }}</h2>
                <ul role="list">
                    @foreach ($pipeline->stages as $s)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3 md:px-8">
                            <span class="min-w-0 flex-1 basis-32">
                                <label class="sr-only" for="n-{{ $s->id }}">Name of stage {{ $loop->iteration }} (required)</label>
                                <input class="{{ $field }} @error('stages.'.$s->id.'.name') border-late @else border-line @enderror" id="n-{{ $s->id }}" name="stages[{{ $s->id }}][name]" value="{{ old('stages.'.$s->id.'.name', $s->name) }}" maxlength="60" required aria-required="true">
                                @if ($s->kind !== 'open')<span class="mt-1 inline-block rounded-full px-2 py-0.5 text-[12px] font-medium {{ $s->kind === 'won' ? 'bg-ok-soft text-ok' : 'bg-late-soft text-late' }}">{{ ucfirst($s->kind) }} stage</span>@endif
                            </span>
                            <span class="w-36 shrink-0">
                                @if ($s->kind === 'open')
                                    <label class="sr-only" for="p-{{ $s->id }}">Win probability of {{ $s->name }}, percent</label>
                                    <span class="flex items-center gap-2"><input class="{{ $field }} clock w-20 border-line text-end" id="p-{{ $s->id }}" type="number" inputmode="numeric" step="1" min="0" max="100" name="stages[{{ $s->id }}][probability]" value="{{ old('stages.'.$s->id.'.probability', $s->probability) }}"><span class="whitespace-nowrap text-[13px] text-ink-3">{{ __('% chance') }}</span></span>
                                @else
                                    <span class="text-[13px] text-ink-3">{{ $s->probability }}% chance (fixed)</span>
                                @endif
                            </span>
                            <span class="w-16 shrink-0 text-[13px] text-ink-3"><span class="clock text-ink-2">{{ number_format($s->deals_count) }}</span> {{ $s->deals_count === 1 ? 'deal' : 'deals' }}</span>
                            <span class="ms-auto flex w-[92px] shrink-0 justify-end gap-1.5">
                                @if ($s->kind === 'open')
                                    @php($openIds = $pipeline->stages->where('kind', 'open')->pluck('id')->values())
                                    @if ($s->id !== $openIds->first())
                                    <button type="submit" form="move-up-{{ $s->id }}" class="{{ $icon }}" aria-label="Move {{ $s->name }} up" title="Move up"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg></button>
                                    @endif
                                    @if ($s->id !== $openIds->last())
                                    <button type="submit" form="move-down-{{ $s->id }}" class="{{ $icon }}" aria-label="Move {{ $s->name }} down" title="Move down"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg></button>
                                    @endif
                                    @if ($s->deals_count === 0)<button type="submit" form="del-{{ $s->id }}" class="{{ $icon }} hover:text-late" aria-label="Delete {{ $s->name }}" title="Delete this stage"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12h10l1-12M9 7V4h6v3"/></svg></button>@endif
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex items-center gap-4 border-t border-line px-5 py-5 md:px-8"><button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save stages') }}</button><p class="text-[12.5px] text-ink-3">{{ __('A stage with deals cannot be deleted, so its delete button is hidden. Won and Lost can never be deleted.') }}</p></div>
            </form>
            @foreach ($pipeline->stages->where('kind', 'open') as $s)
                <form id="move-up-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.move', $s) }}">@csrf <input type="hidden" name="direction" value="up"></form>
                <form id="move-down-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.move', $s) }}">@csrf <input type="hidden" name="direction" value="down"></form>
                @if ($s->deals_count === 0)<form id="del-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.destroy', $s) }}" x-data="confirmForm" @submit="ask" data-confirm="Delete the stage &quot;{{ $s->name }}&quot;? It has no deals. This cannot be undone.">@csrf @method('DELETE')</form>@endif
            @endforeach
        </section>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[360px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Add a stage') }}">
            <h2 class="{{ $h }}">{{ __('Add a stage') }}</h2>
            <form method="post" action="{{ route('pipeline.stages.store') }}" novalidate class="mt-4 grid gap-4">@csrf
                <input type="hidden" name="pipeline" value="{{ $pipeline->id }}">
                <x-ui.f-input name="name" id="new-name" label="{{ __('Name') }}" required maxlength="60" hint="{{ __('Up to 60 characters.') }}"/>
                <x-ui.f-input name="probability" id="new-prob" label="{{ __('Win probability (%)') }}" type="number" required min="0" max="100" step="1" inputmode="numeric" value="40" hint="{{ __('0 to 100. Your own estimate of how often a deal in this stage is won.') }}"/>
                <button type="submit" class="h-11 rounded-xl border border-line-strong text-[14.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Add stage') }}</button>
            </form>
            <p class="mt-4 text-[12.5px] text-ink-3">{{ __('New stages are open and appear after the last open stage, before Won and Lost. Won and Lost cannot be removed.') }}</p>
        </aside>
    </div>
</div>
@endsection
