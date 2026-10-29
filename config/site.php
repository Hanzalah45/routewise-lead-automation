<?php

/*
 * Content and facts shown on the public marketing website. Nothing here may claim more than the product does:
 * statuses are "available", "built" (written and tested against faked responses, not yet run on a live account) or "planned".
 */
return [
    'company' => env('SITE_COMPANY', 'CoreHives'),

    // Where contact and demo requests are emailed. Requests are always stored; leave empty to only store them.
    'contact_email' => env('SITE_CONTACT_EMAIL'),

    'legal_updated' => '2026-10-29',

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
                'Lead scoring with rules you can see and change',
                'Routing by region, segment and daily capacity',
                'First-response clock with escalation',
                'Duplicate detection and spam holding',
                'Roles, invitations and an audit log',
                'Mock CRM included; connect your own CRM with its API key',
            ],
        ],
        [
            'key' => 'paid',
            'name' => 'Paid plans',
            'price' => null,   // set a string such as "$49 / month" when billing exists
            'note' => 'Not open yet. Billing is not built, so nothing can be bought today.',
            'available' => false,
            'cta' => 'Tell us what you need',
            'features' => [
                'Everything in the trial, without the 14-day limit',
                'Pricing will be published here before anyone is charged',
                'No card will be taken without your explicit consent',
            ],
        ],
    ],

    // status: available | built | planned
    'integrations' => [
        ['name' => 'Signed webhooks', 'group' => 'Intake', 'status' => 'available', 'note' => 'HMAC-SHA256 signature and timestamp. Works with anything that can send a POST.'],
        ['name' => 'n8n', 'group' => 'Intake', 'status' => 'available', 'note' => 'Example workflows included; run end to end against a real n8n instance.'],
        ['name' => 'Zapier and Make', 'group' => 'Intake', 'status' => 'planned', 'note' => 'No dedicated app yet. A webhook step works if it can sign the request.'],
        ['name' => 'Mock CRM', 'group' => 'CRM', 'status' => 'available', 'note' => 'A bundled sandbox CRM so you can try everything without an account elsewhere.'],
        ['name' => 'HubSpot', 'group' => 'CRM', 'status' => 'built', 'note' => 'Adapter written to the public API and tested with faked responses. Not yet run against a live HubSpot account.'],
        ['name' => 'Pipedrive', 'group' => 'CRM', 'status' => 'built', 'note' => 'Same status as HubSpot: written and tested with faked responses.'],
        ['name' => 'Zoho CRM', 'group' => 'CRM', 'status' => 'built', 'note' => 'Same status as HubSpot: written and tested with faked responses.'],
        ['name' => 'WhatsApp Business (Cloud API)', 'group' => 'Messaging', 'status' => 'built', 'note' => 'Needs your own Meta business account. Built from Meta\'s documentation and tested with signed fake payloads, not a live number.'],
        ['name' => 'Email notifications', 'group' => 'Messaging', 'status' => 'available', 'note' => 'Verification, password reset and invitations.'],
        ['name' => 'Slack', 'group' => 'Messaging', 'status' => 'planned', 'note' => 'Alerts for breached response deadlines.'],
        ['name' => 'Google Sheets', 'group' => 'Data', 'status' => 'planned', 'note' => 'Export.'],
    ],

    'resources' => [
        ['slug' => 'speed-to-lead', 'title' => 'What "speed to lead" means, and how to measure it', 'summary' => 'Why the first response matters, what to count, and a simple way to set a deadline your team can keep.', 'minutes' => 4],
        ['slug' => 'lead-scoring-basics', 'title' => 'Lead scoring without a data science team', 'summary' => 'A short set of rules you can explain to a salesperson, and how to check they work.', 'minutes' => 5],
        ['slug' => 'signing-webhooks', 'title' => 'Signing webhooks so nobody can fake a lead', 'summary' => 'Why a shared secret is not enough, and how a signature plus a timestamp stops replays.', 'minutes' => 4],
    ],
];
