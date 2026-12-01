<?php

return [
    'default_country' => env('PROSPECTAI_DEFAULT_COUNTRY', 'Indonesia'),
    'ai' => [
        'default_provider' => env('PROSPECTAI_AI_PROVIDER', 'claude'),
    ],
    // An offer letter needs more room than the per-call default; still bounded by the token caps.
    'proposal_ai' => [
        // A full proposal (audit table, solutions with work items) needs more room than the per-call default.
        'max_output_tokens' => (int) env('PROSPECTAI_PROPOSAL_AI_MAX_OUTPUT_TOKENS', 2600),
    ],
    // Optional second price column in USD (e.g. 16100 = Rp 16.100 per USD). Empty = IDR only.
    'proposal_usd_rate' => (float) env('PROSPECTAI_PROPOSAL_USD_RATE', 0),
    // Public "Audit website gratis" page (/audit-gratis): visitors submit their site and become inbound leads.
    'free_audit' => [
        'enabled' => (bool) env('PROSPECTAI_FREE_AUDIT_ENABLED', true),
        'per_day' => (int) env('PROSPECTAI_FREE_AUDIT_PER_DAY', 30),   // all visitors together
    ],
    // Sender identity printed on the proposal cover and signature. All optional.
    'company' => [
        'name' => env('PROSPECTAI_COMPANY_NAME'),
        'email' => env('PROSPECTAI_COMPANY_EMAIL'),
        'phone' => env('PROSPECTAI_COMPANY_PHONE'),
        'website' => env('PROSPECTAI_COMPANY_WEBSITE'),
    ],
    // WhatsApp outreach (settings are edited in the app under WhatsApp → Pengaturan).
    'whatsapp' => [
        // Allow a gateway on the local/private network (self-hosted WAHA). Default: public addresses only.
        'allow_private_gateway' => (bool) env('PROSPECTAI_WA_ALLOW_PRIVATE_GATEWAY', false),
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
        // Which engine audits a website: 'builtin' (light, sequential) or 'spatie' (spatie/crawler, concurrent). Per-lead choice overrides.
        'engine' => env('PROSPECTAI_CRAWL_ENGINE', 'builtin'),
        'engines' => ['builtin', 'spatie'],
        'respect_robots' => (bool) env('PROSPECTAI_CRAWL_RESPECT_ROBOTS', true),
        // Same target is never crawled twice within this many seconds (also guards against double-clicks).
        'cooldown_seconds' => (int) env('PROSPECTAI_CRAWL_COOLDOWN', 300),
        // Ceiling for a per-lead crawl depth (link-following engine).
        'max_crawl_depth' => (int) env('PROSPECTAI_MAX_CRAWL_DEPTH', 5),
        'spatie' => [
            'concurrency' => (int) env('PROSPECTAI_SPATIE_CONCURRENCY', 2),
            'max_depth' => (int) env('PROSPECTAI_SPATIE_MAX_DEPTH', 3),
            'delay_ms' => (int) env('PROSPECTAI_SPATIE_DELAY_MS', 350),
            'time_limit' => (int) env('PROSPECTAI_SPATIE_TIME_LIMIT', 90),
        ],
    ],
    // Automatic discovery: Claude (CLI login or API) runs a web search for "category + city" and returns business websites.
    // No search-engine API key needed. Each search costs roughly 10–15k tokens and counts toward the AI token caps.
    'claude_search' => [
        'max_results' => (int) env('PROSPECTAI_CLAUDE_SEARCH_MAX_RESULTS', 20),
        'max_turns' => (int) env('PROSPECTAI_CLAUDE_SEARCH_MAX_TURNS', 6),          // search rounds Claude may take
        'max_output_tokens' => (int) env('PROSPECTAI_CLAUDE_SEARCH_MAX_OUTPUT_TOKENS', 2000),
        'timeout' => (int) env('PROSPECTAI_CLAUDE_SEARCH_TIMEOUT', 240),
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
        // cli = locally logged-in `claude` CLI (subscription, no API key). api = Messages API with the key above.
        'transport' => env('PROSPECTAI_CLAUDE_TRANSPORT', 'cli'),
        'cli' => [
            'binary' => env('PROSPECTAI_CLAUDE_CLI_BIN', 'claude'),
            // Which login to use. "claude-personal" = ~/.claude-personal (same as the shell alias), "claude" = ~/.claude.
            // Shell aliases are invisible to PHP, so the profile is turned into CLAUDE_CONFIG_DIR here.
            'profile' => env('PROSPECTAI_CLAUDE_CLI_PROFILE', 'claude-personal'),
            'profiles' => [
                'claude' => null,
                'claude-personal' => '.claude-personal',   // relative = under HOME
            ],
            'config_dir' => env('PROSPECTAI_CLAUDE_CLI_CONFIG_DIR'),    // absolute path; overrides profile
            'model' => env('PROSPECTAI_CLAUDE_CLI_MODEL', 'sonnet'),   // alias (haiku|sonnet|opus) or full model id
            'effort' => env('PROSPECTAI_CLAUDE_CLI_EFFORT', 'low'),     // low keeps thinking tokens down; empty = CLI default
            'timeout' => (int) env('PROSPECTAI_CLAUDE_CLI_TIMEOUT', 120),
            'home' => env('PROSPECTAI_CLAUDE_CLI_HOME'),                // only when PHP runs as a different user than the CLI login
        ],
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
