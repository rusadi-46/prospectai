<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use PHPUnit\Framework\TestCase;

class AiGateTest extends TestCase
{
    public function test_ai_endpoints_are_detected_and_other_urls_are_not(): void
    {
        $gate = new AiGate(new AiSettings);
        foreach ([
            'https://api.anthropic.com/v1/messages', 'https://api.openai.com/v1/chat/completions',
            'https://opencode.ai/inference/openai/v1/chat/completions', 'https://llm.example.test/v1/chat/completions?x=1',
        ] as $url) {
            $this->assertTrue($gate->isAiUrl($url), $url);
        }
        foreach (['https://places.googleapis.com/v1/places:searchText', 'https://example.com/messages-list', 'https://example.com/'] as $url) {
            $this->assertFalse($gate->isAiUrl($url), $url);
        }
    }

    public function test_token_usage_is_read_from_anthropic_and_openai_shapes(): void
    {
        $this->assertSame(['input' => 120, 'output' => 45], AiGate::extractUsage(['usage' => ['input_tokens' => 120, 'output_tokens' => 45]]));
        $this->assertSame(['input' => 300, 'output' => 80], AiGate::extractUsage(['usage' => ['prompt_tokens' => 300, 'completion_tokens' => 80]]));
        $this->assertSame(['input' => 0, 'output' => 0], AiGate::extractUsage(['choices' => []]));
        $this->assertSame(['input' => 0, 'output' => 0], AiGate::extractUsage(null));
    }

    public function test_ai_is_off_by_default_and_costs_are_bounded(): void
    {
        $d = (new AiSettings)->defaults();
        $this->assertFalse($d['enabled']);
        $this->assertGreaterThan(0, $d['five_hour_token_cap']);
        $this->assertGreaterThanOrEqual($d['five_hour_token_cap'], $d['weekly_token_cap']);
        $this->assertLessThanOrEqual(1000, $d['max_output_tokens']);
    }
}
