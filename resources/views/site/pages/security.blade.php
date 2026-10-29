@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Security</p>
        <h1>What we do, <em>and what we have not done.</em></h1>
        <p class="lede">A security page that lists only strengths is marketing. This one lists both. Everything under "In place" is covered by an automated test or a setting you can inspect.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="In place" />
        <ul class="ruled">
            <li><span>Customer separation</span><p>Every query is limited to the signed-in person's workspace, and returns nothing when no workspace is known. Another customer's record answers "not found". Tested across leads, owners, sources, settings, webhooks, the audit log and every CRM record: contacts, companies, deals, tasks and automations.</p></li>
            <li><span>Signed intake</span><p>Webhooks need an HMAC-SHA256 signature and a timestamp within five minutes. Signatures are compared in constant time.</p></li>
            <li><span>Secrets at rest</span><p>Webhook secrets, CRM credentials and WhatsApp tokens are encrypted. Passwords are hashed. Invitation and reset links store only a hash.</p></li>
            <li><span>Sign-in protection</span><p>Rate limits on sign-in, signup, password reset and invitations. One identical message for an unknown address and a wrong password, and a reset form that never reveals whether an address has an account.</p></li>
            <li><span>Verified email</span><p>Required before the app can be used. Invitations work only for the invited, verified address.</p></li>
            <li><span>Roles</span><p>Viewers read, members work leads, admins and owners manage settings and people. A workspace always keeps one owner.</p></li>
            <li><span>Plan limits</span><p>Members, sources, contacts, automations and monthly leads are limited by plan in the backend, so a limit holds whichever screen or API call tried to pass it.</p></li>
            <li><span>Safe CSV</span><p>Contact exports neutralise spreadsheet formulas, and imports validate every row and save nothing from a refused file.</p></li>
            <li><span>Audit log</span><p>Sign-ins, invitations, role changes and removals, plus CRM changes, imports and exports, automations and plan changes, with who and when.</p></li>
            <li><span>Browser protections</span><p>Content-type sniffing off, framing denied, strict referrer and permissions policies, HTTPS-only transport on the hosted site.</p></li>
            <li><span>Dependencies</span><p>Checked with <span class="mono">composer audit</span> and <span class="mono">npm audit</span>; the last run found no known advisories.</p></li>
        </ul>
    </div>
</section>

<section class="section on-ink">
    <div class="wrap">
        <x-site.section-head no="02" title="Not done yet" />
        <ul class="ruled">
            <li><span>Third-party audit</span><p>No external penetration test, and no SOC 2 or ISO 27001 certificate.</p></li>
            <li><span>Content-Security-Policy</span><p>Not set yet. Pages still use a few small inline scripts that a strict policy would block.</p></li>
            <li><span>Two-factor sign-in</span><p>Not built.</p></li>
            <li><span>Data export and deletion</span><p>No self-service button. We do both by hand on request.</p></li>
            <li><span>Uptime</span><p>No commitment. The free hosted instance can sleep when idle.</p></li>
            <li><span>Backups and region</span><p>Depend on the hosting plan and have not been independently verified.</p></li>
        </ul>
        <div class="notice mt-5" style="background:var(--ink-2);color:#dfe5f1">
            <strong style="color:#fff">Found a vulnerability?</strong> Tell us through the <a href="{{ route('site.contact', ['interest' => 'question']) }}" style="color:#fff">contact form</a> and give us reasonable time to fix it before you publish. We will not take legal action against good-faith research.
        </div>
    </div>
</section>
@include('site.partials.closing')
@endsection
