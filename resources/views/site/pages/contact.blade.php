@extends('layouts.site')
@section('title', 'Contact and demo')
@section('description', 'Book a Routewise demo, ask a question or tell us what you need from paid plans. We reply by email.')

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Contact</p>
        <h1>Book a demo or ask us anything.</h1>
        <p class="lede mt-3">Tell us a little about your team and we will reply by email. A real person reads every message.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        <div class="row g-5">
            <div class="col-lg-7">
                @if(session('sent'))
                    <div class="notice ok" role="status"><strong>Thank you.</strong> If your details were valid we have your message and will reply to the email address you gave.</div>
                @else
                    @if($errors->any())
                        <div class="notice mb-4" role="alert"><strong>Please check the form.</strong> {{ $errors->first() }}</div>
                    @endif
                    <form method="post" action="{{ route('site.contact.send') }}" novalidate>
                        @csrf
                        <input type="hidden" name="rendered_at" value="{{ $renderedAt }}">
                        <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                        <div class="mb-3">
                            <label class="form-label" for="interest">What would you like?</label>
                            <select class="form-select @error('interest') is-invalid @enderror" id="interest" name="interest" required>
                                @foreach(\App\Models\ContactRequest::INTERESTS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('interest', $interest ?: 'demo') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('interest')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="name">Your name</label>
                                <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="120">
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="email">Work email</label>
                                <input class="form-control @error('email') is-invalid @enderror" id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="190">
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label" for="company">Company <span class="muted">(optional)</span></label>
                                <input class="form-control" id="company" name="company" value="{{ old('company') }}" autocomplete="organization" maxlength="160">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="team_size">Team size <span class="muted">(optional)</span></label>
                                <select class="form-select" id="team_size" name="team_size">
                                    <option value="">Prefer not to say</option>
                                    @foreach(\App\Models\Workspace::TEAM_SIZES as $key => $label)<option value="{{ $key }}" @selected((string) old('team_size') === (string) $key)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="message">How can we help?</label>
                            <textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="5" required maxlength="2000">{{ old('message') }}</textarea>
                            @error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-check mb-4">
                            <input class="form-check-input @error('consent') is-invalid @enderror" type="checkbox" id="consent" name="consent" value="1" @checked(old('consent'))>
                            <label class="form-check-label" for="consent">I agree that {{ config('site.company') }} may use these details to reply to me, as described in the <a href="{{ route('site.privacy') }}">privacy policy</a>.</label>
                            @error('consent')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <button class="btn btn-ink btn-lg" type="submit">Send message</button>
                    </form>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="card-s">
                    <h2 class="fs-5">What happens next</h2>
                    <ol class="ps-3 mb-0">
                        <li class="mb-2">Your message is stored and sent to our inbox.</li>
                        <li class="mb-2">We reply by email. We do not call unless you ask.</li>
                        <li>We never add you to a mailing list from this form.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
