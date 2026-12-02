<?php

return [
    'tags' => ['Super admin' => 'The platform operator only (a super admin token). Accounts, people and plans, never customers\' records.'],
    'schemas' => [
        'Workspace' => ['id' => 'string', 'name' => 'string', 'status' => ['string', null, ['active', 'suspended']], 'plan' => 'string', 'trial_ends_at' => 'datetime?', 'read_only' => 'boolean', 'created_at' => 'datetime', 'members' => 'integer', 'leads' => 'integer', 'last_lead_at' => 'datetime?', 'admins' => 'array:object'],
        'Admin' => ['name' => 'string', 'email' => 'string', 'role' => 'string', 'two_factor' => 'boolean', 'last_sign_in_at' => 'datetime?', 'workspace' => 'object'],
    ],
    'paths' => [
        '/admin/overview' => ['get' => ['tag' => 'Super admin', 'summary' => 'Totals across the platform', 'returns' => 'object']],
        '/admin/workspaces' => ['get' => ['tag' => 'Super admin', 'summary' => 'All customer workspaces with their owners and admins', 'returns' => 'list:Workspace', 'query' => ['q' => ['string', 'Workspace, person or email.'], 'plan' => 'string', 'status' => ['string', null, ['active', 'suspended']]]]],
        '/admin/workspaces/{workspace}' => ['get' => ['tag' => 'Super admin', 'summary' => 'One workspace: members and plan usage', 'returns' => 'object']],
        '/admin/workspaces/{workspace}/plan' => ['post' => ['tag' => 'Super admin', 'summary' => 'Give a plan for a number of days', 'returns' => 'Workspace', 'required' => ['plan', 'days'], 'body' => ['plan' => ['string', null, ['starter', 'growth']], 'days' => 'integer']]],
        '/admin/workspaces/{workspace}/suspend' => ['post' => ['tag' => 'Super admin', 'summary' => 'Suspend (nothing is deleted)', 'returns' => 'Workspace', 'required' => ['reason'], 'body' => ['reason' => 'string']]],
        '/admin/workspaces/{workspace}/activate' => ['post' => ['tag' => 'Super admin', 'summary' => 'Switch a suspended workspace back on', 'returns' => 'Workspace']],
        '/admin/admins' => ['get' => ['tag' => 'Super admin', 'summary' => 'Every owner and admin on the platform', 'returns' => 'list:Admin', 'query' => ['q' => 'string']]],
    ],
];
