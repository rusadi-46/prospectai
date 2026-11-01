<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_intelligence_scores')) {
            Schema::create('lead_intelligence_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->unsignedTinyInteger('score')->default(0);
                $table->string('priority_band', 20)->default('low')->index();
                $table->string('recommended_action', 80)->nullable();
                $table->json('score_breakdown')->nullable();
                $table->json('evidence')->nullable();
                $table->timestamp('scored_at')->nullable();
                $table->timestamps();
                $table->unique(['lead_id', 'workspace_key']);
                $table->index(['workspace_key', 'priority_band', 'score']);
            });
        }

        if (! Schema::hasTable('ai_guardrail_events')) {
            Schema::create('ai_guardrail_events', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_key')->default('internal')->index();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('skill_key', 80)->index();
                $table->string('decision', 30)->index();
                $table->json('finding_codes')->nullable();
                $table->unsignedInteger('input_chars')->default(0);
                $table->unsignedInteger('output_words')->default(0);
                $table->string('provider_model')->nullable();
                $table->timestamps();
                $table->index(['workspace_key', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_guardrail_events');
        Schema::dropIfExists('lead_intelligence_scores');
    }
};
