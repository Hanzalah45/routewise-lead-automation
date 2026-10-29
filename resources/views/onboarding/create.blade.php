@extends('auth.shell')
@section('title', $first ? 'Set up your workspace' : 'New workspace')

@section('form')
    <h2 class="mb-1">{{ $first ? 'Set up your workspace' : 'Create another workspace' }}</h2>
    <p class="text-muted-2 mb-4">A workspace holds your leads, owners, rules and connections. Your {{ $trialDays }}-day free trial starts now; no card is asked for.</p>
    <form method="post" action="{{ route('onboarding.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="name" class="form-label">Company or workspace name</label>
            <input type="text" id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required autofocus maxlength="120">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="row g-3 mb-3">
            <div class="col-6">
                <label for="country" class="form-label">Country</label>
                <select id="country" name="country" class="form-select @error('country') is-invalid @enderror" required>
                    <option value="">Choose…</option>@foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $label }}</option>@endforeach
                </select>
                @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6">
                <label for="timezone" class="form-label">Time zone</label>
                <select id="timezone" name="timezone" class="form-select @error('timezone') is-invalid @enderror" required>
                    @foreach($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', 'UTC') === $tz)>{{ $tz }}</option>@endforeach
                </select>
                @error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="mb-3">
            <label for="business_type" class="form-label">What kind of business?</label>
            <select id="business_type" name="business_type" class="form-select @error('business_type') is-invalid @enderror" required>
                <option value="">Choose…</option>@foreach(\App\Models\Workspace::BUSINESS_TYPES as $k => $label)<option value="{{ $k }}" @selected(old('business_type') === $k)>{{ $label }}</option>@endforeach
            </select>
            @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="row g-3 mb-3">
            <div class="col-6">
                <label for="team_size" class="form-label">Team size</label>
                <select id="team_size" name="team_size" class="form-select @error('team_size') is-invalid @enderror" required>
                    <option value="">Choose…</option>@foreach(\App\Models\Workspace::TEAM_SIZES as $k => $label)<option value="{{ $k }}" @selected(old('team_size') === (string) $k)>{{ $label }}</option>@endforeach
                </select>
                @error('team_size')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6">
                <label for="primary_use_case" class="form-label">Main goal</label>
                <select id="primary_use_case" name="primary_use_case" class="form-select @error('primary_use_case') is-invalid @enderror" required>
                    <option value="">Choose…</option>@foreach(\App\Models\Workspace::USE_CASES as $k => $label)<option value="{{ $k }}" @selected(old('primary_use_case') === $k)>{{ $label }}</option>@endforeach
                </select>
                @error('primary_use_case')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="sample_data" id="sample" value="1" @checked(old('sample_data'))>
            <label class="form-check-label" for="sample">Load sample leads so I can explore first <span class="text-muted-2">(clearly labelled, removable in one click)</span></label>
        </div>
        <button class="btn btn-primary w-100" type="submit">Create workspace</button>
    </form>
    @unless($first)<p class="fs-sm text-muted-2 mt-4 mb-0"><a href="{{ route('dashboard') }}">Cancel</a></p>@endunless
@endsection
