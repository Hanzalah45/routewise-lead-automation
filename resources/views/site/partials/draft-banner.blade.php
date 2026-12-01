@unless (\App\Site\LegalFacts::final())
<div class="draft-banner" role="note">
    <div class="wrap">
        <strong>{{ __('Draft.') }}</strong> {!! __('This text explains in plain language how the service handles your data and what each side agrees to. It has not been reviewed by a lawyer and is not yet a final legal document. Last updated :date.', ['date' => \Illuminate\Support\Carbon::parse(config('site.legal_updated'))->translatedFormat('j F Y')]) !!}
        @if ($missing = \App\Site\LegalFacts::missing())
            <span class="d-block mt-1">{!! __('Still to be filled in by the operator: :missing.', ['missing' => implode('; ', $missing)]) !!}</span>
        @endif
    </div>
</div>
@endunless
