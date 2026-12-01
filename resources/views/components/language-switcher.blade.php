@props(['class' => ''])
{{-- Language choice. Works without JavaScript: each language is a button that posts the choice, then the page comes back in that language. --}}
@php($current = app()->getLocale())
<details class="lang-switch {{ $class }}">
    <summary aria-label="{{ __('Language') }}: {{ config("locales.supported.{$current}.name") }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9s-1.3 6.4-3.9 9c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.6 12 3Z"/></svg>
        <span>{{ config("locales.supported.{$current}.name") }}</span>
    </summary>
    <form method="post" action="{{ route('locale.update') }}" class="lang-list" role="group" aria-label="{{ __('Language') }}">@csrf
        @foreach (config('locales.supported') as $code => $info)
            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" dir="{{ $info['dir'] }}" @if ($code === $current) aria-current="true" @endif>{{ $info['name'] }}</button>
        @endforeach
    </form>
</details>
