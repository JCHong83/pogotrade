<?php

namespace App\Enums;

/**
 * Platform-wide role. Roles inside a company (owner, member) live on the
 * company membership, added in Phase 3.
 */
enum UserRole: string
{
    case Member = 'member';
    case PlatformAdmin = 'platform_admin';
}
