<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('competitor_sites')) {
            Schema::table('competitor_sites', function (Blueprint $table) {
                if (! Schema::hasColumn('competitor_sites', 'last_scanned_at')) {
                    $table->timestamp('last_scanned_at')->nullable();
                }
                if (! Schema::hasColumn('competitor_sites', 'last_error')) {
                    $table->text('last_error')->nullable();
                }
            });
        }

        if (Schema::hasTable('competitor_snapshots')) {
            Schema::table('competitor_snapshots', function (Blueprint $table) {
                if (! Schema::hasColumn('competitor_snapshots', 'status')) {
                    $table->string('status')->default('completed')->index();
                }
                if (! Schema::hasColumn('competitor_snapshots', 'error_message')) {
                    $table->text('error_message')->nullable();
                }
                if (! Schema::hasColumn('competitor_snapshots', 'page_count')) {
                    $table->unsignedSmallInteger('page_count')->default(1);
                }
                if (! Schema::hasColumn('competitor_snapshots', 'content_hash')) {
                    $table->string('content_hash', 64)->nullable();
                }
            });
        }

        if (! Schema::hasTable('competitor_ai_insights')) {
            Schema::create('competitor_ai_insights', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->string('provider')->nullable();
                $table->string('status')->default('queued')->index();
                $table->jsonb('benchmark_summary')->nullable();
                $table->jsonb('ai_analysis')->nullable();
                $table->jsonb('recommendations')->nullable();
                $table->unsignedTinyInteger('confidence')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
                $table->index(['lead_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competitor_ai_insights');
        if (Schema::hasTable('competitor_snapshots')) {
            Schema::table('competitor_snapshots', function (Blueprint $table) {
                foreach (['status', 'error_message', 'page_count', 'content_hash'] as $column) {
                    if (Schema::hasColumn('competitor_snapshots', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        if (Schema::hasTable('competitor_sites')) {
            Schema::table('competitor_sites', function (Blueprint $table) {
                foreach (['last_scanned_at', 'last_error'] as $column) {
                    if (Schema::hasColumn('competitor_sites', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
