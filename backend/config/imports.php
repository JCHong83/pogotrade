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
        // 'kr-ftc' => ['name' => 'Korea Fair Trade Commission business register', 'url' => 'https://www.ftc.go.kr'],
    ],

];
