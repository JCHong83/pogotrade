<?php

return [

    // Private disk for attachments: never publicly reachable, downloaded through the API.
    'disk' => env('MESSAGING_DISK', 'local'),

    // New contact requests a company may send per 24 hours (per plan later on).
    'daily_requests' => 20,

    'attachments' => [
        'max_files' => 5,
        'max_kb' => 10240,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt'],
    ],

];
