<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_events')) {
            Schema::create('ai_usage_events', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_key')->default('internal')->index();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('skill_key', 100)->index();
                $table->string('provider', 60)->default('openai-compatible');
                $table->string('model', 120)->nullable();
                $table->unsignedInteger('input_tokens')->default(0);
                $table->unsignedInteger('output_tokens')->default(0);
                $table->decimal('estimated_cost', 14, 8)->nullable();
                $table->string('request_id', 120)->nullable();
                $table->timestamps();
                $table->index(['workspace_key', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_events');
    }
};
