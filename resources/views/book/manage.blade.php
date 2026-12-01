@extends('book.layout')
@section('title', 'Your booking · '.$brand)
@section('content')
<div class="card">
    <p class="brand">{{ $brand }}</p>
    @if ($m->status === 'cancelled')
        <h1>{{ __('Booking cancelled') }}</h1><p>{{ __('This booking is cancelled and the time is free again.') }}</p>
    @elseif ($booked)
        <h1 class="ok">{{ __('You are booked in') }}</h1><p role="status">{{ __('We have saved your booking. A confirmation email is on its way if your email address is valid.') }}</p>
    @elseif (! $canCancel)
        <h1>{{ __('This booking has passed') }}</h1>
    @else
        <h1>{{ __('Your booking') }}</h1>
    @endif
    <dl>
        <dt>{{ __('What') }}</dt><dd>{{ $m->title }}</dd>
        <dt>{{ __('When') }}</dt><dd>{{ $time->show($m->starts_at, 'l j F Y, H:i') }} to {{ $time->show($m->ends_at, 'H:i') }} ({{ $time->zone() }})</dd>
        @if ($m->location)<dt>{{ __('Where') }}</dt><dd>{{ $m->location }}</dd>@endif
    </dl>
    @if ($canCancel)
        <p>{{ __('Cannot make it? Cancelling frees the time for someone else.') }}</p>
        <form method="post" action="{{ $cancelUrl }}">@csrf<button type="submit" class="btn quiet">{{ __('Cancel this booking') }}</button></form>
    @else
        <p style="margin-top:14px"><a href="{{ route('book.page', $slug) }}">{{ __('Book a new time') }}</a></p>
    @endif
</div>
@endsection
