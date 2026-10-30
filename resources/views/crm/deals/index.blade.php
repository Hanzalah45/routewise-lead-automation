@extends('layouts.app')
@section('title', 'Deals')

@section('content')
@php($canAct = auth()->user()->canAct())
<x-page-head title="Deals" :sub="$pipeline->name.'. Move a deal with the menu on its card. Totals are per currency; amounts are never converted.'">
    @can('manage')<a class="btn btn-outline-secondary btn-sm" href="{{ route('pipeline.edit') }}"><i class="bi bi-sliders me-1"></i>Pipeline settings</a>@endcan
    @if($canAct)<a class="btn btn-primary btn-sm" href="{{ route('deals.create') }}"><i class="bi bi-plus-lg me-1"></i>New deal</a>@endif
</x-page-head>

<form method="get" class="filter-bar mb-3" data-autosubmit style="border:1px solid var(--line);border-radius:.6rem;background:#fff">
    <select name="owner" class="form-select" aria-label="Owner"><option value="">Any owner</option><option value="none" @selected(request('owner') === 'none')>Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected(request('owner') == $o->id)>{{ $o->name }}</option>@endforeach</select>
    <button class="btn btn-primary btn-sm">Apply</button>
    @if(request('owner'))<a href="{{ route('deals.index') }}" class="btn btn-link btn-sm">Clear</a>@endif
</form>

<div class="board" role="list">
    @foreach($columns as $col)
        @php($stage = $col['stage'])
        <section class="board-col kind-{{ $stage->kind }}" role="listitem" aria-label="{{ $stage->name }}">
            <header>
                <div class="d-flex justify-content-between align-items-baseline"><h2>{{ $stage->name }}</h2><span class="num fs-sm text-muted-2">{{ $col['count'] }}</span></div>
                <div class="fs-xs text-muted-2">
                    @forelse($col['totals'] as $cur => $cents){{ \App\Support\Money::format($cents, $cur) }}@if(! $loop->last) · @endif @empty @endforelse@if($col['unvalued'] > 0)@if($col['totals'])<br>@endif{{ $col['unvalued'] }} not set@endif
                </div>
                @if($stage->kind === 'open' && $col['weighted'])<div class="fs-xs text-muted-2">Weighted {{ $stage->probability }}%: @foreach($col['weighted'] as $cur => $cents){{ \App\Support\Money::format($cents, $cur) }}@if(! $loop->last) · @endif @endforeach</div>@endif
            </header>
            <div class="board-cards">
                @forelse($col['deals'] as $deal)
                    <article class="deal-card">
                        <a class="cell-main" href="{{ route('deals.show', $deal) }}">{{ $deal->name }}</a>
                        <div class="fs-sm">{{ \App\Support\Money::format($deal->amount_cents, $deal->currency) }}@if($deal->amount_cents !== null) <span class="text-muted-2">{{ strtolower($deal->amountLabel()) }}</span>@endif</div>
                        <div class="fs-xs text-muted-2">{{ $deal->contact?->fullName() ?? 'No contact' }}@if($deal->company) · {{ $deal->company->name }}@endif</div>
                        @if($deal->owner)<div class="fs-xs text-muted-2">{{ $deal->owner->name }}</div>@endif
                        @if($canAct)
                            <form method="post" action="{{ route('deals.move', $deal) }}" class="mt-2">
                                @csrf
                                <label class="visually-hidden" for="mv-{{ $deal->id }}">Move {{ $deal->name }} to</label>
                                <select class="form-select form-select-sm" id="mv-{{ $deal->id }}" name="stage_id" data-move>
                                    @foreach($pipeline->stages as $s)<option value="{{ $s->id }}" @selected($s->id === $deal->stage_id)>{{ $s->id === $deal->stage_id ? $s->name : 'Move to '.$s->name }}</option>@endforeach
                                </select>
                                <noscript><button class="btn btn-outline-secondary btn-sm mt-1" type="submit">Move</button></noscript>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="fs-xs text-muted-2 p-2 mb-0">No deals.</p>
                @endforelse
                @if($stage->isClosed() && $col['count'] > $col['deals']->count())<p class="fs-xs text-muted-2 p-2 mb-0">Showing the latest {{ $col['deals']->count() }} of {{ $col['count'] }}.</p>@endif
            </div>
        </section>
    @endforeach
</div>
<script nonce="{{ $cspNonce ?? '' }}">document.querySelectorAll('select[data-move]').forEach(s => s.addEventListener('change', () => s.form.submit()));</script>
@endsection
