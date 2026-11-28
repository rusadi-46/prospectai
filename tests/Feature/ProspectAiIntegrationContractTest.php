<?php

namespace Tests\Feature;

use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProspectAiIntegrationContractTest extends TestCase
{
    public function test_cross_phase_model_and_workspace_classes_resolve(): void
    {
        $this->assertTrue(class_exists(SalesWorkspace::class));
        $this->assertTrue(class_exists(EmailCampaign::class));
        $this->assertTrue(class_exists(EmailCampaignRecipient::class));
        $this->assertTrue(class_exists(OutreachMessage::class));
    }

    public function test_required_cross_phase_tables_and_columns_exist(): void
    {
        foreach ([
            'leads', 'sales_deals', 'email_campaigns', 'email_campaign_recipients',
            'email_campaign_replies', 'lead_intelligence_scores', 'ai_usage_monthly', 'ai_usage_profiles', 'ai_usage_windows',
            'opportunity_analyses', 'proposals', 'service_catalog',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing required ProspectAI table: {$table}");
        }

        $this->assertTrue(Schema::hasColumn('leads', 'workspace_key'));
        $this->assertTrue(Schema::hasColumn('email_campaign_recipients', 'recipient_email'));
        $this->assertTrue(Schema::hasColumn('email_campaign_replies', 'recipient_id'));
        $this->assertTrue(Schema::hasColumn('email_campaign_replies', 'provider_message_id'));
        $this->assertTrue(Schema::hasColumn('lead_intelligence_scores', 'priority_band'));
        $this->assertTrue(Schema::hasColumn('opportunity_analyses', 'input_hash'));
    }
}
