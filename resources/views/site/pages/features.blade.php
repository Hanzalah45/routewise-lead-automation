@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Features</p>
        <h1>What Routewise does, in plain terms.</h1>
        <p class="lede mt-3">Each item below exists in the product today. A short list at the end says what does not exist yet.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        <div class="row g-4">
            @foreach([
                ['bi-box-arrow-in-down', 'Signed intake', 'Every source gets its own secret. A request must carry an HMAC-SHA256 signature and a fresh timestamp, so a leaked URL alone cannot create leads or replay old ones.'],
                ['bi-funnel', 'Duplicate and spam handling', 'The same person arriving twice is linked, not doubled. Throwaway domains and spam phrases are held for a person to review.'],
                ['bi-sliders2', 'Scoring you can read', 'Rules add or subtract points for things like job title, company, budget words and consent. Open a lead to see which rules fired. A simulator shows a rule change before you save it.'],
                ['bi-signpost-split', 'Routing', 'Leads go to an owner by region and segment, balanced by daily capacity. Reassigning restarts the response window for the new owner.'],
                ['bi-stopwatch', 'First-response clock', 'Set a deadline per tier and your business hours. A missed deadline escalates and shows on the dashboard. The source report shows which sources are answered fastest.'],
                ['bi-arrow-repeat', 'CRM sync with retries', 'Leads are written to your CRM with an idempotency key. If the CRM is down, they wait and retry with backoff. Nothing is dropped silently.'],
                ['bi-chat-dots', 'Conversations', 'Message a lead who gave consent and has a valid phone number, and read their replies on the lead. By default messages are only recorded; connecting WhatsApp needs your own Meta business account.'],
                ['bi-cpu', 'Lead reading', 'A rule-based reader pulls team size, timing and intent out of the message. It is not AI, and it says so. You can switch on an AI provider with your own key; its answers are checked and fall back to the rules if they are malformed.'],
                ['bi-people', 'Teams, roles and invitations', 'Owner, admin, manager, member and viewer. Invitations only work for the invited, verified email address. A workspace always keeps one owner.'],
                ['bi-journal-text', 'Audit log', 'Sign-ins, invitations, role changes and removals are recorded with who and when.'],
                ['bi-shield-lock', 'Separate workspaces', 'Each customer sees only its own leads, owners, rules, sources and settings. This is enforced in the data layer and covered by automated tests.'],
                ['bi-hourglass-split', 'Free trial', '14 days, no card. Afterwards the workspace is read-only, so your data stays visible.'],
            ] as [$icon, $name, $text])
                <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi {{ $icon }}"></i></span><h3>{{ $name }}</h3><p>{{ $text }}</p></div></div>
            @endforeach
        </div>
    </div>
</section>

<section class="section band-paper">
    <div class="container">
        <div class="row g-5">
            <div class="col-lg-6">
                <h2>Not built yet</h2>
                <p class="lede mt-3">So you can judge Routewise on what it is, not on a roadmap.</p>
            </div>
            <div class="col-lg-6">
                <ul class="d-grid gap-2">
                    <li>A full CRM: contacts, companies, deals and pipelines. Routewise sends leads to your CRM instead.</li>
                    <li>Billing and paid plans.</li>
                    <li>A visual workflow builder.</li>
                    <li>Two-factor sign-in.</li>
                    <li>Slack alerts and a spreadsheet export.</li>
                    <li>Data export and account deletion from inside the app (ask us and we will do it by hand).</li>
                </ul>
            </div>
        </div>
    </div>
</section>
@include('site.partials.cta')
@endsection
