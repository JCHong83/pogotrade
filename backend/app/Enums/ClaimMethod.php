<?php

namespace App\Enums;

enum ClaimMethod: string
{
    /** The claimant's verified email is on the company's own domain: approved at once. */
    case EmailDomain = 'email_domain';

    /**
     * The platform team checks the request. If the claimant gave a company email,
     * the team can send it a link that approves the claim once opened.
     */
    case Review = 'review';

    /** No company domain or email: a registry extract and an identity document, checked by the team. */
    case Documents = 'documents';
}
