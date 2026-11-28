<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Guardrails\Services\AntiSlopGuardrail;
use Tests\TestCase;

class AntiSlopGuardrailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['prospectai-phase6.guardrails.max_output_words' => 10]);
    }

    public function test_clean_copy_is_allowed_without_review(): void
    {
        $result = app(AntiSlopGuardrail::class)->inspect('We can review your website and discuss practical improvements.');
        $this->assertTrue($result['allowed']);
        $this->assertFalse($result['requires_human_review']);
        $this->assertSame([], $result['findings']);
    }

    public function test_guaranteed_claim_is_blocked(): void
    {
        $result = app(AntiSlopGuardrail::class)->inspect('We guarantee first page ranking.');
        $this->assertFalse($result['allowed']);
        $this->assertContains('unsupported_guarantee', array_column($result['findings'], 'code'));
    }

    public function test_generic_filler_and_numeric_claim_require_review(): void
    {
        $result = app(AntiSlopGuardrail::class)->inspect('Unlock the full potential of your business with 40% growth.');
        $this->assertTrue($result['allowed']);
        $this->assertTrue($result['requires_human_review']);
        $codes = array_column($result['findings'], 'code');
        $this->assertContains('generic_filler', $codes);
        $this->assertContains('numeric_claim_requires_evidence', $codes);
    }

    public function test_output_over_word_limit_is_blocked(): void
    {
        $result = app(AntiSlopGuardrail::class)->inspect('one two three four five six seven eight nine ten eleven');
        $this->assertFalse($result['allowed']);
        $this->assertContains('output_too_long', array_column($result['findings'], 'code'));
    }

    public function test_html_tags_do_not_inflate_visible_word_count(): void
    {
        $result = app(AntiSlopGuardrail::class)->inspect('<p>one two three</p>');
        $this->assertSame(3, $result['word_count']);
    }
}
