@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@php
    $product = config('app.name');
    $L = fn (string $k) => \App\Site\LegalFacts::html($k);
@endphp

@section('content')
@include('site.partials.draft-banner')
<section class="section-tight">
    <div class="wrap prose">
        <h1 class="fs-1">Terms of service (draft)</h1>
        <p>These terms are an agreement between the business that uses {{ $product }} ("you") and {!! $L('entity') !!} ("we", "us"), registered at {!! $L('address') !!}. They apply to the free trial and to the paid pilot. By creating a workspace, or by accepting these terms when you are invited to one, you agree to them. If you accept for a company, you confirm you may bind it.</p>
        <p>{{ $product }} is for businesses. It is not for personal or household use.</p>

        <h2>1. What {{ $product }} does, and what it does not</h2>
        <ul>
            <li>It receives the enquiries your forms and channels send in, shows who has to answer them, times the answer, reminds people, and reports where enquiries went unanswered.</li>
            <li>It records what a person did. "Contacted" is set only when a person answers. An automatic message never counts as an answer, and a message is shown as "sent" only when the sending service accepted it. A message that was only recorded, or that failed, is shown that way.</li>
            <li>It does <strong>not</strong> guarantee that enquiries are answered, that customers reply, or that you win business. Reply targets are set by you. We do not promise any sales or response result.</li>
            <li>Features marked "built" on our website have been tested against documented behaviour but may not yet have been run on a live account of every outside service. Use them knowing that.</li>
        </ul>

        <h2>2. Accounts and people in your workspace</h2>
        <ul>
            <li>You choose who may sign in and what they may do (owner, admin, manager, member, viewer, or a custom role). You are responsible for what they do in your workspace and for removing people who leave.</li>
            <li>Keep sign-in details secret. We offer two-factor sign-in; we recommend it for owners and admins. Tell us at once if you think an account was used by someone else.</li>
            <li>Give us true information when you sign up and keep it current.</li>
        </ul>

        <h2>3. Trial, pilot and payment</h2>
        <ul>
            <li><strong>Trial:</strong> free for 14 days, no card needed. When it ends the workspace becomes read-only; we do not delete it automatically. You can still read and export what is there.</li>
            <li><strong>Pilot and paid plans:</strong> {!! $L('price') !!}. The price, what it includes and how it is billed are shown to you in writing before you pay anything, and we never take a payment without your explicit consent. Prices exclude taxes where taxes apply.</li>
            <li><strong>Cancelling and refunds:</strong> you can cancel at any time by writing to {!! $L('email') !!}. {!! $L('refund') !!}</li>
            <li>We may change prices for future periods with at least 30 days' written notice, and you may cancel before the change applies.</li>
        </ul>

        <h2>4. Your data, and who is responsible for what</h2>
        <ul>
            <li>You own the enquiries and other content you put into {{ $product }}. We use them only to provide the service to you, as set out in our <a href="{{ route('site.privacy') }}">privacy policy</a> and <a href="{{ route('site.dpa') }}">data processing terms</a>. We do not sell them and do not use them for advertising.</li>
            <li>For the personal data of the people who contact your business, <strong>you</strong> decide why and how it is used (you are the "controller" or "business"), and we act on your instructions (we are the "processor" or "service provider"). For your own account details, we are responsible.</li>
            <li>You must have a lawful basis, and where the law requires it the person's consent, to collect and use their data and to contact them. {{ $product }} records the consent a form or person reports; it does not decide for you that consent is valid.</li>
            <li>You must answer the requests of the people in your enquiries (access, correction, deletion and so on). Settings has tools to find, export and erase a person's data to help you do that.</li>
            <li>You can export your data, and ask us to delete your workspace, at any time.</li>
        </ul>

        <h2>5. Acceptable use</h2>
        <ul>
            <li>Do not use {{ $product }} to send unsolicited or bulk messages, to contact people who have not agreed to hear from you, or to break marketing, messaging or privacy laws that apply to you (for example CAN-SPAM, TCPA, PECR, GDPR and the rules of the country you operate in).</li>
            <li>Do not put in data you have no right to hold, or special categories of data (for example health records or payment card numbers) unless you have the right to and the service has been agreed in writing as suitable for it.</li>
            <li>Do not try to reach another customer's data, probe or overload the service, or work around its limits and security.</li>
            <li>Follow the rules of the services you connect, such as WhatsApp Business, Zoom, HubSpot or Pipedrive.</li>
        </ul>

        <h2>6. Messages sent through the service</h2>
        <ul>
            <li>Emails written by your people, booking confirmations and reminders, and other emails you switch on are sent from our sending address in the name of your business, with replies going to the person's own address. {{ $product }} does not read mailboxes.</li>
            <li>The booking page and review requests contact only people who gave an email address and agreed. A person always reads and sends a review request or a message offering a new time.</li>
            <li>To protect everyone's sending reputation we limit how many emails a workspace can send per day, and we may pause sending that looks abusive.</li>
            <li>We are not responsible for a message that an email or messaging provider, or the recipient's service, delays, filters or refuses.</li>
        </ul>

        <h2>7. Outside tools you connect</h2>
        <p>If you connect your own CRM, spreadsheet, web address, calendar, phone system or messaging account, you give {{ $product }} permission to send them the data you chose, using the keys or tokens you supplied. Once a copy is in that tool, it is under that tool's rules and yours, not ours. Keys and tokens are stored encrypted. Remove a connection in Settings at any time. We are not responsible for the outside tool's availability, errors or what it does with the data.</p>

        <h2>8. Availability, support and changes</h2>
        <ul>
            <li>During the trial and pilot the service is provided without an uptime guarantee. We aim to keep it running, take nightly encrypted backups, and tell you promptly about problems that affect you.</li>
            <li>We may improve or change features. If we remove a feature you rely on, we give reasonable notice and a way to take your data with you.</li>
            <li>We may suspend the service briefly for maintenance or to protect it.</li>
        </ul>

        <h2>9. Confidentiality and feedback</h2>
        <p>Each side keeps the other's non-public information confidential and uses it only for this agreement. We will not use your name, logo or numbers publicly without your written permission. If you give us feedback, we may use it to improve the service without owing you anything for it.</p>

        <h2>10. Our rights in the service</h2>
        <p>The service, its software, design and name belong to us or our licensors. You get a limited, non-exclusive right to use it for your business while this agreement lasts. You keep all rights in your own data.</p>

        <h2>11. Ending</h2>
        <ul>
            <li>You may stop at any time. We may suspend or end a workspace that seriously or repeatedly breaks these terms, or after telling you in writing, with reasonable notice.</li>
            <li>After the agreement ends we keep your data for a short period so you can export it (30 days unless you ask us to delete sooner), then delete it from our systems. Copies in encrypted backups are overwritten as the backups rotate, within about 14 days after that.</li>
            <li>Sections that by their nature should continue (confidentiality, liability, payment owed, governing law) do.</li>
        </ul>

        <h2>12. Warranty and liability</h2>
        <ul>
            <li>The service is provided "as is" and "as available". To the extent the law allows, we do not make promises beyond those written here.</li>
            <li>To the extent the law allows, we are not liable for indirect or consequential loss, or for lost sales, profit or goodwill. Our total liability for anything arising from the service in any 12 months is limited to the amount you paid us in that period, or USD 100 if you paid nothing.</li>
            <li>You are responsible for claims that arise from your data or from your messages to your customers, including contacting people without a valid basis, and you will cover our reasonable costs from such claims.</li>
            <li>Nothing here limits liability that the law does not allow to be limited, such as for fraud or for death or personal injury caused by negligence.</li>
        </ul>

        <h2>13. Changes to these terms</h2>
        <p>If we change these terms in a way that matters, we tell the workspace owner by email at least 30 days before the change applies. If you do not agree you may cancel before then.</p>

        <h2>14. Law and disputes</h2>
        <p>{!! $L('law') !!}</p>

        <h2>15. Contact</h2>
        <p>Write to {!! $L('email') !!}, or use the <a href="{{ route('site.contact') }}">contact form</a>.</p>
    </div>
</section>
@endsection
