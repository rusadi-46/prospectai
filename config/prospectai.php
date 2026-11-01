<?php

return [
    'default_country' => env('PROSPECTAI_DEFAULT_COUNTRY', 'Indonesia'),
    'ai' => [
        'default_provider' => env('PROSPECTAI_AI_PROVIDER', 'claude'),
    ],
    'queues' => [
        'crawling' => env('PROSPECTAI_QUEUE_CRAWLING', 'default'),
        'auditing' => env('PROSPECTAI_QUEUE_AUDITING', 'default'),
        'intelligence' => env('PROSPECTAI_QUEUE_INTELLIGENCE', 'default'),
    ],
    'crawler' => [
        'max_pages' => (int) env('PROSPECTAI_MAX_CRAWL_PAGES', 12),
        'timeout' => (int) env('PROSPECTAI_CRAWL_TIMEOUT', 12),
        'max_response_kb' => (int) env('PROSPECTAI_MAX_RESPONSE_KB', 2048),
        'user_agent' => env('PROSPECTAI_CRAWL_USER_AGENT', 'ProspectAIResearchBot/1.0'),
        'allowed_schemes' => ['http', 'https'],
    ],
    'google_places' => [
        'key' => env('PROSPECTAI_GOOGLE_PLACES_KEY'),
        'endpoint' => 'https://places.googleapis.com/v1/places:searchText',
        'max_pages' => (int) env('PROSPECTAI_PLACES_MAX_PAGES', 1),
        // Billing guard defaults (editable at runtime in Discover → Batas & biaya).
        'free_quota' => (int) env('PROSPECTAI_PLACES_FREE_QUOTA', 1000),
        'safety_margin' => (int) env('PROSPECTAI_PLACES_SAFETY_MARGIN', 50),
        'price_per_1000' => (float) env('PROSPECTAI_PLACES_PRICE_PER_1000', 35),
        'storage' => env('PROSPECTAI_PLACES_STORAGE', 'safe'),   // safe | full
        'retention_days' => (int) env('PROSPECTAI_PLACES_RETENTION_DAYS', 30),
        'language' => env('PROSPECTAI_PLACES_LANGUAGE', 'id'),
        'region' => env('PROSPECTAI_PLACES_REGION', 'ID'),
    ],
    'claude' => [
        'key' => env('PROSPECTAI_CLAUDE_API_KEY'),
        'model' => env('PROSPECTAI_CLAUDE_MODEL', 'claude-sonnet-4-5'),
        'version' => env('PROSPECTAI_CLAUDE_VERSION', '2023-06-01'),
        'endpoint' => 'https://api.anthropic.com/v1/messages',
    ],
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => rtrim(env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/'),
    ],
    'opencode' => [
        'key' => env('OPENCODE_API_KEY'),
        'model' => env('OPENCODE_MODEL', 'kimi-k3'),
        'base_url' => rtrim(env('OPENCODE_BASE_URL', 'https://opencode.ai/inference/openai/v1'), '/'),
        'session_header' => env('OPENCODE_SESSION_HEADER'),
    ],
];
