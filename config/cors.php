<?php

/*
 * No blanket cross-origin access. Only the public website form is called from browsers on other websites, and it answers
 * for itself (it allows exactly the websites the owner listed). Everything else under /api is called by servers.
 */
return [
    'paths' => [],
    'allowed_methods' => ['*'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
