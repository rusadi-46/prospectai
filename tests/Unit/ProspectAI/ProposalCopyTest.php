<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Proposals\Services\ProposalCopy;
use PHPUnit\Framework\TestCase;

class ProposalCopyTest extends TestCase
{
    public function test_unknown_locale_falls_back_to_indonesian_and_placeholders_are_filled(): void
    {
        $this->assertSame('id', ProposalCopy::locale('fr'));
        $this->assertStringContainsString('Toko A', ProposalCopy::t('xx', 'title', ['name' => 'Toko A']));
        $this->assertStringContainsString('Proposal', ProposalCopy::t('id', 'title', ['name' => 'X']));
        $this->assertStringContainsString('Proposal', ProposalCopy::t('en', 'title', ['name' => 'X']));
    }

    public function test_every_service_and_finding_has_both_languages(): void
    {
        foreach (['web_development', 'website_redesign', 'seo_geo', 'local_seo', 'analytics_setup', 'maintenance', 'ai_chatbot'] as $key) {
            $id = ProposalCopy::service('id', $key);
            $en = ProposalCopy::service('en', $key);
            $this->assertNotEmpty($id['deliverables']);
            $this->assertCount(count($id['deliverables']), $en['deliverables'], $key);
            $this->assertNotSame($id['name'], $en['name'], $key);
        }
        foreach (['no_pages', 'http_error', 'title', 'meta', 'h1', 'multi_h1', 'canonical', 'alt', 'thin'] as $kind) {
            $this->assertNotNull(ProposalCopy::finding('id', $kind), $kind);
            $this->assertNotNull(ProposalCopy::finding('en', $kind), $kind);
        }
        $this->assertNull(ProposalCopy::service('en', 'unknown_service'));
    }
}
