<?php

namespace Tests\Feature\ProspectAI;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProspectAiSecurityContractTest extends TestCase
{
    public function test_workspace_resolver_class_is_loadable(): void
    {
        $this->assertTrue(class_exists(SalesWorkspace::class));
    }

    public function test_protected_application_routes_are_registered(): void
    {
        foreach ([
            'prospectai.dashboard', 'prospectai.intelligence', 'prospectai.workflows',
            'prospectai.approvals', 'prospectai.governance', 'prospectai.prompts',
        ] as $name) {
            $this->assertTrue(Route::has($name), "Expected named route [{$name}] to be registered.");
        }
    }

    public function test_permission_gate_fails_closed_for_guest(): void
    {
        $this->assertFalse(app(PermissionGate::class)->allows(null, 'tenant-other', 'workflow.approve'));
    }
}
