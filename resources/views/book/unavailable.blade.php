@extends('book.layout')
@section('title', __('Not available'))
@section('content')
<div class="card" role="alert"><h1>{{ __('Booking is not available') }}</h1><p>{{ __('This booking page is not open right now. Please contact the business directly.') }}</p></div>
@endsection
