<?php

use App\Models\SavedReply;
use App\Models\Workspace;

$admins = 'Owners and admins only.';
$workers = 'Members and above.';
$owner = [
    'name' => 'string', 'email' => 'string', 'regions' => ['string?', 'Two-letter country codes, comma separated. Empty means anywhere.'], 'segments' => ['string?', 'enterprise, smb, or both.'],
    'capacity_per_day' => 'integer', 'crm_owner_id' => 'string?', 'away_until' => ['string?', 'YYYY-MM-DDTHH:MM in the workspace time zone; null brings the person back.'],
    'whatsapp_number' => 'string?', 'whatsapp_allowed' => 'boolean', 'user_id' => ['integer?', 'The login this owner belongs to.'],
];
$responseTime = [
    'minutes_hot' => 'integer', 'minutes_warm' => 'integer', 'minutes_cold' => 'integer', 'fast_track_minutes' => 'integer', 'second_level_minutes' => 'integer', 'manager_email' => 'string',
    'hours_enabled' => 'boolean', 'hours_start' => ['string', 'HH:MM'], 'hours_end' => ['string', 'HH:MM'], 'hours_days' => ['array:integer', '1 is Monday, 7 is Sunday.'], 'hours_timezone' => 'string',
    'closed_dates' => ['string?', 'YYYY-MM-DD dates, one per line.'], 'auto_reply' => 'boolean', 'brand' => 'string',
];
$reply = ['title' => 'string', 'channel' => ['string', null, array_keys(SavedReply::CHANNELS)], 'subject' => 'string?', 'body' => 'string'];
$source = [
    'id' => 'integer', 'name' => 'string', 'slug' => 'string', 'active' => 'boolean', 'form_enabled' => 'boolean', 'endpoint' => 'string', 'leads' => 'integer',
    'health' => 'string', 'health_text' => 'string', 'last_used_at' => 'datetime?',
];
$invitation = ['id' => 'integer', 'email' => 'string', 'role' => 'string', 'status' => ['string', null, ['pending', 'accepted', 'revoked', 'expired']], 'invited_by' => 'string?', 'expires_at' => 'datetime', 'created_at' => 'datetime'];
$block = ['id' => 'integer', 'kind' => ['string', null, ['email', 'phone']], 'value' => 'string', 'reason' => 'string?', 'added_by' => 'string?', 'created_at' => 'datetime?'];
$days = [7, 14, 30, 90];

return [
    'tags' => [
        'Owners' => 'The people new leads are given to.',
        'Sources' => 'Where leads come from.',
        'Scoring' => 'The rules that score a lead.',
        'Settings' => 'Response times, saved replies, do-not-contact and booking.',
        'Team' => 'Who can sign in, the audit log and the plan.',
        'Reports' => 'The numbers behind the report screens. Money is in minor units (cents) per currency.',
    ],
    'schemas' => [
        'Owner' => ['id' => 'integer', 'name' => 'string', 'email' => 'string', 'active' => 'boolean', 'away_until' => 'datetime?', 'regions' => 'array:string', 'segments' => 'array:string', 'capacity_per_day' => 'integer', 'has_login' => 'boolean',
            'user_id' => ['integer?', 'This and the next three are for owners and admins only.'], 'crm_owner_id' => 'string?', 'whatsapp_number' => 'string?', 'whatsapp_allowed' => 'boolean'],
        'Source' => $source,
        'SourceWithSecret' => $source + ['secret' => ['string', 'The signing secret. Shown only in this answer.']],
        'ScoringRule' => ['id' => 'integer', 'key' => 'string', 'label' => 'string', 'description' => 'string?', 'points' => 'integer', 'active' => 'boolean'],
        'ResponseTime' => $responseTime,
        'SavedReply' => ['id' => 'integer'] + $reply + ['created_by' => 'string?'],
        'ContactBlock' => $block,
        'ContactBlockAdded' => $block + ['leads_marked' => 'integer'],
        'Member' => ['id' => 'integer', 'name' => 'string', 'email' => 'string', 'role' => ['string', null, Workspace::ROLES], 'role_label' => 'string', 'custom_role_id' => 'integer?', 'joined_at' => 'datetime?'],
        'Invitation' => $invitation,
        'InvitationSent' => $invitation + ['email_sent' => ['boolean', 'False when this server cannot send email.']],
        'AuditEntry' => ['at' => 'datetime', 'who' => 'string', 'action' => 'string', 'label' => 'string', 'detail' => 'object', 'ip' => 'string?'],
        'PlanUsage' => ['key' => 'string', 'label' => 'string', 'usage' => 'integer', 'limit' => ['integer?', 'null means no limit.'], 'percent' => 'integer?'],
        'Plan' => ['key' => 'string', 'name' => 'string', 'read_only' => 'boolean', 'trial_ends_at' => 'datetime?', 'trial_days_left' => 'integer?', 'features' => 'object', 'usage' => 'array:PlanUsage'],
        'BookingSettings' => ['enabled' => 'boolean', 'url' => 'string', 'title' => 'string', 'intro' => 'string', 'where' => 'string', 'minutes' => 'integer', 'notice_hours' => 'integer', 'days_ahead' => 'integer', 'capacity' => 'integer', 'hours' => ['object', 'Day to [open, close], or null when closed.']],
    ],
    'paths' => [
        '/owners' => [
            'get' => ['tag' => 'Owners', 'summary' => 'List lead owners', 'returns' => 'list:Owner'],
            'post' => ['tag' => 'Owners', 'summary' => 'Add a lead owner', 'description' => $admins, 'returns' => 'created:Owner', 'required' => ['name', 'email', 'capacity_per_day'], 'body' => $owner],
        ],
        '/owners/{owner}' => [
            'get' => ['tag' => 'Owners', 'summary' => 'One lead owner', 'returns' => 'Owner'],
            'put' => ['tag' => 'Owners', 'summary' => 'Change a lead owner', 'description' => $admins.' Only the fields sent change.', 'returns' => 'Owner', 'body' => $owner + ['active' => ['boolean', 'False pauses the person.']]],
        ],
        '/sources' => [
            'get' => ['tag' => 'Sources', 'summary' => 'List lead sources', 'returns' => 'list:Source'],
            'post' => ['tag' => 'Sources', 'summary' => 'Create a source', 'description' => $admins.' The signing secret is in this answer only.', 'returns' => 'created:SourceWithSecret', 'required' => ['name'], 'body' => ['name' => 'string']],
        ],
        '/sources/{source}/pause' => ['post' => ['tag' => 'Sources', 'summary' => 'Pause: new leads are refused', 'description' => $admins, 'returns' => 'Source']],
        '/sources/{source}/resume' => ['post' => ['tag' => 'Sources', 'summary' => 'Accept leads again', 'description' => $admins, 'returns' => 'Source']],
        '/sources/{source}/rotate' => ['post' => ['tag' => 'Sources', 'summary' => 'Make a new signing secret', 'description' => $admins.' The old secret stops working at once.', 'returns' => 'SourceWithSecret']],
        '/scoring/rules' => [
            'get' => ['tag' => 'Scoring', 'summary' => 'List scoring rules', 'returns' => 'all:ScoringRule'],
            'put' => ['tag' => 'Scoring', 'summary' => 'Change points or switch rules on and off', 'description' => $admins.' Each item is {"id", "points"?, "active"?}; points from -100 to 100.', 'returns' => 'all:ScoringRule', 'required' => ['rules'], 'body' => ['rules' => 'array:object']],
        ],
        '/scoring/simulate' => ['post' => ['tag' => 'Scoring', 'summary' => 'Try a lead: score it without saving', 'description' => 'Needs a token that may write, like every POST.', 'returns' => 'object', 'body' => [
            'name' => 'string', 'email' => 'string', 'phone' => 'string', 'company' => 'string', 'job_title' => 'string', 'country' => 'string', 'message' => 'string']]],
        '/settings/response-time' => [
            'get' => ['tag' => 'Settings', 'summary' => 'Response time settings', 'returns' => 'ResponseTime'],
            'put' => ['tag' => 'Settings', 'summary' => 'Change response time settings', 'description' => $admins.' Only the fields sent change.', 'returns' => 'ResponseTime', 'body' => $responseTime],
        ],
        '/saved-replies' => [
            'get' => ['tag' => 'Settings', 'summary' => 'List saved replies', 'description' => $workers, 'returns' => 'list:SavedReply'],
            'post' => ['tag' => 'Settings', 'summary' => 'Add a saved reply', 'description' => $workers, 'returns' => 'created:SavedReply', 'required' => ['title', 'channel', 'body'], 'body' => $reply],
        ],
        '/saved-replies/{savedReply}' => [
            'put' => ['tag' => 'Settings', 'summary' => 'Change a saved reply', 'description' => $workers.' Only the fields sent change.', 'returns' => 'SavedReply', 'body' => $reply],
            'delete' => ['tag' => 'Settings', 'summary' => 'Delete a saved reply', 'description' => $workers],
        ],
        '/do-not-contact' => [
            'get' => ['tag' => 'Settings', 'summary' => 'The do-not-contact list, newest first', 'description' => $workers, 'returns' => 'list:ContactBlock'],
            'post' => ['tag' => 'Settings', 'summary' => 'Add an email address or phone number', 'description' => $workers.' Answers 200 instead of 201 when it was on the list already.', 'returns' => 'created:ContactBlockAdded', 'required' => ['value'], 'body' => ['value' => 'string', 'reason' => 'string']],
        ],
        '/do-not-contact/{block}' => ['delete' => ['tag' => 'Settings', 'summary' => 'Remove from the list', 'description' => $workers]],
        '/settings/booking' => ['get' => ['tag' => 'Settings', 'summary' => 'Booking page settings', 'description' => $admins, 'returns' => 'BookingSettings']],
        '/team/members' => ['get' => ['tag' => 'Team', 'summary' => 'People with access, highest role first', 'description' => $admins, 'returns' => 'all:Member']],
        '/team/members/{member}' => [
            'put' => ['tag' => 'Team', 'summary' => 'Change a role', 'description' => $admins.' Never above your own role.', 'returns' => 'Member', 'required' => ['role'], 'body' => ['role' => ['string', 'A built-in role, or "custom:ID".']]],
            'delete' => ['tag' => 'Team', 'summary' => 'Remove a person', 'description' => $admins],
        ],
        '/team/invitations' => [
            'get' => ['tag' => 'Team', 'summary' => 'The 30 latest invitations', 'description' => $admins, 'returns' => 'all:Invitation'],
            'post' => ['tag' => 'Team', 'summary' => 'Invite a person by email', 'description' => $admins.' The invitation link is only ever emailed.', 'returns' => 'created:InvitationSent', 'required' => ['email', 'role'], 'body' => ['email' => 'string', 'role' => ['string', null, Workspace::ROLES]]],
        ],
        '/team/invitations/{invitation}' => ['delete' => ['tag' => 'Team', 'summary' => 'Revoke an invitation', 'description' => $admins]],
        '/audit-log' => ['get' => ['tag' => 'Team', 'summary' => 'Who did what, newest first', 'description' => $admins, 'returns' => 'list:AuditEntry', 'query' => ['area' => ['string', 'Action prefix, e.g. auth, member, lead, source.']]]],
        '/plan' => ['get' => ['tag' => 'Team', 'summary' => 'Plan, features and usage', 'description' => $admins, 'returns' => 'Plan']],
        '/reports/dashboard' => ['get' => ['tag' => 'Reports', 'summary' => 'Dashboard numbers for the last 14 days', 'returns' => 'object']],
        '/reports/sources' => ['get' => ['tag' => 'Reports', 'summary' => 'Results and response time per source', 'returns' => 'object', 'query' => ['days' => ['integer', '14 when not given.', $days]]]],
        '/reports/pipeline' => ['get' => ['tag' => 'Reports', 'summary' => 'Sales pipeline report', 'returns' => 'object', 'query' => ['days' => ['integer', '90 when not given.', [30, 90, 365]]]]],
        '/reports/calls' => ['get' => ['tag' => 'Reports', 'summary' => 'Call activity per owner', 'description' => 'For people who may review calls.', 'returns' => 'object', 'query' => ['days' => ['integer', '30 when not given.', $days]]]],
    ],
];
