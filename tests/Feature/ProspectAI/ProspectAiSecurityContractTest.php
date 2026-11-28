<?php

namespace Tests\Feature\ProspectAI;

use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProspectAiSecurityContractTest extends TestCase
{
    public function test_workspace_resolver_class_is_loadable(): void
    {
        $this->assertTrue(class_exists(SalesWorkspace::class));
    }

    /** Every step of the flow is registered: find → audit → proposal → contact → close. */
    public function test_flow_routes_are_registered(): void
    {
        foreach ([
            'overview', 'discovery.index', 'discovery.search', 'leads.index', 'leads.show', 'leads.crawl',
            'leads.competitors.index', 'proposals.generate', 'proposals.upload', 'proposals.edit', 'sales.proposals.print',
            'outreach.index', 'campaigns.index', 'sales.pipeline', 'sales.services.index', 'settings.prospectai',
        ] as $name) {
            $this->assertTrue(Route::has($name), "Expected named route [{$name}] to be registered.");
        }
    }

    public function test_archived_automation_routes_are_gone(): void
    {
        foreach (['prospectai.dashboard', 'prospectai.workflows', 'prospectai.governance', 'crm.index', 'intelligence.index', 'sales.proposals.create'] as $name) {
            $this->assertFalse(Route::has($name), "Archived route [{$name}] should not be registered.");
        }
    }
}
