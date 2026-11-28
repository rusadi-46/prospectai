<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Governance\Services\AiUsageRecorder;
use App\Domain\Guardrails\Services\AntiSlopGuardrail;
use App\Domain\Humanize\Services\HumanizeDraftService;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class HumanizeDraftServiceTest extends TestCase
{
    private function service(AiUsageRecorder $usage): HumanizeDraftService
    {
        return new HumanizeDraftService(app(AntiSlopGuardrail::class), $usage);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'prospectai-phase6.ai.driver' => 'openai',
            'prospectai-phase6.ai.api_key' => 'test-key',
            'prospectai-phase6.ai.base_url' => 'https://api.example.test/v1',
            'prospectai-phase6.ai.model' => 'test-model',
            'prospectai-phase6.ai.timeout' => 5,
            'prospectai-phase6.ai.max_output_tokens' => 500,
            'prospectai-phase6.guardrails.max_output_words' => 180,
            'prospectai-phase6.guardrails.slop_phrases' => [],
            'prospectai-phase6.guardrails.blocked_claim_patterns' => [],
        ]);
    }

    public function test_it_returns_humanized_text_and_records_usage(): void
    {
        $usage = Mockery::mock(AiUsageRecorder::class);
        $usage->shouldReceive('record')->once()->with('ws-a', 7, 'humanize', 'test-model', 20, 30, 'req-1');
        Http::fake(['api.example.test/*' => Http::response([
            'id' => 'req-1',
            'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 30],
            'choices' => [['message' => ['content' => json_encode([
                'humanized_text' => 'A clearer and more natural draft.',
                'changes' => ['Removed filler'],
                'claims_to_review' => [],
                'evidence_ids' => ['ev-1'],
            ])]]],
        ], 200)]);

        $result = $this->service($usage)->humanize([
            'text' => 'This is the original draft.',
            'evidence' => [['id' => 'ev-1', 'detail' => 'Verified fact']],
        ], 'ws-a', 7);

        $this->assertSame('review_required', $result['status']);
        $this->assertSame('A clearer and more natural draft.', $result['humanized_text']);
        $this->assertSame(['Removed filler'], $result['changes']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.example.test/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key'));
    }

    public function test_it_rejects_empty_and_oversized_drafts_before_network_call(): void
    {
        $usage = Mockery::mock(AiUsageRecorder::class);
        try {
            $this->service($usage)->humanize(['text' => '   '], 'ws-a', null);
            $this->fail('Expected empty draft rejection.');
        } catch (RuntimeException $e) {
            $this->assertSame('Draft text cannot be empty.', $e->getMessage());
        }

        try {
            $this->service($usage)->humanize(['text' => str_repeat('x', 12001)], 'ws-a', null);
            $this->fail('Expected oversized draft rejection.');
        } catch (RuntimeException $e) {
            $this->assertSame('Draft exceeds the 12,000 character limit.', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_evidence_ids_not_in_the_input(): void
    {
        $usage = Mockery::mock(AiUsageRecorder::class);
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => json_encode([
                'humanized_text' => 'Rewritten copy.', 'changes' => [], 'claims_to_review' => [], 'evidence_ids' => ['forged-id'],
            ])]]],
        ], 200)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Humanize output references evidence that was not supplied.');
        $this->service($usage)->humanize(['text' => 'Original copy.', 'evidence' => [['id' => 'real-id']]], 'ws-a', 1);
    }

    public function test_it_rejects_invalid_provider_json_schema(): void
    {
        $usage = Mockery::mock(AiUsageRecorder::class);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{bad json']]]], 200)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Humanize skill returned invalid JSON schema.');
        $this->service($usage)->humanize(['text' => 'Original copy.'], 'ws-a', 1);
    }

    public function test_it_rejects_provider_http_errors(): void
    {
        $usage = Mockery::mock(AiUsageRecorder::class);
        Http::fake(['*' => Http::response(['error' => 'unavailable'], 503)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AI provider returned HTTP 503');
        $this->service($usage)->humanize(['text' => 'Original copy.'], 'ws-a', 1);
    }
}
