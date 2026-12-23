<?php

namespace App\Enums;

enum ConversationStatus: string
{
    /** A contact request waiting for the recipient's answer. */
    case Pending = 'pending';

    /** Accepted: both companies can write. */
    case Open = 'open';

    case Declined = 'declined';
}
