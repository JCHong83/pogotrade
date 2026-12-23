<?php

namespace App\Enums;

enum RemovalStatus: string
{
    case Pending = 'pending';
    case Removed = 'removed';
    case Rejected = 'rejected';
}
