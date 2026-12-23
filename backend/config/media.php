<?php

return [

    // "public" locally; set MEDIA_DISK=s3 in production.
    'disk' => env('MEDIA_DISK', 'public'),

    // Uploads are converted to WebP in these variants: [width, height, fit].
    // "cover" crops to the exact size; "contain" scales down keeping the aspect ratio.
    'variants' => [
        'logo' => [
            'sm' => [128, 128, 'cover'],
            'lg' => [512, 512, 'cover'],
        ],
        'product' => [
            'thumb' => [640, 480, 'cover'],
            'large' => [1600, 1600, 'contain'],
        ],
    ],

    'max_upload_kb' => 8192,

    // Decoding needs ~4 bytes per pixel in memory, so cap the pixel size too:
    // a small but highly compressed file can otherwise exhaust PHP's memory.
    'max_dimension' => 6000,

];
