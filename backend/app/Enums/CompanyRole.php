<?php

namespace App\Enums;

/** A user's role inside one company. */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';

    public function canEdit(): bool
    {
        return $this !== self::Member;
    }
}
