<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospectai_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('permission_key', 100)->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('prospectai_user_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('prospectai_permissions')->cascadeOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'permission_id', 'workspace_key'], 'pa_user_permission_unique');
        });

        Schema::create('prospectai_workflows', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->json('settings')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_key', 'status']);
        });

        Schema::create('prospectai_workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained('prospectai_workflows')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('skill_key', 100);
            $table->json('input_mapping')->nullable();
            $table->json('provider_candidates')->nullable();
            $table->boolean('requires_approval')->default(true);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['workflow_id', 'position']);
        });

        Schema::create('prospectai_workflow_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained('prospectai_workflows')->cascadeOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('queued')->index();
            $table->json('input_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_key', 'created_at']);
        });

        Schema::create('prospectai_workflow_step_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_run_id')->constrained('prospectai_workflow_runs')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->constrained('prospectai_workflow_steps')->cascadeOnDelete();
            $table->string('status', 30)->default('pending');
            $table->string('provider_key', 80)->nullable();
            $table->json('output_payload')->nullable();
            $table->json('guardrail_findings')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['workflow_run_id', 'workflow_step_id']);
        });

        Schema::create('prospectai_workflow_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_run_id')->constrained('prospectai_workflow_runs')->cascadeOnDelete();
            $table->foreignId('workflow_step_run_id')->constrained('prospectai_workflow_step_runs')->cascadeOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique('workflow_step_run_id');
        });

        Schema::create('prospectai_prompt_versions', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('prompt_key', 100)->index();
            $table->unsignedInteger('version');
            $table->text('system_prompt');
            $table->json('metadata')->nullable();
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_key', 'prompt_key', 'version']);
        });

        Schema::create('prospectai_workspace_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_key')->unique();
            $table->decimal('monthly_limit', 12, 4)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        $now = now();
        foreach ([
            'workflow.view' => 'View workflows and runs',
            'workflow.manage' => 'Create and edit workflows',
            'workflow.execute' => 'Execute workflows',
            'workflow.review' => 'Review workflow outputs',
            'workflow.approve' => 'Approve or reject workflow outputs',
            'prompt.manage' => 'Create and activate prompt versions',
            'budget.manage' => 'Configure workspace AI budget',
        ] as $key => $description) {
            DB::table('prospectai_permissions')->insert([
                'permission_key' => $key,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prospectai_workspace_budgets');
        Schema::dropIfExists('prospectai_prompt_versions');
        Schema::dropIfExists('prospectai_workflow_approvals');
        Schema::dropIfExists('prospectai_workflow_step_runs');
        Schema::dropIfExists('prospectai_workflow_runs');
        Schema::dropIfExists('prospectai_workflow_steps');
        Schema::dropIfExists('prospectai_workflows');
        Schema::dropIfExists('prospectai_user_permissions');
        Schema::dropIfExists('prospectai_permissions');
    }
};
