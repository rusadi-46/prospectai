<?php

namespace App\Domain\AI\Providers;

class OpenCodeBusinessAnalyzer extends OpenAICompatibleBusinessAnalyzer
{
    public function __construct()
    {
        parent::__construct(
            'opencode',
            config('prospectai.opencode.base_url'),
            config('prospectai.opencode.key'),
            config('prospectai.opencode.model'),
            config('prospectai.opencode.session_header'),
        );
    }
}
