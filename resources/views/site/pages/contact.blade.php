@extends('layouts.site')
@section('title', __('Contact and demo'))
@section('description', __('Book a HizFlow demo, ask a question or tell us what you need from paid plans. We reply by email.'))

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Contact') }}</p>
        <h1>{{ __('Book a demo,') }} <em>{{ __('or ask us anything') }}</em></h1>
        <p class="lede">{{ __('Tell us a little about your team and we will reply by email. A person reads every message.') }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-lg-7">
                @if(session('sent'))
                    <div class="notice ok" role="status" tabindex="-1"><strong>{{ __('Thank you.') }}</strong> {{ __('If your details were valid we have your message and will reply to the email address you gave.') }}</div>
                @else
                    @if($errors->any())
                        <div class="notice err mb-4" role="alert" tabindex="-1" data-error-summary>
                            <strong>Please fix {{ $errors->count() === 1 ? 'this' : 'these' }}:</strong>
                            <ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <form method="post" action="{{ route('site.contact.send') }}" novalidate data-loading>
                        @csrf
                        <input type="hidden" name="rendered_at" value="{{ $renderedAt }}">
                        <div class="hp" aria-hidden="true"><label>{{ __('Leave this empty') }} <input type="text" name="hp_website" tabindex="-1" autocomplete="new-password"></label></div>

                        <div class="mb-3">
                            <label class="form-label" for="interest">{{ __('What would you like?') }} <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden"> {{ __('(required)') }}</span></label>
                            <select class="form-select @error('interest') is-invalid @enderror" id="interest" name="interest" required @error('interest') aria-invalid="true" @enderror>
                                @unless ($interest)<option value="" @selected(! old('interest'))>{{ __('Choose…') }}</option>@endunless
                                @foreach(\App\Models\ContactRequest::INTERESTS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('interest', $interest) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="name">{{ __('Your name') }} <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden"> {{ __('(required)') }}</span></label>
                                <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="120" @error('name') aria-invalid="true" aria-describedby="name-err" @enderror>
                                @error('name')<div class="invalid-feedback" id="name-err">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="email">{{ __('Work email') }} <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden"> {{ __('(required)') }}</span></label>
                                <input class="form-control @error('email') is-invalid @enderror" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="190" @error('email') aria-invalid="true" aria-describedby="email-err" @enderror>
                                @error('email')<div class="invalid-feedback" id="email-err">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="company">{{ __('Company') }} <span class="muted">{{ __('(optional)') }}</span></label>
                                <input class="form-control" id="company" name="company" value="{{ old('company') }}" autocomplete="organization" maxlength="160">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="team_size">{{ __('Team size') }} <span class="muted">{{ __('(optional)') }}</span></label>
                                <select class="form-select" id="team_size" name="team_size">
                                    <option value="">{{ __('Prefer not to say') }}</option>
                                    @foreach(\App\Models\Workspace::TEAM_SIZES as $key => $label)<option value="{{ $key }}" @selected((string) old('team_size') === (string) $key)>{{ __($label) }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="message">{{ __('How can we help?') }} <span class="muted">{{ __('(at least 10 characters)') }}</span> <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden"> {{ __('(required)') }}</span></label>
                            <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="5" required maxlength="2000" @error('message') aria-invalid="true" aria-describedby="message-err" @enderror>{{ old('message') }}</textarea>
                            @error('message')<div class="invalid-feedback" id="message-err">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-check mb-4">
                            <input class="form-check-input @error('consent') is-invalid @enderror" type="checkbox" id="consent" name="consent" value="1" @checked(old('consent')) @error('consent') aria-invalid="true" aria-describedby="consent-err" @enderror>
                            <label class="form-check-label" for="consent">{{ __('I agree that :company may use these details to reply to me, as described in the', ['company' => config('site.company')]) }} <a href="{{ route('site.privacy') }}">{{ __('privacy policy') }}</a>. <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">{{ __('(required)') }}</span></label>
                            @error('consent')<div class="invalid-feedback d-block" id="consent-err">{{ $message }}</div>@enderror
                        </div>
                        <button class="btn btn-ink btn-lg" type="submit" data-loading-text="Sending"><span class="spinner" aria-hidden="true"></span><span class="label-text">{{ __('Send message') }}</span></button>
                        <p class="small muted mt-3 mb-0"><span class="text-danger">*</span> {{ __('Required') }}</p>
                    </form>
                @endif
            </div>
            <div class="col-lg-4 offset-lg-1">
                <h2 class="fs-5">{{ __('What happens next') }}</h2>
                <ol class="ruled mt-3" style="counter-reset:n">
                    <li style="grid-template-columns:1fr"><p>{{ __('Your message is stored and sent to our inbox.') }}</p></li>
                    <li style="grid-template-columns:1fr"><p>{{ __('We reply by email. We do not call unless you ask.') }}</p></li>
                    <li style="grid-template-columns:1fr"><p>{{ __('We never add you to a mailing list from this form.') }}</p></li>
                </ol>
            </div>
        </div>
    </div>
</section>
@endsection
