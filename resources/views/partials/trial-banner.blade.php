@php($ws = app(\App\Support\CurrentWorkspace::class)->get())
@if($ws && $ws->isTrialing() && ! config('routewise.public_demo'))
    @if($ws->trialExpired())
        <div class="demo-banner" role="alert"><i class="bi bi-lock-fill"></i>
            <div><strong>Your free trial has ended.</strong> This workspace is read-only. Paid plans are not available yet; contact us to continue.</div>
        </div>
    @else
        <div class="demo-banner" role="note"><i class="bi bi-hourglass-split"></i>
            <div><strong>Free trial: {{ $ws->trialDaysLeft() }} day{{ $ws->trialDaysLeft() === 1 ? '' : 's' }} left.</strong> No card on file; nothing will be charged.</div>
        </div>
    @endif
@endif
