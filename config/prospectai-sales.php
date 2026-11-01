<?php

return [
    'default_currency' => env('PROSPECTAI_SALES_DEFAULT_CURRENCY', 'IDR'),
    'default_tax_rate' => (float) env('PROSPECTAI_SALES_DEFAULT_TAX_RATE', 0),
    'default_workspace' => env('PROSPECTAI_SALES_DEFAULT_WORKSPACE', 'internal'),
    'stages' => [
        'qualified' => 'Qualified',
        'discovery' => 'Discovery',
        'proposal' => 'Proposal',
        'negotiation' => 'Negotiation',
        'won' => 'Won',
        'lost' => 'Lost',
    ],
    'probability_by_stage' => [
        'qualified' => 10,
        'discovery' => 25,
        'proposal' => 50,
        'negotiation' => 75,
        'won' => 100,
        'lost' => 0,
    ],
];
