<?php

// Subscription plans: what each allows and what it costs. The directory, a
// claimed profile, products and messaging are free; Pro unlocks advanced
// features. A limit of null means unlimited.
//
// Prices are charged by Stripe (one Stripe price per billing interval, prices
// excluding VAT, VAT calculated by Stripe Tax). The amounts here are only for
// display on the pricing page: keep them equal to the Stripe prices.

return [

    'default' => 'free',

    'currency' => 'eur',

    'plans' => [
        'free' => [
            'features' => [
                // Profile and products machine-translated into every language.
                'translation' => false,
                // The translator in chat rooms (only when both companies have it).
                'chat_translation' => false,
                // AI search: a description in plain words, turned into directory searches.
                'ai_search' => false,
                // Street addresses and listed contact people of other companies.
                'contact_people' => false,
            ],
            'limits' => [
                // New contact requests a company may send per 24 hours.
                'daily_requests' => 20,
                // Characters of chat messages a company may have machine-translated per
                // calendar month, counted for the company that writes them.
                'chat_translation_characters' => 0,
                // AI searches the company's members may run per calendar month (each
                // new search costs an AI call; repeating a recent one is free).
                'ai_searches' => 0,
                'team_members' => null,
                'products' => null,
            ],
            'prices' => [],
        ],
        'pro' => [
            'features' => [
                'translation' => true,
                'chat_translation' => true,
                'ai_search' => true,
                'contact_people' => true,
            ],
            'limits' => [
                'daily_requests' => 100,
                'chat_translation_characters' => 1_000_000,
                'ai_searches' => 300,
                'team_members' => null,
                'products' => null,
            ],
            'prices' => [
                'month' => ['amount' => 2900, 'stripe_price' => env('STRIPE_PRICE_PRO_MONTHLY')],
                'year' => ['amount' => 29000, 'stripe_price' => env('STRIPE_PRICE_PRO_YEARLY')],
            ],
        ],
    ],

    // Revenue limits of the Italian flat-rate scheme (regime forfettario) the
    // operator is under, in cents, for the admin dashboard (FlatRateRevenue).
    // Revenue counts when collected. Above `next_year` the scheme ends from the
    // following year; above `immediate` it ends at once, and VAT applies from
    // the invoice that crosses it. Check the current limits with the accountant.
    'flat_rate_limits' => ['next_year' => 8_500_000, 'immediate' => 10_000_000],

    // Companies a user may create while belonging to this many (abuse
    // protection: the daily request limit is per company).
    'max_companies_per_user' => 10,

    // New contact requests one person may send per 24 hours, across all their
    // companies (abuse protection, on top of each company's plan limit).
    'max_daily_requests_per_user' => 100,

    // Products a company may list, whatever its plan's `products` limit (abuse
    // protection, not a plan limit: on Pro each product is machine-translated).
    'max_products' => 200,

    // Open invitations a company may have at once (abuse protection, not a plan limit).
    'max_pending_invitations' => 50,

    // Days before an invitation expires.
    'invitation_days' => 14,

];
