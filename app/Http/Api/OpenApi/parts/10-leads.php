<?php

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;

$lead = 'Lead';

return [
    'tags' => [
        'Account' => 'Check a token.',
        'Leads' => 'Enquiries, from arrival to closed.',
        'Follow-ups' => 'Planned next steps.',
        'Meetings' => 'Meetings with leads.',
    ],
    'schemas' => [
        'Ref' => ['id' => 'integer', 'name' => 'string'],
        'Lead' => [
            'id' => 'string', 'first_name' => 'string?', 'last_name' => 'string?', 'name' => 'string', 'email' => 'string?', 'phone' => 'string?', 'company' => 'string?', 'job_title' => 'string?', 'country' => 'string?', 'message' => 'string?',
            'status' => ['string', null, ['received', 'held', 'duplicate', 'spam', 'routed', 'synced', 'retrying', 'dead']], 'score' => 'integer?', 'tier' => 'string?', 'temperature' => 'string?',
            'source' => 'Ref', 'owner' => 'Ref', 'tags' => 'array:string', 'sla_status' => 'string', 'fast_track' => 'boolean',
            'received_at' => 'datetime?', 'first_response_due_at' => 'datetime?', 'first_response_at' => 'datetime?', 'closed_at' => 'datetime?', 'closed_reason' => 'string?',
        ],
        'Event' => ['type' => 'string', 'message' => 'string', 'at' => 'datetime'],
        'Message' => ['id' => 'integer', 'channel' => 'string', 'direction' => 'string', 'status' => 'string', 'subject' => 'string?', 'body' => 'string', 'at' => 'datetime'],
        'FollowUp' => ['id' => 'string', 'lead_id' => 'string', 'kind' => 'string', 'status' => 'string', 'note' => 'string?', 'outcome' => 'string?', 'due_at' => 'datetime', 'completed_at' => 'datetime?'],
        'Meeting' => ['id' => 'string', 'lead_id' => 'string', 'title' => 'string', 'status' => 'string', 'location' => 'string?', 'starts_at' => 'datetime', 'ends_at' => 'datetime?'],
    ],
    'paths' => [
        '/me' => ['get' => ['tag' => 'Account', 'summary' => 'Who this token is', 'returns' => 'object']],
        '/leads' => [
            'get' => ['tag' => 'Leads', 'summary' => 'List leads', 'returns' => "list:$lead", 'query' => [
                'status' => ['string', 'A status, or "attention".'], 'tier' => ['string', null, ['hot', 'warm', 'cold', 'spam']], 'temperature' => ['string', null, Lead::TEMPERATURES],
                'owner' => ['string', 'Owner id, or "none".'], 'source' => ['integer', 'Source id.'], 'sla' => ['string', null, ['breached', 'open', 'fast']],
                'q' => ['string', 'Name, email or company.'], 'tag' => 'string', 'from' => ['date', 'Received on or after (workspace day).'], 'to' => ['date', 'Received on or before.'],
            ]],
            'post' => ['tag' => 'Leads', 'summary' => 'Add a lead', 'description' => 'Goes through the same checks, scoring, routing and reply clock as any other enquiry. No automatic first message is sent.', 'returns' => "created:$lead", 'required' => ['name'], 'body' => [
                'name' => 'string', 'email' => ['string', 'Email or phone is required.'], 'phone' => 'string', 'company' => 'string', 'job_title' => 'string', 'country' => ['string', 'Two-letter code, e.g. GB.'],
                'message' => 'string', 'consent' => 'boolean', 'owner_id' => 'integer', 'temperature' => ['string', null, Lead::TEMPERATURES], 'temperature_reason' => 'string',
            ]],
        ],
        '/leads/{lead}' => ['get' => ['tag' => 'Leads', 'summary' => 'One lead', 'returns' => $lead]],
        '/leads/{lead}/events' => ['get' => ['tag' => 'Leads', 'summary' => 'Activity history, newest first', 'returns' => 'list:Event']],
        '/leads/{lead}/messages' => ['get' => ['tag' => 'Leads', 'summary' => 'Messages, newest first', 'returns' => 'list:Message']],
        '/leads/{lead}/assign' => ['post' => ['tag' => 'Leads', 'summary' => 'Give a lead to an owner (or null)', 'returns' => $lead, 'required' => ['owner_id'], 'body' => ['owner_id' => 'integer?', 'reason' => 'string']]],
        '/leads/{lead}/temperature' => ['post' => ['tag' => 'Leads', 'summary' => 'Set or clear hot / warm / cold by hand', 'returns' => $lead, 'required' => ['temperature'], 'body' => ['temperature' => ['string?', null, Lead::TEMPERATURES], 'reason' => 'string']]],
        '/leads/{lead}/contacted' => ['post' => ['tag' => 'Leads', 'summary' => 'Record the first real contact (stops the clock)', 'returns' => $lead, 'required' => ['channel'], 'body' => ['channel' => ['string', null, ['call', 'whatsapp', 'email', 'meeting']], 'note' => 'string']]],
        '/leads/{lead}/notes' => ['post' => ['tag' => 'Leads', 'summary' => 'Add a note', 'returns' => 'created:Event', 'required' => ['body'], 'body' => ['body' => 'string']]],
        '/leads/{lead}/close' => ['post' => ['tag' => 'Leads', 'summary' => 'Close a lead', 'returns' => $lead, 'required' => ['reason'], 'body' => ['reason' => ['string', null, array_keys(Lead::CLOSE_REASONS)], 'note' => 'string']]],
        '/leads/{lead}/reopen' => ['post' => ['tag' => 'Leads', 'summary' => 'Reopen a closed lead', 'returns' => $lead]],
        '/leads/{lead}/spam' => ['post' => ['tag' => 'Leads', 'summary' => 'Mark as spam', 'returns' => $lead]],
        '/leads/{lead}/rescore' => ['post' => ['tag' => 'Leads', 'summary' => 'Score again with the current rules', 'returns' => $lead]],
        '/leads/{lead}/email' => ['post' => ['tag' => 'Leads', 'summary' => 'Email the lead', 'description' => 'The answer says what really happened (sent, recorded, failed).', 'returns' => 'created:Message', 'required' => ['subject', 'body'], 'body' => ['subject' => 'string', 'body' => 'string']]],
        '/leads/{lead}/whatsapp' => ['post' => ['tag' => 'Leads', 'summary' => 'Send a WhatsApp message to the lead', 'returns' => 'created:Message', 'required' => ['body'], 'body' => ['body' => 'string']]],
        '/follow-ups' => ['get' => ['tag' => 'Follow-ups', 'summary' => 'List follow-ups, soonest first', 'returns' => 'list:FollowUp', 'query' => ['status' => ['string', null, ['open', 'done', 'cancelled']]]]],
        '/leads/{lead}/follow-ups' => ['post' => ['tag' => 'Follow-ups', 'summary' => 'Plan a follow-up', 'returns' => 'created:FollowUp', 'required' => ['kind', 'due_at'], 'body' => ['kind' => ['string', null, array_keys(FollowUp::KINDS)], 'due_at' => 'datetime', 'note' => 'string']]],
        '/follow-ups/{followUp}/complete' => ['post' => ['tag' => 'Follow-ups', 'summary' => 'Mark done', 'returns' => 'FollowUp', 'body' => ['outcome' => 'string']]],
        '/follow-ups/{followUp}/cancel' => ['post' => ['tag' => 'Follow-ups', 'summary' => 'Cancel', 'returns' => 'FollowUp', 'body' => ['reason' => 'string']]],
        '/meetings' => ['get' => ['tag' => 'Meetings', 'summary' => 'List meetings, latest first', 'returns' => 'list:Meeting', 'query' => ['status' => ['string', null, array_keys(Meeting::STATUSES)]]]],
        '/leads/{lead}/meetings' => ['post' => ['tag' => 'Meetings', 'summary' => 'Plan a meeting', 'returns' => 'created:Meeting', 'required' => ['title', 'starts_at', 'minutes'], 'body' => [
            'title' => 'string', 'starts_at' => 'datetime', 'minutes' => ['integer', null, Meeting::MINUTES], 'location' => 'string', 'notes' => 'string', 'allow_overlap' => 'boolean']]],
        '/meetings/{meeting}/cancel' => ['post' => ['tag' => 'Meetings', 'summary' => 'Cancel a meeting', 'returns' => 'Meeting', 'body' => ['reason' => 'string']]],
    ],
];
