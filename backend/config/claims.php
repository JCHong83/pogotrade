<?php

/*
| Domains shared by many unrelated people or businesses. An email address on
| one of them doesn't prove someone works at a company, and a website hosted on
| one (a social page, a blog) doesn't identify the company: neither is used for
| instant claims or for matching duplicates on import. Subdomains are included
| (blog.naver.com matches naver.com).
*/

return [

    'shared_domains' => [
        // Email providers
        'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
        'yahoo.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com',
        'gmx.de', 'gmx.at', 'web.de', 't-online.de', 'libero.it', 'virgilio.it', 'alice.it',
        'orange.fr', 'free.fr', 'laposte.net', 'sfr.fr', 'wanadoo.fr', 'telefonica.net',
        'sapo.pt', 'ziggo.nl', 'kpnmail.nl', 'wp.pl', 'onet.pl', 'o2.pl', 'interia.pl',
        'naver.com', 'daum.net', 'hanmail.net', 'kakao.com', 'nate.com',
        // Social networks, marketplaces and site builders
        'facebook.com', 'instagram.com', 'linkedin.com', 'x.com', 'twitter.com', 'youtube.com',
        'tiktok.com', 'google.com', 'blogspot.com', 'wordpress.com', 'wixsite.com', 'wix.com',
        'squarespace.com', 'jimdo.com', 'webnode.com', 'tistory.com', 'modoo.at', 'cafe24.com',
        'imweb.me', 'coupang.com', 'amazon.com', 'alibaba.com', 'etsy.com',
    ],

    // Requests waiting for review a user may have open at once.
    'max_pending_per_user' => 5,

    // Claims by documents: a registry extract and an identity document. Private disk,
    // only the admin panel can open them; deleted after the decision (config/retention.php).
    'documents' => [
        'disk' => env('CLAIM_DOCUMENTS_DISK', 'local'),
        'max_kb' => 10240,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
    ],

    // How long the link sent to a claimant's company email stays valid.
    'company_email_link_days' => 7,

];
