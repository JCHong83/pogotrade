<?php

namespace App\Enums;

enum RemovalStatus: string
{
    // Waiting for the requester to open the link sent to their email address.
    case Unconfirmed = 'unconfirmed';
    // Confirmed: in the team's queue.
    case Pending = 'pending';
    case Removed = 'removed';
    case Rejected = 'rejected';
}
