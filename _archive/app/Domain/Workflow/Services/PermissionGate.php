<?php

namespace App\Domain\Workflow\Services;

use Illuminate\Support\Facades\DB;

class PermissionGate
{
    public function allows(?int $userId, string $workspaceKey, string $permission): bool
    {
        if (! $userId) {
            return false;
        }

        return DB::table('prospectai_user_permissions as up')
            ->join('prospectai_permissions as p', 'p.id', '=', 'up.permission_id')
            ->where('up.user_id', $userId)
            ->where('up.workspace_key', $workspaceKey)
            ->where('p.permission_key', $permission)
            ->exists();
    }

    public function authorize(?int $userId, string $workspaceKey, string $permission): void
    {
        abort_unless($this->allows($userId, $workspaceKey, $permission), 403, 'Missing permission: '.$permission);
    }
}
