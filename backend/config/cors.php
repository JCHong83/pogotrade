<?php

// The website reaches the API through its own /api proxy (frontend/next.config.ts), so
// browsers never need cross-origin access. Only the website's own origin is allowed
// (Laravel's default allowed every origin). Server-to-server calls ignore CORS.

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
