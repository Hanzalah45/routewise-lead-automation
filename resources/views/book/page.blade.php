@extends('book.layout')
@section('title', $settings->title().' · '.$brand)
@section('content')
<div class="card">
    <p class="brand">{{ $brand }}</p>
    <h1>{{ $settings->title() }}</h1>
    <p>{{ $settings->minutes() }} minutes @if ($settings->where()) · {{ $settings->where() }}@endif · times are in {{ str_replace('_', ' ', $time->zone()) }} time</p>
    @if ($settings->intro())<p>{{ $settings->intro() }}</p>@endif

    @if (session('status'))<p class="ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->has('slot'))<div class="alert" role="alert">@foreach ($errors->get('slot') as $e)<div>{{ $e }}</div>@endforeach</div>@elseif ($errors->any())<div class="alert" role="alert">{{ __('Please check the details below.') }}</div>@endif

    @if (! count($days))
        <h2>{{ __('No times are free right now') }}</h2>
        <p>Please check again later or contact {{ $brand }} directly.</p>
    @else
    <form method="post" action="{{ route('book.store', $slug) }}" novalidate>@csrf
        <h2>{{ __('1. Pick a time') }}</h2>
        @php $first = true; @endphp
        @foreach ($days as $date => $starts)
            @php $holdsChoice = collect($starts)->contains(fn ($s) => $s->format('Y-m-d\TH:i:s\Z') === old('slot')); @endphp
            <details @if ($first || $holdsChoice) open @endif>
                <summary>{{ \Illuminate\Support\Carbon::parse($date)->format('l j F') }} <span class="light">· {{ count($starts) }} free</span></summary>
                <div class="slots" role="radiogroup" aria-label="Times on {{ \Illuminate\Support\Carbon::parse($date)->format('j F') }}">
                    @foreach ($starts as $s)
                        @php $v = $s->format('Y-m-d\TH:i:s\Z'); @endphp
                        <label class="slot"><input type="radio" name="slot" value="{{ $v }}" @checked(old('slot') === $v)><span>{{ $time->show($s, 'H:i') }}</span></label>
                    @endforeach
                </div>
            </details>
            @php $first = false; @endphp
        @endforeach

        <h2>{{ __('2. Your details') }}</h2>
        <label for="name">{{ __('Your name') }} <span aria-hidden="true">*</span></label>
        <input id="name" name="name" type="text" maxlength="100" autocomplete="name" value="{{ old('name') }}" required aria-required="true">
        @error('name')<p class="err">{{ $message }}</p>@enderror
        <label for="email">{{ __('Email address') }} <span aria-hidden="true">*</span></label>
        <input id="email" name="email" type="email" maxlength="190" autocomplete="email" value="{{ old('email') }}" required aria-required="true">
        @error('email')<p class="err">{{ $message }}</p>@enderror
        <label for="phone">{{ __('Phone (optional)') }}</label>
        <input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" value="{{ old('phone') }}">
        @error('phone')<p class="err">{{ $message }}</p>@enderror
        <label for="note">{{ __('Anything we should know? (optional)') }}</label>
        <textarea id="note" name="note" rows="3" maxlength="300">{{ old('note') }}</textarea>
        @error('note')<p class="err">{{ $message }}</p>@enderror
        <div class="hp" aria-hidden="true"><label for="website">{{ __('Leave this empty') }}</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
        <label class="agree"><input type="checkbox" name="agree" value="1" @checked(old('agree')) required aria-required="true"><span>I agree that {{ $brand }} may contact me about this booking, including by email.</span></label>
        @error('agree')<p class="err">{{ $message }}</p>@enderror
        <button type="submit" class="btn">{{ __('Book this time') }}</button>
    </form>
    @endif
</div>
@endsection
