<?php

use App\Models\Activity;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\PipelineStage;

$contact = [
    'id' => 'string', 'first_name' => 'string?', 'last_name' => 'string?', 'name' => 'string', 'email' => 'string?', 'phone' => 'string?', 'job_title' => 'string?', 'country' => 'string?', 'source' => 'string?',
    'company' => 'CrmLink', 'owner' => 'Ref', 'tags' => 'array:Ref', 'created_at' => 'datetime', 'updated_at' => 'datetime',
];
$company = [
    'id' => 'string', 'name' => 'string', 'domain' => 'string?', 'industry' => 'string?', 'country' => 'string?', 'notes' => 'string?', 'owner' => 'Ref', 'tags' => 'array:Ref',
    'contacts_count' => 'integer', 'deals_count' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime',
];
$deal = [
    'id' => 'string', 'name' => 'string', 'status' => ['string', null, PipelineStage::KINDS], 'amount' => ['string?', 'A decimal such as "12500.50"; null when not set.'],
    'amount_status' => ['string?', null, ['estimated', 'confirmed']], 'currency' => 'string', 'pipeline' => 'Ref', 'stage' => 'Ref', 'contact' => 'CrmLink', 'company' => 'CrmLink', 'owner' => 'Ref',
    'tags' => 'array:Ref', 'expected_close_on' => 'date?', 'lost_reason' => 'string?', 'closed_at' => 'datetime?', 'created_at' => 'datetime', 'updated_at' => 'datetime',
];

$contactBody = [
    'first_name' => 'string', 'last_name' => ['string', 'A name, email or phone is required.'], 'email' => 'string', 'phone' => 'string', 'job_title' => 'string', 'country' => ['string', 'Two-letter code, e.g. GB.'],
    'company' => ['string', 'Company name: matched, or created when new.'], 'owner_id' => 'integer?',
];
$companyBody = ['name' => 'string', 'domain' => ['string', 'e.g. example.com'], 'industry' => 'string', 'country' => ['string', 'Two-letter code.'], 'notes' => 'string', 'owner_id' => 'integer?'];
$dealBody = [
    'name' => 'string', 'amount' => ['string?', 'Positive number, at most two decimals. null clears it.'], 'amount_status' => ['string', 'An amount without a type is an estimate.', ['estimated', 'confirmed']],
    'currency' => ['string', 'USD when a new deal names none.', Deal::CURRENCIES], 'expected_close_on' => 'date?', 'stage_id' => ['integer', 'See /pipelines. A new deal starts in the first open stage.'],
    'contact_id' => ['string?', 'A contact id.'], 'company_id' => ['string?', 'A company id.'], 'owner_id' => 'integer?', 'lost_reason' => 'string',
];
$activityBody = ['kind' => ['string', null, array_keys(Activity::KINDS)], 'body' => 'string', 'due_at' => ['datetime', 'Required for a task. Without a zone it is read as the workspace\'s own time.']];
$partial = 'Only the fields you send change.';

$tagRoutes = fn (string $tag, string $path, string $param, string $returns): array => [
    "/$path/{{$param}}/tags" => ['post' => ['tag' => $tag, 'summary' => 'Add a tag', 'description' => 'A new tag name is created.', 'returns' => $returns, 'required' => ['name'], 'body' => ['name' => 'string']]],
    "/$path/{{$param}}/tags/{tag}" => ['delete' => ['tag' => $tag, 'summary' => 'Remove a tag', 'returns' => $returns]],
];
$detailsRoute = fn (string $tag, string $returns): array => ['post' => [
    'tag' => $tag, 'summary' => 'Set your own fields', 'description' => 'Keys are the field ids in "details". Fields you leave out keep their value; an empty string clears one.',
    'returns' => $returns, 'required' => ['custom'], 'body' => ['custom' => 'object'],
]];

return [
    'tags' => [
        'Contacts' => 'People in your CRM, their notes and tasks, and the 30-day trash.',
        'Companies' => 'Businesses your contacts and deals belong to.',
        'Deals' => 'Sales in progress and the pipelines they move through.',
    ],
    'schemas' => [
        'CrmLink' => ['id' => 'string', 'name' => 'string'],
        'Contact' => $contact,
        'ContactRecord' => $contact + ['deals' => 'array:CrmLink', 'details' => 'array:CrmField'],
        'Company' => $company,
        'CompanyRecord' => $company + ['contacts' => ['array:CrmLink', 'The newest 100.'], 'deals' => ['array:CrmLink', 'The newest 100.']],
        'Deal' => $deal,
        'DealRecord' => $deal + ['details' => 'array:CrmField', 'amount_history' => 'array:AmountChange'],
        'CrmField' => ['field_id' => 'integer', 'name' => 'string', 'kind' => ['string', null, array_keys(CustomField::KINDS)], 'options' => 'array:string', 'value' => 'string?'],
        'AmountChange' => ['old_amount' => 'string?', 'old_currency' => 'string?', 'old_status' => 'string?', 'new_amount' => 'string?', 'new_currency' => 'string?', 'new_status' => 'string?', 'by' => 'string?', 'at' => 'datetime'],
        'CrmActivity' => ['id' => 'integer', 'kind' => ['string', null, array_keys(Activity::KINDS)], 'body' => 'string', 'by' => 'string?', 'due_at' => 'datetime?', 'completed_at' => 'datetime?', 'at' => 'datetime'],
        'PipelineStage' => ['id' => 'integer', 'name' => 'string', 'position' => 'integer', 'probability' => 'integer', 'kind' => ['string', null, PipelineStage::KINDS]],
        'Pipeline' => ['id' => 'integer', 'name' => 'string', 'is_default' => 'boolean', 'stages' => 'array:PipelineStage'],
        'BoardColumn' => [
            'stage' => 'PipelineStage', 'count' => 'integer', 'unvalued' => ['integer', 'Deals with no amount.'], 'totals' => ['object', 'Amount per currency.'],
            'weighted' => ['object', 'Amount times the stage probability, open stages only.'], 'deals' => 'array:Deal',
        ],
        'TrashedRecord' => ['id' => 'integer', 'kind' => ['string', null, ['contact', 'company', 'deal']], 'title' => 'string', 'detail' => 'string?', 'deleted_by' => 'string?', 'deleted_at' => 'datetime', 'expires_at' => 'datetime'],
        'Deleted' => ['ok' => 'boolean', 'message' => 'string', 'trash_id' => ['integer', 'Use it to restore the record.']],
    ],
    'paths' => [
        '/contacts' => [
            'get' => ['tag' => 'Contacts', 'summary' => 'List contacts', 'returns' => 'list:Contact', 'query' => [
                'q' => ['string', 'Name, email, phone or company.'], 'owner' => ['string', 'Owner id, or "none".'], 'tag' => 'string', 'sort' => ['string', 'By name when not given.', ['name', 'newest']],
            ]],
            'post' => ['tag' => 'Contacts', 'summary' => 'Add a contact', 'returns' => 'created:ContactRecord', 'body' => $contactBody],
        ],
        '/contacts/{contact}' => [
            'get' => ['tag' => 'Contacts', 'summary' => 'One contact', 'returns' => 'ContactRecord'],
            'patch' => ['tag' => 'Contacts', 'summary' => 'Change a contact', 'description' => $partial, 'returns' => 'ContactRecord', 'body' => $contactBody],
            'delete' => ['tag' => 'Contacts', 'summary' => 'Move a contact to the trash', 'returns' => 'Deleted'],
        ],
        '/contacts/{contact}/activities' => [
            'get' => ['tag' => 'Contacts', 'summary' => 'Notes, calls and tasks, newest first', 'returns' => 'list:CrmActivity'],
            'post' => ['tag' => 'Contacts', 'summary' => 'Add a note, call, email, meeting or task', 'returns' => 'created:CrmActivity', 'required' => ['kind', 'body'], 'body' => $activityBody],
        ],
        '/contacts/{contact}/details' => $detailsRoute('Contacts', 'ContactRecord'),
        '/activities/{activity}/toggle' => ['post' => ['tag' => 'Contacts', 'summary' => 'Complete or reopen a task', 'description' => 'Works for tasks on contacts and on deals.', 'returns' => 'CrmActivity']],
        '/trash' => ['get' => ['tag' => 'Contacts', 'summary' => 'Deleted contacts, companies and deals', 'description' => 'Kept for 30 days. per_page is 25, 50 or 100.', 'returns' => 'list:TrashedRecord']],
        '/trash/{trashItem}/restore' => ['post' => ['tag' => 'Contacts', 'summary' => 'Put a deleted record back']],
        '/trash/{trashItem}' => ['delete' => ['tag' => 'Contacts', 'summary' => 'Remove a deleted record for good']],

        '/companies' => [
            'get' => ['tag' => 'Companies', 'summary' => 'List companies by name', 'returns' => 'list:Company', 'query' => ['q' => ['string', 'Name, domain or industry.'], 'tag' => 'string']],
            'post' => ['tag' => 'Companies', 'summary' => 'Add a company', 'returns' => 'created:CompanyRecord', 'required' => ['name'], 'body' => $companyBody],
        ],
        '/companies/{company}' => [
            'get' => ['tag' => 'Companies', 'summary' => 'One company', 'returns' => 'CompanyRecord'],
            'patch' => ['tag' => 'Companies', 'summary' => 'Change a company', 'description' => $partial, 'returns' => 'CompanyRecord', 'body' => $companyBody],
            'delete' => ['tag' => 'Companies', 'summary' => 'Move a company to the trash', 'returns' => 'Deleted'],
        ],

        '/pipelines' => ['get' => ['tag' => 'Deals', 'summary' => 'Pipelines and their stages', 'returns' => 'all:Pipeline']],
        '/pipelines/{pipeline}/board' => ['get' => ['tag' => 'Deals', 'summary' => 'The board: each stage with its deals and totals', 'returns' => 'all:BoardColumn', 'query' => [
            'owner' => ['string', 'Owner id, or "none".'], 'limit' => ['integer', 'Deals per stage, up to 100. Never fewer than the board starts with.'],
        ]]],
        '/deals' => [
            'get' => ['tag' => 'Deals', 'summary' => 'List deals, newest first', 'returns' => 'list:Deal', 'query' => [
                'q' => ['string', 'Deal name.'], 'pipeline' => 'integer', 'stage' => 'integer', 'status' => ['string', null, PipelineStage::KINDS], 'owner' => ['string', 'Owner id, or "none".'],
                'contact' => ['string', 'A contact id.'], 'company' => ['string', 'A company id.'], 'tag' => 'string',
            ]],
            'post' => ['tag' => 'Deals', 'summary' => 'Add a deal', 'returns' => 'created:DealRecord', 'required' => ['name'], 'body' => $dealBody],
        ],
        '/deals/{deal}' => [
            'get' => ['tag' => 'Deals', 'summary' => 'One deal', 'returns' => 'DealRecord'],
            'patch' => ['tag' => 'Deals', 'summary' => 'Change a deal', 'description' => $partial, 'returns' => 'DealRecord', 'body' => $dealBody],
            'delete' => ['tag' => 'Deals', 'summary' => 'Move a deal to the trash', 'returns' => 'Deleted'],
        ],
        '/deals/{deal}/move' => ['post' => ['tag' => 'Deals', 'summary' => 'Move to another stage of its pipeline', 'description' => 'A won or lost stage closes the deal; an open stage reopens it.', 'returns' => 'DealRecord', 'required' => ['stage_id'], 'body' => ['stage_id' => 'integer', 'lost_reason' => 'string']]],
        '/deals/{deal}/activities' => [
            'get' => ['tag' => 'Deals', 'summary' => 'Notes, calls and tasks, newest first', 'returns' => 'list:CrmActivity'],
            'post' => ['tag' => 'Deals', 'summary' => 'Add a note, call, email, meeting or task', 'returns' => 'created:CrmActivity', 'required' => ['kind', 'body'], 'body' => $activityBody],
        ],
        '/deals/{deal}/details' => $detailsRoute('Deals', 'DealRecord'),
    ]
        + $tagRoutes('Contacts', 'contacts', 'contact', 'ContactRecord')
        + $tagRoutes('Companies', 'companies', 'company', 'CompanyRecord')
        + $tagRoutes('Deals', 'deals', 'deal', 'DealRecord'),
];
