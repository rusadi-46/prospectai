<?php

namespace App\Console\Commands;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProspectAiGrantPermissions extends Command
{
    protected $signature = 'prospectai:grant-permissions {email : User email} {--revoke : Remove instead of grant}';

    protected $description = 'Grant (or revoke) all ProspectAI workflow permissions for the internal workspace. Default-deny otherwise.';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $workspace = SalesWorkspace::INTERNAL;
        $ids = DB::table('prospectai_permissions')->pluck('id');

        if ($this->option('revoke')) {
            DB::table('prospectai_user_permissions')->where('user_id', $user->id)->where('workspace_key', $workspace)->delete();
            $this->info("Revoked all permissions for {$user->email}.");

            return self::SUCCESS;
        }

        foreach ($ids as $id) {
            DB::table('prospectai_user_permissions')->updateOrInsert(
                ['user_id' => $user->id, 'permission_id' => $id, 'workspace_key' => $workspace],
                ['granted_by' => $user->id, 'created_at' => now(), 'updated_at' => now()],
            );
        }
        $this->info("Granted {$ids->count()} permissions to {$user->email} in workspace '{$workspace}'.");

        return self::SUCCESS;
    }
}
