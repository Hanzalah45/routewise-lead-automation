@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
@include('site.partials.draft-banner')
<section class="section-tight">
    <div class="container prose">
        <h1 class="fs-1">Terms of service (draft)</h1>
        <h2>1. Who we are</h2>
        <p>Routewise is provided by {{ config('site.company') }} ("we"). By creating a workspace you ("you") agree to these terms for the free trial.</p>
        <h2>2. The trial</h2>
        <p>The trial is free for 14 days and needs no payment details. When it ends the workspace becomes read-only. There are no paid plans yet; if that changes, you will be shown the price and asked to agree before anything is charged.</p>
        <h2>3. Your data</h2>
        <p>You own the leads and other content you put into Routewise. You are responsible for having a lawful basis to collect and process the personal data of the people in your leads, including their consent where required. We process that data only to provide the service to you.</p>
        <h2>4. Acceptable use</h2>
        <ul>
            <li>Do not use Routewise to send unsolicited messages or to contact people who have not agreed to hear from you.</li>
            <li>Do not try to access another customer's data, or to disrupt the service.</li>
            <li>Do not upload data you have no right to hold.</li>
        </ul>
        <h2>5. Availability and changes</h2>
        <p>The service is provided as is during the trial, without an uptime commitment. Features may change. Some integrations are marked as "built" because they have not been verified on live accounts; use them knowing that.</p>
        <h2>6. Ending</h2>
        <p>You can stop using Routewise at any time and ask us to delete your workspace. We may suspend a workspace that breaks these terms.</p>
        <h2>7. Liability</h2>
        <p>To the extent the law allows, we are not liable for indirect losses, such as lost sales, arising from use of the trial service. Nothing here limits liability that cannot be limited by law.</p>
        <h2>8. Contact</h2>
        <p>Questions: use the <a href="{{ route('site.contact') }}">contact form</a>.</p>
    </div>
</section>
@endsection
