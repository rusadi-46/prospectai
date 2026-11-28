<?php

return [
    'ai' => [
        // claude = ClaudeClient (CLI or API, see prospectai.claude.transport). openai = OpenAI-compatible endpoint below.
        'driver' => env('PROSPECTAI_AI_DRIVER', env('PROSPECTAI_AI_API_KEY') ? 'openai' : 'claude'),
        'base_url' => env('PROSPECTAI_AI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('PROSPECTAI_AI_API_KEY'),
        'model' => env('PROSPECTAI_AI_MODEL', 'gpt-4.1-mini'),
        'timeout' => (int) env('PROSPECTAI_AI_TIMEOUT', 30),
        'temperature' => (float) env('PROSPECTAI_AI_TEMPERATURE', 0.3),
    ],
    'inbound' => [
        'secret' => env('PROSPECTAI_INBOUND_WEBHOOK_SECRET'),
        'max_body_kb' => (int) env('PROSPECTAI_INBOUND_MAX_BODY_KB', 128),
    ],
];
