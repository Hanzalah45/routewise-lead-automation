@extends('layouts.app')
@section('title', 'Sign-in security')

@section('content')
<x-page-head title="Sign-in security" sub="Ask for a code from an authenticator app after your password, so a stolen password alone is not enough."/>

<div class="row g-3">
    <div class="col-lg-7">
        <section class="panel">
            <div class="panel-head"><h2>Two-factor sign-in</h2>@if($user->hasTwoFactor())<span class="tag ok">On</span>@else<span class="tag">Off</span>@endif</div>
            <div class="panel-body">
                @if($codes)
                    <div class="notice mb-3">
                        <b>Your recovery codes</b>
                        <p class="fs-sm mb-2">Keep these somewhere safe, apart from your phone. Each works once if you lose your authenticator app. They are shown only now.</p>
                        <div class="mono fs-sm" style="columns:2">@foreach($codes as $c)<div>{{ $c }}</div>@endforeach</div>
                    </div>
                @endif

                @if($user->hasTwoFactor())
                    <p class="fs-sm">Sign-in asks for a code from your app. You have <b>{{ $left }}</b> unused recovery code{{ $left === 1 ? '' : 's' }}.</p>

                    <form method="post" action="{{ route('security.regenerate') }}" class="row g-2 align-items-end mb-4">@csrf
                        <div class="col-md-7"><label class="form-label fs-sm" for="rg-pw">Password, to make new recovery codes</label><input class="form-control form-control-sm @error('password') is-invalid @enderror" type="password" id="rg-pw" name="password" autocomplete="current-password" required>@error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-5"><button class="btn btn-outline-secondary btn-sm" type="submit">Make new recovery codes</button></div>
                    </form>

                    <form method="post" action="{{ route('security.disable') }}" data-confirm="Sign-in will ask for your password only." data-confirm-title="Turn off two-factor?" data-confirm-ok="Turn off" class="row g-2">@csrf @method('DELETE')
                        <div class="col-md-5"><label class="form-label fs-sm" for="off-pw">Password</label><input class="form-control form-control-sm" type="password" id="off-pw" name="password" autocomplete="current-password" required></div>
                        <div class="col-md-4"><label class="form-label fs-sm" for="off-code">Code or recovery code</label><input class="form-control form-control-sm @error('code') is-invalid @enderror" id="off-code" name="code" autocomplete="one-time-code" required>@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-3 d-flex align-items-end"><button class="btn btn-outline-danger btn-sm" type="submit">Turn off</button></div>
                    </form>
                @elseif($enrolling)
                    <ol class="fs-sm ps-3">
                        <li>In an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy), add an account by key.</li>
                        <li>Enter this key: <span class="mono fw-semibold" style="word-break:break-all">{{ $secret }}</span> (time-based, 6 digits). On a phone you can also <a href="{{ $uri }}">open it in your app</a>.</li>
                        <li>Type the 6 digits the app now shows to finish.</li>
                    </ol>
                    <form method="post" action="{{ route('security.confirm') }}" class="d-flex gap-2 align-items-start">@csrf
                        <div><input class="form-control form-control-sm @error('code') is-invalid @enderror" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="123456" aria-label="Code from your app" required autofocus>@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <button class="btn btn-primary btn-sm" type="submit">Turn on</button>
                    </form>
                    <div class="fs-xs text-muted-2 mt-2">Nothing changes at sign-in until this step is done. Reloading this page keeps the same key.</div>
                @else
                    <p class="fs-sm">Off. Anyone with your password can sign in.</p>
                    <form method="post" action="{{ route('security.begin') }}">@csrf<button class="btn btn-primary btn-sm" type="submit">Set up two-factor sign-in</button></form>
                @endif
                @error('password')@if(! $user->hasTwoFactor())<div class="text-danger fs-sm mt-2">{{ $message }}</div>@endif @enderror
            </div>
        </section>

        <section class="panel mt-3">
            <div class="panel-head"><h2>Download my data</h2></div>
            <div class="panel-body">
                <p class="fs-sm">A JSON file of what is held about you as a person: your profile, the workspaces you belong to and your role in each, and the sign-in and security events recorded against your account. It never contains your password, authenticator key or recovery codes. Leads and calls belong to the workspace; its admins export those.</p>
                <form method="post" action="{{ route('account.export') }}" class="row g-2 align-items-end">@csrf
                    <div class="col-md-7"><label class="form-label fs-sm" for="ex-pw">Password</label><input class="form-control form-control-sm @error('export_password') is-invalid @enderror" type="password" id="ex-pw" name="export_password" autocomplete="current-password" required>@error('export_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-5"><button class="btn btn-outline-secondary btn-sm" type="submit">Download</button></div>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
