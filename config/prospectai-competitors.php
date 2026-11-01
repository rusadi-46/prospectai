<?php

return [
    'timeout' => (int) env('PROSPECTAI_COMPETITOR_TIMEOUT', 12),
    'max_bytes' => (int) env('PROSPECTAI_COMPETITOR_MAX_BYTES', 1048576),
    'max_redirects' => (int) env('PROSPECTAI_COMPETITOR_MAX_REDIRECTS', 3),
    'user_agent' => env('PROSPECTAI_COMPETITOR_USER_AGENT', 'ProspectAIResearchBot/1.0'),
    'queue' => env('PROSPECTAI_COMPETITOR_QUEUE', 'default'),
    'ai_enabled' => (bool) env('PROSPECTAI_COMPETITOR_AI_ENABLED', false),
];
