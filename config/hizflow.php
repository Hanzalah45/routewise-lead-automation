<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public demo
    |--------------------------------------------------------------------------
    | Hosted showcase switch. On: one-click reviewer-level login (password login off),
    | a daily reset is allowed, and the banner reminds visitors the data is synthetic.
    */
    'public_demo' => (bool) env('HIZFLOW_PUBLIC_DEMO', false),

    /*
    |--------------------------------------------------------------------------
    | Self-service signup
    |--------------------------------------------------------------------------
    | Anyone can create an account and a workspace with a free trial. Off on the public demo (no email is sent there).
    | trial_days is the length of the free trial; it is read when a workspace is created.
    */
    'signup_enabled' => (bool) env('HIZFLOW_SIGNUP_ENABLED', true),
    // Minutes a follow-up may stay open after it falls due before the manager is told (recorded in the outbox).
    'followup_grace_minutes' => (int) env('HIZFLOW_FOLLOWUP_GRACE', 60),
    // Content-Security-Policy: enforce (default), report (browser only reports violations) or off.
    'csp' => env('HIZFLOW_CSP', 'enforce'),

    // Super admins must have two-factor sign-in. Off only on a local or test machine unless set explicitly.
    'superadmin_requires_2fa' => (bool) env('HIZFLOW_SUPERADMIN_2FA', ! in_array(env('APP_ENV'), ['local', 'testing'], true)),
    'meeting_reminder_minutes' => (int) env('HIZFLOW_MEETING_REMINDER', 60),

    /*
    |--------------------------------------------------------------------------
    | Health
    |--------------------------------------------------------------------------
    | GET /api/v1/health answers an uptime monitor when sent `Authorization: Bearer <token>`; with no token (or under 24 characters) the
    | endpoint does not exist. The alert address gets one email an hour at most while `hizflow:health --alert` finds a problem.
    */
    'health' => [
        'token' => env('HIZFLOW_HEALTH_TOKEN'),
        'alert_email' => env('HIZFLOW_ALERT_EMAIL'),
        'min_free_disk_percent' => (int) env('HIZFLOW_MIN_FREE_DISK_PERCENT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    | `php artisan hizflow:backup` writes an encrypted file here. The passphrase is separate from APP_KEY and must be kept elsewhere
    | (a password manager): without it the file cannot be opened. Nothing is copied off the machine automatically.
    */
    'backup' => [
        'passphrase' => env('HIZFLOW_BACKUP_PASSPHRASE'),
        'path' => storage_path('app/backups'),
        'keep' => (int) env('HIZFLOW_BACKUP_KEEP', 14),
    ],

    'trial_days' => (int) env('HIZFLOW_TRIAL_DAYS', 14),
    'demo_workspace_slug' => 'hizflow-demo',
    'demo_login_email' => 'agent@hizflow.test',

    /*
    |--------------------------------------------------------------------------
    | Inbound webhooks
    |--------------------------------------------------------------------------
    | Every request is signed: X-HizFlow-Signature: t=<unix seconds>,v1=<hex hmac-sha256(secret, "<t>.<raw body>")>.
    | Requests older (or newer) than the tolerance are rejected to stop replays.
    */
    'webhook_tolerance_seconds' => (int) env('HIZFLOW_WEBHOOK_TOLERANCE', 300),
    'webhook_rate_limit_per_minute' => 120,
    'max_body_bytes' => 65536,

    /*
    |--------------------------------------------------------------------------
    | CRM sync
    |--------------------------------------------------------------------------
    | The bundled Mock CRM lives in this app under /mock-crm. Point base_url and token at a real CRM adapter
    | to reuse the pipeline. First attempt is inline; retries run from `leads:sync-pending` with backoff.
    */
    'crm' => [
        // native (HizFlow's own CRM, default) | mock (demo sandbox for demos and tests).
        'driver' => env('HIZFLOW_CRM_DRIVER', 'native'),
        'base_url' => env('HIZFLOW_CRM_URL'),   // mock driver only: empty = call the bundled Mock CRM in-process
        'token' => env('HIZFLOW_CRM_TOKEN', 'mock-crm-demo-token'),
        'timeout_seconds' => 8,
        'max_attempts' => 5,
        'backoff_seconds' => [30, 120, 600, 1800],   // wait before attempt 2, 3, 4, 5
    ],

    /*
    |--------------------------------------------------------------------------
    | Speed to lead
    |--------------------------------------------------------------------------
    | Minutes the owner has to make first contact, by tier. A missed deadline reassigns the lead to the next best owner
    | and alerts the manager; if nobody answers by the second deadline the manager is alerted again. These are defaults:
    | an admin can change them on the Response SLA page.
    */
    'sla' => [
        'minutes' => ['hot' => 5, 'warm' => 30, 'cold' => 240],
        'fast_track_minutes' => 5,        // buying intent with high urgency, whatever the tier
        'second_level_minutes' => 15,     // window given to the new owner before the manager is alerted again
        'manager_email' => env('HIZFLOW_MANAGER_EMAIL') ?: 'manager@hizflow.test',
        'business_hours' => ['enabled' => false, 'start' => '09:00', 'end' => '18:00', 'days' => [1, 2, 3, 4, 5], 'timezone' => null],
    ],

    /*
    |--------------------------------------------------------------------------
    | Lead qualification (AI)
    |--------------------------------------------------------------------------
    | demo (default): a rule-based reader, always labelled "not AI". openai / anthropic send the lead's message to that
    | provider and ask for JSON only. The message is treated as untrusted text. A provider failure never blocks a lead.
    | The public demo always uses demo.
    */
    'ai' => [
        'driver' => env('HIZFLOW_AI_DRIVER', 'demo'),
        'timeout_seconds' => 8,
        'openai' => ['key' => env('HIZFLOW_OPENAI_KEY'), 'model' => env('HIZFLOW_OPENAI_MODEL', 'gpt-4o-mini'), 'url' => env('HIZFLOW_OPENAI_URL', 'https://api.openai.com/v1'),
            'transcribe_model' => env('HIZFLOW_OPENAI_TRANSCRIBE_MODEL', 'gpt-4o-mini-transcribe'), 'transcribe_timeout_seconds' => 90],
        'anthropic' => ['key' => env('HIZFLOW_ANTHROPIC_KEY'), 'model' => env('HIZFLOW_ANTHROPIC_MODEL', 'claude-haiku-5-5'), 'url' => env('HIZFLOW_ANTHROPIC_URL', 'https://api.anthropic.com/v1')],
    ],

    /*
    |--------------------------------------------------------------------------
    | Instant reply (WhatsApp)
    |--------------------------------------------------------------------------
    | simulated (default): messages are recorded and shown in the lead's conversation, nothing is sent.
    | cloud: WhatsApp Business Cloud API. Needs a Meta business account, an approved template and a phone number id.
    | Only leads who consented are messaged.
    */
    // Facebook and Instagram Lead Ads: one Meta app for every customer. Falls back to the WhatsApp app's values when it is the same app.
    'meta' => [
        'graph_url' => env('HIZFLOW_META_GRAPH_URL', 'https://graph.facebook.com/v21.0'),
        'app_secret' => env('HIZFLOW_META_APP_SECRET') ?: env('HIZFLOW_WHATSAPP_APP_SECRET'),
        'verify_token' => env('HIZFLOW_META_VERIFY_TOKEN') ?: env('HIZFLOW_WHATSAPP_VERIFY_TOKEN'),
    ],

    'messaging' => [
        'driver' => env('HIZFLOW_MESSAGING_DRIVER', 'simulated'),
        'auto_reply' => true,
        'brand' => 'our sales team',
        'whatsapp' => [
            'api_url' => env('HIZFLOW_WHATSAPP_API_URL', 'https://graph.facebook.com/v21.0'),
            'app_secret' => env('HIZFLOW_WHATSAPP_APP_SECRET'), 'verify_token' => env('HIZFLOW_WHATSAPP_VERIFY_TOKEN'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    | A workspace whose trial or paid period ended stays readable and exportable for `delete_after_days`, then all its data is deleted.
    | The owners are warned `warn_days_before` days ahead. Deleting is OFF until HIZFLOW_AUTO_DELETE=true (the command only reports what it would do).
    */
    'retention' => [
        'auto_delete' => (bool) env('HIZFLOW_AUTO_DELETE', false),
        'delete_after_days' => 30,
        'warn_days_before' => 7,
        // Closed leads: this many days after a lead was closed, its personal data is erased (the row stays, so reports keep their counts). null = keep.
        // Off until HIZFLOW_LEAD_RETENTION_DAYS is set; `privacy:purge-stale-leads --dry-run` shows what would go.
        'lead_days' => env('HIZFLOW_LEAD_RETENTION_DAYS') !== null && env('HIZFLOW_LEAD_RETENTION_DAYS') !== '' ? max(30, (int) env('HIZFLOW_LEAD_RETENTION_DAYS')) : null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scoring
    |--------------------------------------------------------------------------
    | Point values live in the scoring_rules table and are editable in the UI; the lists below are the vocabulary.
    */
    'tiers' => ['hot' => 70, 'warm' => 35],
    'default_country' => 'US',
    'priority_countries' => ['US', 'GB', 'CA', 'AU', 'DE', 'NL', 'SE', 'AE'],
    'seniority_keywords' => ['ceo', 'cto', 'cfo', 'coo', 'chief', 'founder', 'owner', 'president', 'vp', 'vice president', 'head of', 'director'],
    'intent_keywords' => ['pricing', 'price', 'quote', 'demo', 'trial', 'buy', 'purchase', 'proposal', 'contract', 'urgent', 'asap', 'budget',
        // what customers of clinics, salons and trades write when they are ready to act
        'appointment', 'booking', 'book me', 'emergency', 'pain', 'leak', 'repair', 'estimate', 'how much', 'available', 'tonight', 'today', 'tomorrow', 'call me', 'callback'],
    'spam_keywords' => ['viagra', 'casino', 'crypto giveaway', 'seo services', 'backlinks', 'click here', 'loan offer', 'make money fast'],
    'free_email_domains' => ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'mail.com', 'yandex.com'],
    'disposable_email_domains' => ['mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'trashmail.com', 'yopmail.com', 'sharklasers.com'],
];
