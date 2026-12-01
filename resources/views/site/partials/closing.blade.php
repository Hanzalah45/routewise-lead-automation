@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))
<section class="closing">
    <div class="wrap">
        <p class="label">{{ __('Next step') }}</p>
        <h2 class="mt-3">{{ __('See your own enquiries') }} <em>{{ __('on the record') }}</em></h2>
        <p class="lede mt-4">@if($signup){{ __('Start a free workspace in a few minutes, load clearly labelled sample leads, or ask us for a walk-through.') }}@else {{ __('Ask us for a walk-through of the product.') }}@endif</p>
        <div class="d-flex flex-wrap gap-3 mt-4">
            @if($signup)<a class="btn btn-saffron btn-lg" href="{{ route('register') }}">{{ __('Start free trial') }}</a>@endif
            <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">{{ __('Book a demo') }}</a>
        </div>
    </div>
</section>
