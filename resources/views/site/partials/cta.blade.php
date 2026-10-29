@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))
<section class="section band-ink">
    <div class="container text-center">
        <h2>See your own leads move through it.</h2>
        <p class="lede mx-auto mt-3">@if($signup)Start a free workspace in a couple of minutes, or ask us for a walk-through.@else Ask us for a walk-through.@endif</p>
        <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">
            @if($signup)<a class="btn btn-saffron btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
            <a class="btn btn-line btn-lg" style="color:#fff;border-color:#55627c" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
        </div>
    </div>
</section>
