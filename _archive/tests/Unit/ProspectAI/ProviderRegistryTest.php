<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Guardrails\Services\AiSkillRunner;
use App\Domain\Workflow\Services\ProviderRegistry;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ProviderRegistryTest extends TestCase
{
    public function test_only_registered_provider_is_available(): void
    {
        $runner = Mockery::mock(AiSkillRunner::class);
        $registry = new ProviderRegistry($runner);
        $this->assertSame(['openai-compatible'], $registry->available());
    }

    public function test_registered_provider_delegates_to_skill_runner(): void
    {
        $expected = ['status' => 'review_required', 'output' => ['summary' => 'ok']];
        $runner = Mockery::mock(AiSkillRunner::class);
        $runner->shouldReceive('run')->once()->with('lead_research_brief', ['lead_id' => 5], 'workspace-a', 9)->andReturn($expected);

        $this->assertSame($expected, (new ProviderRegistry($runner))->run('openai-compatible', 'lead_research_brief', ['lead_id' => 5], 'workspace-a', 9));
    }

    public function test_unregistered_provider_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Provider is not registered: unknown');
        (new ProviderRegistry(Mockery::mock(AiSkillRunner::class)))->run('unknown', 'skill', [], 'workspace-a', 1);
    }
}
