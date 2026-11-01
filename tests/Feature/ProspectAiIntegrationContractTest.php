<?php

namespace Tests\Feature;

use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Support\Facades\Route;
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
            'email_campaign_replies', 'lead_intelligence_scores', 'ai_guardrail_events',
            'ai_usage_events', 'prospectai_workflows', 'prospectai_workflow_approvals',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing required ProspectAI table: {$table}");
        }

        $this->assertTrue(Schema::hasColumn('leads', 'workspace_key'));
        $this->assertTrue(Schema::hasColumn('email_campaign_recipients', 'recipient_email'));
        $this->assertTrue(Schema::hasColumn('email_campaign_replies', 'recipient_id'));
        $this->assertTrue(Schema::hasColumn('email_campaign_replies', 'provider_message_id'));
        $this->assertTrue(Schema::hasColumn('lead_intelligence_scores', 'priority_band'));
        $this->assertTrue(Schema::hasColumn('ai_guardrail_events', 'finding_codes'));
    }

    public function test_phase_nine_pages_are_registered_and_resolvable(): void
    {
        foreach ([
            'prospectai.dashboard', 'prospectai.intelligence', 'prospectai.workflows',
            'prospectai.approvals', 'prospectai.governance', 'prospectai.prompts',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Missing route: {$routeName}");
        }
    }
}
