<?php

/*
 * Content and facts shown on the public marketing website. Nothing here may claim more than the product does:
 * statuses are "available", "built" (written and tested against faked responses, not yet run on a live account) or "planned".
 */
return [
    'company' => env('SITE_COMPANY', 'CoreHives'),

    // Where contact and demo requests are emailed. Requests are always stored; leave empty to only store them.
    'contact_email' => env('SITE_CONTACT_EMAIL'),

    'legal_updated' => '2026-11-13',

    // Facts only the owner can supply. Empty ones show as "to be confirmed" on the legal pages. Set SITE_LEGAL_FINAL=true only after a lawyer has reviewed the texts
    // and every fact below is filled in: until then the pages carry a draft banner.
    'legal' => [
        'entity' => env('SITE_LEGAL_ENTITY'),
        'address' => env('SITE_LEGAL_ADDRESS'),
        'email' => env('SITE_LEGAL_EMAIL'),
        'hosting' => env('SITE_HOSTING_PROVIDER'),
        'hosting_country' => env('SITE_HOSTING_COUNTRY'),
        'mail_provider' => env('SITE_MAIL_PROVIDER'),
        'law' => env('SITE_GOVERNING_LAW'),
        'price' => env('SITE_PILOT_PRICE'),
        'refund' => env('SITE_REFUND_RULE'),
        'final' => (bool) env('SITE_LEGAL_FINAL', false),
    ],

    // Companies that handle customer data on our behalf, shown on /subprocessors. Hosting and email come from the legal facts above; list the rest here.
    // Only list a provider that is actually switched on for the live service (a payment provider once billing is open, for example).
    // Each: name, purpose, data (what it sees), location (where it processes it).
    'subprocessors' => [],

    // null: indexable only when APP_ENV is production. Set SITE_INDEXABLE=false to keep a production-like copy out of search engines.
    'indexable' => env('SITE_INDEXABLE'),

    'plans' => [
        [
            'key' => 'trial',
            'name' => 'Free trial',
            'price' => 'Free for 14 days',
            'note' => 'No card. After 14 days the workspace becomes read-only.',
            'available' => true,
            'cta' => 'Start free trial',
            'features' => [
                'Signed webhook intake from any form or tool',
                'Enquiry scoring with rules you can see and change',
                'Routing by region, segment and daily capacity',
                'First-response clock with escalation',
                'Duplicate detection and spam holding',
                'Roles, invitations and an audit log',
                'A built-in CRM: contacts, companies, deals, pipeline and tasks',
                'Rule-based automations that work inside your CRM',
                'Pipeline report with a weighted view of open deals',
            ],
        ],
        [
            'key' => 'paid',
            'name' => 'Paid plans',
            'price' => null,   // set a string such as "$49 / month" when billing exists
            'note' => 'Not open yet. The paid plans are not final, so nothing can be bought today.',
            'available' => false,
            'cta' => 'Tell us what you need',
            'features' => [
                'Everything in the trial, without the 14-day limit',
                'Pricing will be published here before anyone is charged',
                'No card will be taken without your explicit consent',
            ],
        ],
    ],

    // The founding pilot offered to the first customers (the owner's decision of 9 Nov 2026). The price line can be changed with SITE_PILOT_PRICE.
    'pilot' => [
        'enabled' => (bool) env('SITE_PILOT_ENABLED', true),
        'name' => 'Founding pilot',
        'price' => env('SITE_PILOT_PRICE', 'USD 49 a month per workspace'),
        'term' => '60 days',
        'users' => 'Up to 5 people',
        'points' => [
            'We help you set it up',
            'A weekly check-in with us',
            'WhatsApp, SMS and email provider charges are separate',
            'You see the price and the cancellation terms before you pay',
        ],
    ],

    // The founder note on the home page (after pricing). It stays hidden until the owner has read the text and set SITE_FOUNDER_APPROVED=true.
    // 'photo' is a path under public/ to a real photograph of the person named, ideally square, about 400 x 400 px. Never use an AI-generated face.
    // Write only facts that are true. No invented history, credentials or numbers.
    'founder' => [
        'approved' => (bool) env('SITE_FOUNDER_APPROVED', true),   // approved by the owner on 17 Nov 2026; set SITE_FOUNDER_APPROVED=false to hide it
        'name' => 'Hanzalah',
        'role' => 'CTO and co-founder, CoreHives',
        'photo' => env('SITE_FOUNDER_PHOTO', 'images/founder/hanzalah.jpg'),
        'title' => 'Why we are starting with a small pilot',
        'note' => [
            'HizFlow is built by CoreHives. Before a wider launch we are opening a small founding pilot, so we can set each workspace up with you and learn from how your team uses it.',
            'You will see the price and the cancellation terms before you pay. If something does not fit your kind of enquiry, tell us. That is what the pilot is for.',
        ],
    ],

    // Real customers only. Both lists are empty on purpose: the sections appear on the home page by themselves once a real, approved entry is added.
    // Never add a logo or a quote that a real customer has not agreed to in writing, and never write one for them.
    //   customer_logos: ['name' => 'Acme Dental', 'logo' => 'images/customers/acme.svg', 'url' => 'https://acme.example']
    //   testimonials:   ['quote' => '...', 'name' => 'Dr Sara Williams', 'role' => 'Owner', 'business' => 'Acme Dental', 'approved' => true]
    'customer_logos' => [],
    'testimonials' => [],

    // status: available | built | planned
    'integrations' => [
        ['name' => 'Signed webhooks', 'group' => 'Intake', 'status' => 'available', 'note' => 'HMAC-SHA256 signature and timestamp. Works with anything that can send a POST.'],
        ['name' => 'n8n', 'group' => 'Intake', 'status' => 'available', 'note' => 'Example workflows included. Run inside a real n8n (one version, on a desktop machine); not tried on n8n Cloud.'],
        ['name' => 'Zapier and Make', 'group' => 'Intake', 'status' => 'planned', 'note' => 'No dedicated app yet. A webhook step works if it can sign the request.'],
        ['name' => 'HizFlow CRM (built in)', 'group' => 'CRM', 'status' => 'available', 'note' => 'The default destination: enquiries become contacts, companies and deals in your workspace, with a pipeline board, tasks, CSV import and export.'],
        ['name' => 'WhatsApp Business (Cloud API)', 'group' => 'Messaging', 'status' => 'built', 'note' => 'Needs your own Meta business account. Built from Meta\'s documentation and tested with signed fake payloads, not a live number.'],
        ['name' => 'Email notifications', 'group' => 'Messaging', 'status' => 'built', 'note' => 'Verification, password reset and invitations, tested with a fake mailer. Not yet sent through a real mail provider.'],
        ['name' => 'Slack', 'group' => 'Messaging', 'status' => 'built', 'note' => 'A channel message for hot enquiries and missed deadlines, with a "Send a test message" button. Uses a Slack incoming-webhook address; built and tested with a fake Slack, not yet tried on a live workspace.'],
        ['name' => 'Google Sheets', 'group' => 'Data', 'status' => 'planned', 'note' => 'Export.'],
    ],

    'resources' => [
        ['slug' => 'speed-to-lead', 'title' => 'What "speed to lead" means, and how to measure it', 'summary' => 'Why the first response matters, what to count, and a simple way to set a deadline your team can keep.', 'minutes' => 4, 'published' => '2026-10-29', 'modified' => '2026-10-29'],
        ['slug' => 'lead-scoring-basics', 'title' => 'Enquiry scoring without a data science team', 'summary' => 'A short set of rules you can explain to a salesperson, and how to check they work.', 'minutes' => 5, 'published' => '2026-10-29', 'modified' => '2026-10-29'],
        ['slug' => 'signing-webhooks', 'title' => 'Signing webhooks so nobody can fake an enquiry', 'summary' => 'Why a shared secret is not enough, and how a signature plus a timestamp stops replays.', 'minutes' => 4, 'published' => '2026-10-29', 'modified' => '2026-10-29'],
        ['slug' => 'lead-routing-methods', 'title' => 'Round robin, capacity or region: how to route enquiries', 'summary' => 'Three ways to decide who gets a new enquiry, what each one gets wrong, and how to combine them.', 'minutes' => 5, 'published' => '2026-10-29', 'modified' => '2026-10-29'],
        ['slug' => 'pipeline-report-basics', 'title' => 'Reading a pipeline report without fooling yourself', 'summary' => 'What weighted value, win rate and stalled deals can and cannot tell you, especially with few deals.', 'minutes' => 5, 'published' => '2026-10-29', 'modified' => '2026-10-29'],
    ],
];
