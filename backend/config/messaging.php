<?php

return [

    // Private disk for attachments: never publicly reachable, downloaded through the API.
    'disk' => env('MESSAGING_DISK', 'local'),

    // Rooms two companies may open in one conversation (abuse protection).
    'max_rooms' => 50,

    // Messages loaded at once when opening a room, and per "load older".
    'page_size' => 50,

    // The daily limit of new contact requests depends on the plan: see config/plans.php.

    'attachments' => [
        'max_files' => 5,
        'max_kb' => 10240,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt'],
    ],

];
