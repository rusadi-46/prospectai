<?php

return [
    'ai' => [
        // claude = ClaudeClient (CLI or API, see prospectai.claude.transport). openai = OpenAI-compatible endpoint below.
        'driver' => env('PROSPECTAI_PHASE6_AI_DRIVER', env('PROSPECTAI_PHASE6_AI_API_KEY') ? 'openai' : 'claude'),
        'base_url' => env('PROSPECTAI_PHASE6_AI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('PROSPECTAI_PHASE6_AI_API_KEY'),
        'model' => env('PROSPECTAI_PHASE6_AI_MODEL', 'gpt-4.1-mini'),
        'timeout' => (int) env('PROSPECTAI_PHASE6_AI_TIMEOUT', 25),
        'max_output_tokens' => (int) env('PROSPECTAI_PHASE6_AI_MAX_OUTPUT_TOKENS', 900),
        'daily_limit' => (int) env('PROSPECTAI_PHASE6_AI_DAILY_LIMIT', 100),
    ],
    'guardrails' => [
        'max_input_chars' => (int) env('PROSPECTAI_PHASE6_MAX_SKILL_INPUT_CHARS', 12000),
        'max_output_words' => (int) env('PROSPECTAI_PHASE6_MAX_OUTPUT_WORDS', 180),
        'blocked_claim_patterns' => [
            '/\\b(guaranteed|100% guaranteed|pasti ranking 1|dijamin ranking 1|dijamin meningkatkan omzet)\\b/i',
            '/\\b(guaranteed first page|guaranteed number one|guaranteed revenue)\\b/i',
        ],
        'slop_phrases' => [
            'in today’s fast-paced digital landscape',
            'in today\'s fast-paced digital landscape',
            'unlock the full potential',
            'game changer',
            'seamlessly leverage',
            'cutting-edge solution',
            'revolutionary approach',
            'take your business to the next level',
            'boost your online presence',
            'di era digital yang semakin berkembang',
            'solusi terbaik dan terpercaya',
            'meningkatkan bisnis Anda ke level berikutnya',
            'memaksimalkan potensi bisnis Anda',
        ],
    ],
];
