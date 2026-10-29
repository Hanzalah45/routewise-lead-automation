@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Security</p>
        <h1>What we do, and what we have not done yet.</h1>
        <p class="lede mt-3">A security page that only lists strengths is marketing. This one lists both, and every item under "in place" is covered by an automated test or a configuration you can inspect.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-6">
                <h2 class="fs-4 mb-3"><i class="bi bi-check-circle-fill text-success me-2"></i>In place</h2>
                <ul class="d-grid gap-3">
                    <li><strong>Customer separation.</strong> Every query is limited to the signed-in person's workspace. If no workspace is known, no data is returned. Another customer's record answers "not found". Tested across leads, owners, sources, settings, webhooks and the audit log.</li>
                    <li><strong>Signed intake.</strong> Webhooks need an HMAC-SHA256 signature and a fresh timestamp. Comparisons are constant-time.</li>
                    <li><strong>Secrets at rest.</strong> Webhook secrets, CRM credentials and WhatsApp tokens are encrypted. Passwords are hashed. Invitation and reset links store only a hash.</li>
                    <li><strong>Sign-in protection.</strong> Rate limits on sign-in, signup, password reset and invitations. One identical message for an unknown address and a wrong password. The reset form never reveals whether an address has an account.</li>
                    <li><strong>Email verification</strong> before the app can be used, and invitations that only work for the invited, verified address.</li>
                    <li><strong>Roles.</strong> Viewers are read-only, members work leads, admins and owners manage settings and people. A workspace always keeps one owner.</li>
                    <li><strong>Audit log</strong> of sign-ins, invitations, role changes and removals.</li>
                    <li><strong>Browser protections:</strong> content-type sniffing off, framing denied, strict referrer and permissions policies, HTTPS-only transport on the hosted site.</li>
                    <li><strong>Dependencies</strong> are checked with <span class="mono">composer audit</span> and <span class="mono">npm audit</span>; the last run found no known advisories.</li>
                </ul>
            </div>
            <div class="col-lg-6">
                <h2 class="fs-4 mb-3"><i class="bi bi-dash-circle-fill text-warning me-2"></i>Not done yet</h2>
                <ul class="d-grid gap-3">
                    <li><strong>No third-party audit.</strong> We have not had an external penetration test, and hold no SOC 2 or ISO 27001 certificate.</li>
                    <li><strong>No Content-Security-Policy</strong> header yet.</li>
                    <li><strong>No two-factor sign-in.</strong></li>
                    <li><strong>No self-service data export or deletion.</strong> We do both by hand on request.</li>
                    <li><strong>No uptime commitment.</strong> The free hosted instance can sleep when idle.</li>
                    <li><strong>Hosting-level backups and region</strong> depend on the hosting plan and have not been independently verified.</li>
                </ul>
                <div class="notice mt-4">
                    <strong>Found a vulnerability?</strong> Please tell us through the <a href="{{ route('site.contact', ['interest' => 'question']) }}">contact form</a> and give us a reasonable time to fix it before you publish. We will not take legal action against good-faith research.
                </div>
            </div>
        </div>
    </div>
</section>
@include('site.partials.cta')
@endsection
