<?php

/*
| Shared classification data. Labels live in lang/<locale>/taxonomy.php.
| One sector list is used for both a company's industry and a product's category.
*/

return [

    'sectors' => [
        'agriculture_food',
        'automotive',
        'chemicals',
        'construction',
        'consumer_goods',
        'cosmetics_beauty',
        'electronics',
        'energy',
        'fashion_textiles',
        'furniture_home',
        'healthcare_pharma',
        'industrial_machinery',
        'it_software',
        'logistics',
        'materials_metals',
        'media_entertainment',
        'professional_services',
        'tourism_hospitality',
        'other',
    ],

    /*
    | ISO 3166-1 alpha-2 country codes, by region: Asia (South Korea first) and
    | Europe (the EU member states and other European trading partners). Country
    | names are localized by the frontend (Intl.DisplayNames).
    */

    'regions' => $regions = [
        'asia' => ['KR', 'JP', 'SG', 'HK', 'PH', 'TH'],
        'europe' => [
            'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
            'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
            'GB', 'CH', 'NO', 'IS',
        ],
    ],

    'countries' => array_merge(...array_values($regions)),

];
