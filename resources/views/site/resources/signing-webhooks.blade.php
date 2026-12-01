@extends('layouts.article')

@section('body')
<p>A webhook URL is a door that anyone who learns the address can knock on. Signing the request is how the receiver knows the knock came from you.</p>

<h2>Why a shared secret in the URL is not enough</h2>
<p>URLs end up in logs, browser history and screenshots. If the secret is part of the URL, anyone who sees it can send enquiries, and nothing stops them from replaying an old request.</p>

<h2>Sign the body, not the URL</h2>
<ol>
    <li>Share a secret once, out of band. It never travels with the request.</li>
    <li>The sender computes an HMAC-SHA256 of the timestamp and the exact request body using that secret, and sends the result in a header.</li>
    <li>The receiver recomputes the HMAC from the body it received and compares the two values in constant time.</li>
</ol>

<h2>Add a timestamp</h2>
<p>Include the time in what is signed and reject requests older than a few minutes. A recorded request then stops working shortly after it was captured.</p>

<h2>Handle retries safely</h2>
<p>Senders retry. Give each enquiry an external id so the receiver can recognise a repeat and answer "already received" instead of creating a duplicate.</p>

<h2>Rotate secrets</h2>
<p>When a secret might have leaked, replace it. A good receiver lets you do that without touching other sources.</p>

<p>The signing format HizFlow uses is on the <a href="{{ route('site.platform') }}#intake">Platform page</a>.</p>
@endsection
