<?php

namespace Tests\Feature;

use App\Domain\Campaigns\Services\ReplyClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_reply_classifier_detects_unsubscribe_and_interest(): void
    {
        $classifier = app(ReplyClassifier::class);
        $this->assertSame('unsubscribe', $classifier->classify('', 'Please unsubscribe me.'));
        $this->assertSame('interested', $classifier->classify('Re: proposal', 'I am interested, please send details.'));
    }

    public function test_campaign_draft_service_creates_draft_not_approved_message(): void
    {
        $this->markTestSkipped('Requires the complete ProspectAI lead/audit fixtures from the installed project.');
    }

    public function test_outbound_message_requires_approval_before_send(): void
    {
        $this->markTestSkipped('Sender integration test requires campaign, recipient, suppression and mail fixtures.');
    }
}
