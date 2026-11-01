<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'workspace_key')) {
            Schema::table('leads', fn (Blueprint $table) => $table->string('workspace_key')->default('internal')->index());
        }

        if (! Schema::hasColumn('crawl_pages', 'technology_signals')) {
            Schema::table('crawl_pages', fn (Blueprint $table) => $table->jsonb('technology_signals')->nullable());
        }

        Schema::create('lead_technology_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->jsonb('cms')->nullable();
            $table->jsonb('frameworks')->nullable();
            $table->jsonb('analytics')->nullable();
            $table->jsonb('hosting_signals')->nullable();
            $table->jsonb('marketing_tools')->nullable();
            $table->jsonb('evidence')->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->timestamp('detected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lighthouse_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crawl_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('strategy')->default('mobile');
            $table->string('status')->default('queued')->index();
            $table->jsonb('scores')->nullable();
            $table->jsonb('metrics')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['lead_id', 'created_at']);
        });

        Schema::create('opportunity_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_audit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('service_key')->index();
            $table->string('priority')->default('medium');
            $table->unsignedTinyInteger('opportunity_score')->default(0);
            $table->string('title');
            $table->text('reason')->nullable();
            $table->jsonb('evidence')->nullable();
            $table->string('status')->default('suggested')->index();
            $table->timestamps();
            $table->index(['lead_id', 'service_key']);
        });

        Schema::create('competitor_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('workspace_key')->default('internal')->index();
            $table->string('name');
            $table->text('website_url');
            $table->string('domain')->index();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('competitor_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competitor_site_id')->constrained()->cascadeOnDelete();
            $table->jsonb('signals')->nullable();
            $table->unsignedSmallInteger('seo_score')->nullable();
            $table->jsonb('technology_signals')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitor_snapshots');
        Schema::dropIfExists('competitor_sites');
        Schema::dropIfExists('opportunity_recommendations');
        Schema::dropIfExists('lighthouse_reports');
        Schema::dropIfExists('lead_technology_profiles');
        if (Schema::hasColumn('crawl_pages', 'technology_signals')) {
            Schema::table('crawl_pages', fn (Blueprint $table) => $table->dropColumn('technology_signals'));
        }
        if (Schema::hasColumn('leads', 'workspace_key')) {
            Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('workspace_key'));
        }
    }
};
