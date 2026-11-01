<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_monthly')) {
            Schema::create('ai_usage_monthly', function (Blueprint $table) {
                $table->id();
                $table->string('period', 7)->unique();     // YYYY-MM (UTC)
                $table->unsignedInteger('requests')->default(0);
                $table->unsignedBigInteger('input_tokens')->default(0);
                $table->unsignedBigInteger('output_tokens')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('opportunity_analyses') && ! Schema::hasColumn('opportunity_analyses', 'input_hash')) {
            Schema::table('opportunity_analyses', function (Blueprint $table) {
                $table->string('input_hash', 64)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('opportunity_analyses') && Schema::hasColumn('opportunity_analyses', 'input_hash')) {
            Schema::table('opportunity_analyses', fn (Blueprint $table) => $table->dropColumn('input_hash'));
        }
        Schema::dropIfExists('ai_usage_monthly');
    }
};
