<?php

// Sources of imported company profiles (`php artisan companies:import --source=<key>`).
// Each imported, unclaimed profile names its source on the website (GDPR Art. 14,
// PIPA Art. 20). Before importing from a new source, record here its name and
// website, and in docs/legal its licence or terms, robots.txt, and which fields can
// hold personal data (the legitimate interest assessment covers each source).

return [

    'sources' => [
        // CC0 (public domain): any use allowed. Company items only, no people. Each
        // profile links to its Wikidata item; descriptions are built from its facts.
        'wikidata' => ['name' => 'Wikidata', 'url' => 'https://www.wikidata.org'],

        // National business registers. Limited companies only: sole traders are
        // private individuals and are never imported. No names of people (board,
        // owners) and no mobile numbers; "c/o" address lines are left out. Each
        // profile links to its own register page, which gives the attribution the
        // licence asks for.
        // NLOD 2.0: "Contains data under the Norwegian licence for Open Government data
        // (NLOD) distributed by the Brønnøysund Register Centre". Active AS/ASA, 10+ staff.
        'brreg' => ['name' => 'Brønnøysund Register Centre (NLOD)', 'url' => 'https://www.brreg.no'],
        // CC BY 4.0, Finnish Patent and Registration Office. Active Oy/Oyj with a website
        // (the register holds no staff numbers).
        'prh' => ['name' => 'Finnish Patent and Registration Office (CC BY 4.0)', 'url' => 'https://www.prh.fi'],
        // Licence Ouverte 2.0, INSEE Sirene. Active commercial companies (legal category 5),
        // 10+ staff, published only where the company has not opted out of distribution.
        'sirene' => ['name' => 'INSEE Sirene (Licence Ouverte)', 'url' => 'https://www.sirene.fr'],
        // Singapore Open Data Licence 1.0 (commercial use allowed; a notice naming the
        // dataset, date and portal, with a link to the licence, is required: profiles
        // link to the dataset, the privacy policy gives the full notice). ACRA
        // Information on Corporate Entities: live local companies limited by shares and
        // foreign company branches, incorporated 5+ years ago; no investment holding,
        // management consultancy or general wholesale shells, no public or non-profit bodies.
        'acra' => ['name' => 'ACRA Information on Corporate Entities, data.gov.sg (Singapore Open Data Licence 1.0)', 'url' => 'https://data.gov.sg/collections/2/view'],
        // 'kr-ftc' => ['name' => 'Korea Fair Trade Commission business register', 'url' => 'https://www.ftc.go.kr'],
    ],

];
