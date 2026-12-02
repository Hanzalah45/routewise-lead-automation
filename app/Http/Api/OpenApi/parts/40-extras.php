<?php

use App\Models\Automation;
use App\Models\CallRecord;
use App\Models\CustomField;
use App\Models\CustomRole;

$admins = 'Owners and admins only.';
$workers = 'Members and above.';
$automation = [
    'name' => 'string', 'trigger' => ['string', null, array_keys(Automation::TRIGGERS)], 'enabled' => 'boolean',
    'conditions' => ['array:object', 'Up to '.Automation::MAX_CONDITIONS.' of {"field", "op": eq|neq|gte|lte, "value" (a string)}. All must hold.'],
    'actions' => ['array:object', 'One to '.Automation::MAX_ACTIONS.' of {"type": '.implode('|', array_keys(Automation::ACTIONS)).', "body"?, "due_in_hours"?, "owner_id"?, "stage_id"?}.'],
];
$role = [
    'name' => 'string', 'base_role' => ['string', null, array_keys(CustomRole::BASES)], 'scope' => ['string', 'Which leads the role can read.', array_keys(CustomRole::SCOPES)],
    'can_export' => 'boolean', 'can_review' => 'boolean', 'can_delete' => 'boolean', 'can_reassign' => 'boolean',
];
$options = ['array:string', 'For a "choice" field: at least two options.'];

return [
    'tags' => [
        'Automations' => 'When something happens, do something inside the CRM.',
        'Tags' => 'Short labels, and putting them on leads.',
        'Custom fields' => 'The workspace\'s own fields.',
        'Teams' => 'Groups of lead owners.',
        'Pipelines' => 'The pipelines deals move through, and their stages.',
        'Calls' => 'Calls reported by the phone provider.',
        'Inbox' => 'Conversations and mentions.',
        'Search' => 'One search for everything.',
        'Roles' => 'The workspace\'s own roles.',
    ],
    'schemas' => [
        'Automation' => ['id' => 'integer'] + $automation + ['summary' => 'string', 'created_at' => 'datetime', 'updated_at' => 'datetime'],
        'AutomationRun' => ['id' => 'integer', 'automation_id' => 'integer', 'automation' => 'string?', 'subject' => 'string', 'status' => ['string', null, ['ok', 'failed', 'skipped']], 'message' => 'string?', 'at' => 'datetime'],
        'Tag' => ['id' => 'integer', 'name' => 'string', 'leads' => 'integer', 'contacts' => 'integer', 'companies' => 'integer', 'deals' => 'integer'],
        'CustomFieldDefinition' => ['id' => 'integer', 'name' => 'string', 'kind' => ['string', null, array_keys(CustomField::KINDS)], 'options' => 'array:string', 'position' => 'integer'],
        'Team' => ['id' => 'string', 'name' => 'string', 'owners' => 'array:Ref'],
        'Call' => [
            'id' => 'string', 'lead_id' => 'string?', 'lead_name' => 'string?', 'direction' => ['string', null, ['inbound', 'outbound', 'unknown']], 'status' => ['string', null, array_keys(CallRecord::STATUSES)],
            'from_number' => 'string?', 'to_number' => 'string?', 'started_at' => 'datetime?', 'answered_at' => 'datetime?', 'ended_at' => 'datetime?', 'talk_seconds' => 'integer?',
            'outcome' => 'string?', 'outcome_note' => 'string?', 'outcome_at' => 'datetime?', 'review_status' => 'string', 'has_recording' => 'boolean',
        ],
        'InboxThread' => ['lead_id' => 'string', 'lead_name' => 'string', 'owner' => 'Ref', 'last_message' => 'Message'],
        'SearchContact' => ['id' => 'string', 'name' => 'string', 'email' => 'string?', 'job_title' => 'string?'],
        'SearchCompany' => ['id' => 'string', 'name' => 'string', 'domain' => 'string?'],
        'SearchDeal' => ['id' => 'string', 'name' => 'string', 'status' => 'string', 'amount' => 'string?', 'currency' => 'string'],
        'SearchTag' => ['id' => 'integer', 'name' => 'string', 'leads' => 'integer'],
        'SearchResults' => [
            'query' => 'string', 'totals' => ['object', 'How many match in each kind; each list holds the first 8.'],
            'leads' => 'array:Lead', 'contacts' => 'array:SearchContact', 'companies' => 'array:SearchCompany', 'deals' => 'array:SearchDeal', 'tags' => 'array:SearchTag',
        ],
        'Mention' => ['id' => 'integer', 'lead_id' => 'string?', 'lead_name' => 'string?', 'from' => 'string', 'excerpt' => 'string', 'at' => 'datetime', 'read_at' => 'datetime?'],
        'CustomRole' => ['id' => 'integer'] + $role + ['people' => 'integer'],
        'ReviewSettings' => ['link' => 'string?', 'message' => 'string', 'is_default_message' => 'boolean', 'placeholders' => ['object', 'Names that may appear in curly brackets.']],
        'LeadFile' => ['id' => 'string', 'name' => 'string', 'size' => ['integer', 'Bytes.'], 'uploaded_by' => 'string?', 'created_at' => 'datetime'],
    ],
    'paths' => [
        '/search' => ['get' => ['tag' => 'Search', 'summary' => 'Search leads, contacts, companies, deals and tags', 'returns' => 'SearchResults', 'query' => ['q' => ['string', 'At least 2 characters. Six or more digits are read as a phone number.']]]],
        '/inbox/conversations' => ['get' => ['tag' => 'Inbox', 'summary' => 'Conversations waiting for a reply, newest first', 'description' => 'Always 30 a page.', 'returns' => 'list:InboxThread', 'query' => [
            'tab' => ['string', '"reply" when not given.', ['reply', 'all']], 'page' => ['integer', 'Page number, from 1.'], 'per_page' => ['integer', 'Ignored: always 30.'],
        ]]],
        '/mentions' => ['get' => ['tag' => 'Inbox', 'summary' => 'Your mentions, newest first', 'returns' => 'list:Mention']],
        '/mentions/read-all' => ['post' => ['tag' => 'Inbox', 'summary' => 'Mark all your mentions as read']],
        '/leads/{lead}/files' => ['get' => ['tag' => 'Leads', 'summary' => 'Names of the files on a lead', 'description' => 'Files cannot be downloaded or uploaded through the API.', 'returns' => 'all:LeadFile']],
        '/automations' => [
            'get' => ['tag' => 'Automations', 'summary' => 'List automations', 'returns' => 'list:Automation'],
            'post' => ['tag' => 'Automations', 'summary' => 'Create an automation', 'description' => $admins.' On unless "enabled" is false.', 'returns' => 'created:Automation', 'required' => ['name', 'trigger', 'actions'], 'body' => $automation],
        ],
        '/automations/{automation}' => [
            'get' => ['tag' => 'Automations', 'summary' => 'One automation', 'returns' => 'Automation'],
            'put' => ['tag' => 'Automations', 'summary' => 'Change an automation', 'description' => $admins.' Only the fields sent change.', 'returns' => 'Automation', 'body' => $automation],
            'delete' => ['tag' => 'Automations', 'summary' => 'Delete an automation and its run history', 'description' => $admins],
        ],
        '/automations/{automation}/on' => ['post' => ['tag' => 'Automations', 'summary' => 'Turn on', 'description' => $admins, 'returns' => 'Automation']],
        '/automations/{automation}/off' => ['post' => ['tag' => 'Automations', 'summary' => 'Turn off', 'description' => $admins, 'returns' => 'Automation']],
        '/automations/{automation}/runs' => ['get' => ['tag' => 'Automations', 'summary' => 'Run history of one automation, newest first', 'returns' => 'list:AutomationRun']],
        '/automation-runs' => ['get' => ['tag' => 'Automations', 'summary' => 'Run history of all automations, newest first', 'returns' => 'list:AutomationRun']],
        '/calls' => ['get' => ['tag' => 'Calls', 'summary' => 'List calls, newest first', 'returns' => 'list:Call', 'query' => [
            'tab' => ['string', '"unmatched" is for people who may review calls.', ['all', 'unmatched', 'unreviewed']], 'lead' => ['string', 'A lead id.'],
        ]]],
        '/calls/{call}' => ['get' => ['tag' => 'Calls', 'summary' => 'One call', 'returns' => 'Call']],
        '/calls/{call}/outcome' => ['post' => ['tag' => 'Calls', 'summary' => 'Record what happened on a finished call', 'description' => $workers.' "callback" also plans a follow-up.', 'returns' => 'Call', 'required' => ['outcome'], 'body' => [
            'outcome' => ['string', null, array_keys(CallRecord::OUTCOMES)], 'note' => 'string', 'callback_at' => ['datetime', 'Needed for "callback". Without a zone it is read as the workspace\'s own time.'],
        ]]],
        '/calls/{call}/attach' => ['post' => ['tag' => 'Calls', 'summary' => 'Attach a call to a lead', 'description' => 'For people who may review calls.', 'returns' => 'Call', 'required' => ['lead_id'], 'body' => ['lead_id' => 'string']]],
        '/tags' => ['get' => ['tag' => 'Tags', 'summary' => 'List tags with how many records carry each', 'description' => $workers, 'returns' => 'list:Tag']],
        '/tags/{tag}' => [
            'put' => ['tag' => 'Tags', 'summary' => 'Rename a tag everywhere', 'description' => $workers, 'returns' => 'Tag', 'required' => ['name'], 'body' => ['name' => 'string']],
            'delete' => ['tag' => 'Tags', 'summary' => 'Delete a tag', 'description' => $workers.' The records stay, without it.'],
        ],
        '/leads/{lead}/tags' => ['post' => ['tag' => 'Tags', 'summary' => 'Add a tag to a lead', 'description' => $workers.' A new tag name is created.', 'returns' => 'Lead', 'required' => ['name'], 'body' => ['name' => 'string']]],
        '/leads/{lead}/tags/{tag}' => ['delete' => ['tag' => 'Tags', 'summary' => 'Remove a tag from a lead', 'description' => $workers.' The tag id is in /tags.', 'returns' => 'Lead']],
        '/custom-fields' => [
            'get' => ['tag' => 'Custom fields', 'summary' => 'List the fields', 'description' => $admins, 'returns' => 'all:CustomFieldDefinition'],
            'post' => ['tag' => 'Custom fields', 'summary' => 'Add a field', 'description' => $admins, 'returns' => 'created:CustomFieldDefinition', 'required' => ['name', 'kind'], 'body' => [
                'name' => 'string', 'kind' => ['string', null, array_keys(CustomField::KINDS)], 'options' => $options,
            ]],
        ],
        '/custom-fields/{customField}' => [
            'put' => ['tag' => 'Custom fields', 'summary' => 'Change a field', 'description' => $admins.' Only the fields sent change; the kind never does.', 'returns' => 'CustomFieldDefinition', 'body' => ['name' => 'string', 'options' => $options]],
            'delete' => ['tag' => 'Custom fields', 'summary' => 'Delete a field and clear it from every record', 'description' => $admins],
        ],
        '/teams' => [
            'get' => ['tag' => 'Teams', 'summary' => 'List teams and their owners', 'description' => $admins, 'returns' => 'list:Team'],
            'post' => ['tag' => 'Teams', 'summary' => 'Create a team', 'description' => $admins, 'returns' => 'created:Team', 'required' => ['name'], 'body' => ['name' => 'string']],
        ],
        '/teams/{team}' => [
            'put' => ['tag' => 'Teams', 'summary' => 'Rename a team', 'description' => $admins, 'returns' => 'Team', 'required' => ['name'], 'body' => ['name' => 'string']],
            'delete' => ['tag' => 'Teams', 'summary' => 'Delete a team', 'description' => $admins.' Its owners are then in no team.'],
        ],
        '/owners/{owner}/team' => ['put' => ['tag' => 'Teams', 'summary' => 'Put a lead owner in a team', 'description' => $admins, 'required' => ['team'], 'body' => ['team' => ['string?', 'A team id; null takes the owner out.']]]],
        '/pipelines' => ['post' => ['tag' => 'Pipelines', 'summary' => 'Add a pipeline with the usual stages', 'description' => $admins, 'returns' => 'created:Pipeline', 'required' => ['name'], 'body' => ['name' => 'string']]],
        '/pipelines/{pipeline}' => [
            'put' => ['tag' => 'Pipelines', 'summary' => 'Rename a pipeline', 'description' => $admins, 'returns' => 'Pipeline', 'required' => ['name'], 'body' => ['name' => 'string']],
            'delete' => ['tag' => 'Pipelines', 'summary' => 'Delete an empty pipeline', 'description' => $admins.' Not the default one.'],
        ],
        '/pipelines/{pipeline}/stages' => ['post' => ['tag' => 'Pipelines', 'summary' => 'Add an open stage before Won', 'description' => $admins, 'returns' => 'created:PipelineStage', 'required' => ['name', 'probability'], 'body' => ['name' => 'string', 'probability' => ['integer', '0 to 100.']]]],
        '/pipelines/{pipeline}/stages/{stage}' => [
            'put' => ['tag' => 'Pipelines', 'summary' => 'Change a stage', 'description' => $admins.' Only the fields sent change. Won and Lost keep their probability.', 'returns' => 'PipelineStage', 'body' => ['name' => 'string', 'probability' => 'integer']],
            'delete' => ['tag' => 'Pipelines', 'summary' => 'Delete an empty open stage', 'description' => $admins],
        ],
        '/pipelines/{pipeline}/stages/{stage}/move' => ['post' => ['tag' => 'Pipelines', 'summary' => 'Move an open stage up or down', 'description' => $admins, 'returns' => 'Pipeline', 'required' => ['direction'], 'body' => ['direction' => ['string', null, ['up', 'down']]]]],
        '/roles' => [
            'get' => ['tag' => 'Roles', 'summary' => 'List custom roles', 'description' => $admins, 'returns' => 'all:CustomRole'],
            'post' => ['tag' => 'Roles', 'summary' => 'Create a role', 'description' => $admins.' The plan must include custom roles.', 'returns' => 'created:CustomRole', 'required' => ['name', 'base_role', 'scope'], 'body' => $role],
        ],
        '/roles/{role}' => [
            'put' => ['tag' => 'Roles', 'summary' => 'Change a role', 'description' => $admins.' Only the fields sent change.', 'returns' => 'CustomRole', 'body' => $role],
            'delete' => ['tag' => 'Roles', 'summary' => 'Delete a role nobody has', 'description' => $admins],
        ],
        '/settings/reviews' => ['get' => ['tag' => 'Settings', 'summary' => 'Review link and message', 'description' => $admins, 'returns' => 'ReviewSettings']],
    ],
];
