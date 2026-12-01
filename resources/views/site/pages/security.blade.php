@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Security') }}</p>
        <h1>{{ __('What we do,') }} <em>{{ __('and what we have not done') }}</em></h1>
        <p class="lede">{{ __('A security page that lists only strengths is marketing. This one lists both. Everything under "In place" is covered by an automated test or a setting you can inspect.') }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="{{ __('In place') }}" />
        <ul class="ruled">
            <li><span>{{ __('Customer separation') }}</span><p>{{ __('Every query is limited to the signed-in person\'s workspace, and returns nothing when no workspace is known. Another customer\'s record answers "not found". Tested across enquiries, owners, sources, settings, webhooks, the audit log and every CRM record: contacts, companies, deals, tasks and automations.') }}</p></li>
            <li><span>{{ __('Signed intake') }}</span><p>{{ __('Webhooks need an HMAC-SHA256 signature and a timestamp within five minutes. Signatures are compared in constant time.') }}</p></li>
            <li><span>{{ __('Secrets at rest') }}</span><p>{{ __('Webhook secrets, CRM credentials and WhatsApp tokens are encrypted. Passwords are hashed. Invitation and reset links store only a hash.') }}</p></li>
            <li><span>{{ __('Sign-in protection') }}</span><p>{{ __('Rate limits on sign-in, signup, password reset and invitations. One identical message for an unknown address and a wrong password, and a reset form that never reveals whether an address has an account.') }}</p></li>
            <li><span>{{ __('Verified email') }}</span><p>{{ __('Required before the app can be used. Invitations work only for the invited, verified address.') }}</p></li>
            <li><span>{{ __('Roles') }}</span><p>{{ __('Viewers read, members work enquiries, admins and owners manage settings and people. A workspace always keeps one owner.') }}</p></li>
            <li><span>{{ __('Plan limits') }}</span><p>{{ __('Members, sources, contacts, automations and monthly enquiries are limited by plan in the backend, so a limit holds whichever screen or API call tried to pass it.') }}</p></li>
            <li><span>{{ __('Safe CSV') }}</span><p>{{ __('Contact exports neutralise spreadsheet formulas, and imports validate every row and save nothing from a refused file.') }}</p></li>
            <li><span>{{ __('Audit log') }}</span><p>{{ __('Sign-ins, invitations, role changes and removals, plus CRM changes, imports and exports, automations and plan changes, with who and when.') }}</p></li>
            <li><span>{{ __('Browser protections') }}</span><p>{{ __('Content-type sniffing off, framing denied, strict referrer and permissions policies, HTTPS-only transport on the hosted site.') }}</p></li>
            <li><span>{{ __('Dependencies') }}</span><p>{{ __('Checked with') }} <span class="mono">{{ __('composer audit') }}</span> {{ __('and') }} <span class="mono">{{ __('npm audit') }}</span>{{ __('; the last run found no known advisories.') }}</p></li>
        </ul>
    </div>
</section>

<section class="section on-ink">
    <div class="wrap">
        <x-site.section-head no="02" title="{{ __('Not done yet') }}" />
        <ul class="ruled">
            <li><span>{{ __('Third-party audit') }}</span><p>{{ __('No external penetration test, and no SOC 2 or ISO 27001 certificate.') }}</p></li>
            <li><span>{{ __('Content-Security-Policy') }}</span><p>{{ __('Not set yet. Pages still use a few small inline scripts that a strict policy would block.') }}</p></li>
            <li><span>{{ __('Two-factor sign-in') }}</span><p>{{ __('Not built.') }}</p></li>
            <li><span>{{ __('Data export and deletion') }}</span><p>{{ __('No self-service button. We do both by hand on request.') }}</p></li>
            <li><span>{{ __('Uptime') }}</span><p>{{ __('No commitment. The free hosted instance can sleep when idle.') }}</p></li>
            <li><span>{{ __('Backups and region') }}</span><p>{{ __('Depend on the hosting plan and have not been independently verified.') }}</p></li>
        </ul>
        <div class="notice notice-dark mt-5">
            <strong style="color:#fff">{{ __('Found a vulnerability?') }}</strong> {{ __('Tell us through the') }} <a href="{{ route('site.contact', ['interest' => 'question']) }}" style="color:#fff">contact form</a> {{ __('and give us reasonable time to fix it before you publish. We will not take legal action against good-faith research.') }}
        </div>
    </div>
</section>
@include('site.partials.closing')
@endsection
