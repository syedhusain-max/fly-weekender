<?php

/*
|--------------------------------------------------------------------------
| Entry rules that depend on facts a search never collects
|--------------------------------------------------------------------------
|
| A result with conditions is shown as "Conditional", never as a plain yes.
| "valid_until" is the last date an exemption is confirmed for. Trips ending
| after it are treated as unverified.
|
*/

return [
    'gcc_residency' => [
        'default' => ['Your residence permit must meet this country\'s validity and document rules. Confirm with the official source.'],
        'OM' => [
            'Depends on the profession on your residence permit. Residency alone is not enough.',
            'Passport validity, return ticket, hotel booking, insurance and funds may be checked.',
        ],
        'AZ' => [
            'UAE residence permit valid for at least 6 more months.',
            'Passport valid for at least 4 more months.',
            'Some nationalities are excluded.',
        ],
        'BH' => ['Apply for the two-week GCC resident eVisa before travel. Document and validity requirements apply.'],
        'JO' => ['We have not confirmed this entitlement with an official source.'],
        'UZ' => ['We have not confirmed this entitlement with an official source.'],
    ],

    'us_uk_schengen' => [
        'default' => ['Your visa must meet this country\'s validity, entry and prior-use rules. Confirm with the official source.'],
    ],

    'passports' => [
        'IN' => [
            'OM' => ['conditions' => [
                'Indian passports are in the conditional group for Oman\'s 14-day exemption. You must hold a qualifying visa or residence permit.',
                'The GCC resident route depends on your profession.',
            ]],
            'BH' => ['conditions' => ['The two-week eVisa we confirmed is for GCC residents. Document and validity requirements apply.']],
            'AM' => ['conditions' => ['A time-limited visa exemption may apply if your residence permit is valid for at least 6 more months. Otherwise get an eVisa.']],
            'JO' => ['conditions' => ['We have not confirmed visa on arrival for Indian passports with an official source.']],
            'UZ' => ['conditions' => ['We have not confirmed this eVisa route for Indian passports with an official source.']],
            'MY' => ['valid_until' => '2026-12-31'],
        ],
    ],
];
