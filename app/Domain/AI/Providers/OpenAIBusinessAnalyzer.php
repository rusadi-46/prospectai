<?php

namespace App\Domain\AI\Providers;

class OpenAIBusinessAnalyzer extends OpenAICompatibleBusinessAnalyzer
{
    public function __construct()
    {
        parent::__construct(
            'openai',
            config('prospectai.openai.base_url'),
            config('prospectai.openai.key'),
            config('prospectai.openai.model'),
        );
    }
}
