<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Monthly token usage split by AI profile (e.g. "cli:claude-personal", "api:api.openai.com"). The total stays in ai_usage_monthly. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_profiles')) {
            Schema::create('ai_usage_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('period', 7);      // YYYY-MM (UTC)
                $table->string('profile', 120);
                $table->unsignedInteger('requests')->default(0);
                $table->unsignedBigInteger('input_tokens')->default(0);
                $table->unsignedBigInteger('output_tokens')->default(0);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
                $table->unique(['period', 'profile']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_profiles');
    }
};
