<?php

namespace App\Http\Controllers\Messaging;

/** Validation shared by contact requests and replies. */
final class MessagingRules
{
    /** @return array<string, mixed> */
    public static function attachments(): array
    {
        $config = config('messaging.attachments');

        return [
            'attachments' => ['array', 'max:'.$config['max_files']],
            'attachments.*' => ['file', 'max:'.$config['max_kb'], 'mimes:'.implode(',', $config['mimes'])],
        ];
    }
}
