<?php

// Account codes are placeholders until the accountant approves the chart of accounts.
return [
    'currency' => 'UGX',
    'public' => [
        'name' => env('SACCO_PUBLIC_NAME', 'ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)'),
        'tagline' => env('SACCO_PUBLIC_TAGLINE', 'Built in Uganda, for Uganda.'),
        'legal_name' => env('SACCO_LEGAL_NAME', 'Add registered SACCO legal name'),
        'location' => env('SACCO_PUBLIC_LOCATION', 'Add your SACCO location'),
        'address' => env('SACCO_PUBLIC_ADDRESS', 'Add your official postal or physical address'),
        'phone' => env('SACCO_PUBLIC_PHONE', 'Add your official contact telephone'),
        'email' => env('SACCO_PUBLIC_EMAIL', 'Add your official contact email'),
        'privacy_contact' => env('SACCO_PRIVACY_CONTACT', 'Add your approved privacy contact'),
    ],
    'accounts' => [
        'cash' => '1010',
        'member_savings' => '2010',
    ],
];
