<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\AI\Jobs\AnalyzeLeadJob;
use App\Domain\Leads\Models\Lead;
use PHPUnit\Framework\TestCase;

class AnalyzeLeadJobTest extends TestCase
{
    private function lead(int $score, ?array $ai): Lead
    {
        return (new Lead)->forceFill(['lead_score' => $score, 'source_metadata' => $ai === null ? [] : ['ai_analysis' => $ai]]);
    }

    public function test_only_opted_in_leads_at_or_above_the_threshold_are_analysed(): void
    {
        $this->assertTrue(AnalyzeLeadJob::wanted($this->lead(55, ['enabled' => true, 'min_score' => 50])));
        $this->assertTrue(AnalyzeLeadJob::wanted($this->lead(50, ['enabled' => true, 'min_score' => 50])));
        $this->assertFalse(AnalyzeLeadJob::wanted($this->lead(49, ['enabled' => true, 'min_score' => 50])));
        $this->assertFalse(AnalyzeLeadJob::wanted($this->lead(90, ['enabled' => false, 'min_score' => 0])));
        $this->assertFalse(AnalyzeLeadJob::wanted($this->lead(90, null)));
    }
}
