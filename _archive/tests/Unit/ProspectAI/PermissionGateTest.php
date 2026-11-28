<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Workflow\Services\PermissionGate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PermissionGateTest extends TestCase
{
    public function test_guest_never_has_a_permission(): void
    {
        $this->assertFalse(app(PermissionGate::class)->allows(null, 'workspace-a', 'workflow.execute'));
    }

    public function test_authorize_rejects_guest_with_forbidden_response(): void
    {
        $this->expectException(HttpException::class);
        app(PermissionGate::class)->authorize(null, 'workspace-a', 'workflow.execute');
    }
}
