<?php

namespace App\Enums;

enum ClaimMethod: string
{
    /** The claimant's verified email is on the company's own domain: approved at once. */
    case EmailDomain = 'email_domain';

    /** Anything else: the platform team checks the request. */
    case Review = 'review';
}
