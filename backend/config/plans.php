<?php

// Subscription plans and what they allow. Only the free plan exists until
// subscriptions arrive (Phase 7); a limit of null means unlimited.

return [

    'default' => 'free',

    'plans' => [
        'free' => [
            // New contact requests a company may send per 24 hours.
            'daily_requests' => 20,
            'team_members' => null,
            'products' => null,
        ],
    ],

    // Open invitations a company may have at once (abuse protection, not a plan limit).
    'max_pending_invitations' => 50,

    // Days before an invitation expires.
    'invitation_days' => 14,

];
