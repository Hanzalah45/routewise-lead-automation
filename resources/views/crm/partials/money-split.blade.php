{{-- A pipeline figure with its three parts kept apart: confirmed, estimated, and deals whose amount is not set (counted, never summed). $value comes from DealValue::summarise(). --}}
@php($line = fn (array $totals) => collect($totals)->map(fn ($cents, $cur) => \App\Support\Money::format($cents, $cur))->implode(' · '))
@if($value['valued'] === 0)
    <span class="text-muted-2">{{ \App\Support\Money::NOT_SET }}@if($value['count'] > 0) for all {{ $value['count'] }} deal{{ $value['count'] === 1 ? '' : 's' }}@endif</span>
@else
    @if($value['confirmed'])<div><span class="text-muted-2">Confirmed</span> {{ $line($value['confirmed']) }}</div>@endif
    @if($value['estimated'])<div><span class="text-muted-2">Estimated</span> {{ $line($value['estimated']) }}</div>@endif
    @if($value['unvalued'] > 0)<div class="text-muted-2">{{ $value['unvalued'] }} deal{{ $value['unvalued'] === 1 ? '' : 's' }} not set</div>@endif
@endif
