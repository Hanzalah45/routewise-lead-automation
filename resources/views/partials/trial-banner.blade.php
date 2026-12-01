@php($ws = app(\App\Support\CurrentWorkspace::class)->get())
@php($tw = $tw ?? false)
@if($ws && $ws->isTrialing() && ! config('routewise.public_demo'))
    @if($ws->trialExpired())
        @if($tw)
            <p class="shrink-0 border-b border-late/30 bg-late-soft px-5 py-2 text-[13px] text-late md:px-8" role="alert"><strong>{{ __('Your free trial has ended.') }}</strong> This workspace is read-only. Paid plans are not available yet; <a href="{{ route('site.contact', ['interest' => 'paid_plans']) }}" class="font-medium underline">contact us</a> {{ __('to continue.') }}</p>
        @else
        <div class="demo-banner" role="alert"><i class="bi bi-lock-fill"></i>
            <div><strong>{{ __('Your free trial has ended.') }}</strong> This workspace is read-only. Paid plans are not available yet; contact us to continue.</div>
        </div>
        @endif
    @else
        @if($tw)
            <p class="shrink-0 border-b border-line bg-warn-soft px-5 py-2 text-[13px] text-warn md:px-8" role="note"><strong>Free trial: {{ $ws->trialDaysLeft() }} {{ $ws->trialDaysLeft() === 1 ? 'day' : 'days' }} left.</strong> No card on file; nothing will be charged. <a href="{{ route('billing.show') }}" class="font-medium underline">{{ __('Plan and usage') }}</a></p>
        @else
        <div class="demo-banner" role="note"><i class="bi bi-hourglass-split"></i>
            <div><strong>Free trial: {{ $ws->trialDaysLeft() }} day{{ $ws->trialDaysLeft() === 1 ? '' : 's' }} left.</strong> No card on file; nothing will be charged.</div>
        </div>
        @endif
    @endif
@endif
