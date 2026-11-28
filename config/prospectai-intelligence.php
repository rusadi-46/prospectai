<?php

return [
    'lighthouse' => [
        'enabled' => (bool) env('PROSPECTAI_LIGHTHOUSE_ENABLED', false),
        'binary' => env('PROSPECTAI_LIGHTHOUSE_BINARY', base_path('node_modules/.bin/lighthouse')),
    ],
    // Speed score + homepage screenshot from Google PageSpeed Insights (free key from Google Cloud Console).
    // Runs after every audit when a key is set. Replaces the local Lighthouse binary.
    'pagespeed' => [
        'enabled' => (bool) env('PROSPECTAI_PAGESPEED_ENABLED', true),
        'key' => env('PROSPECTAI_PAGESPEED_KEY'),
    ],
    'workspace' => [
        'default_key' => env('PROSPECTAI_WORKSPACE_KEY', 'internal'),
    ],
];
