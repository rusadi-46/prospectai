<?php

return [
    'lighthouse' => [
        'enabled' => (bool) env('PROSPECTAI_LIGHTHOUSE_ENABLED', false),
        'binary' => env('PROSPECTAI_LIGHTHOUSE_BINARY', base_path('node_modules/.bin/lighthouse')),
    ],
    'workspace' => [
        'default_key' => env('PROSPECTAI_WORKSPACE_KEY', 'internal'),
    ],
];
