<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('slug')->unique();
            $table->string('category')->nullable();
            $table->text('website_url')->nullable();
            $table->string('domain')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('Indonesia');
            $table->string('source')->default('manual');
            $table->string('source_external_id')->nullable();
            $table->decimal('business_rating', 3, 2)->nullable();
            $table->unsignedSmallInteger('lead_score')->default(0);
            $table->string('score_band')->default('unscored');
            $table->string('status')->default('new')->index();
            $table->timestamp('last_crawled_at')->nullable();
            $table->jsonb('source_metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['source', 'source_external_id']);
        });

        Schema::create('lead_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('email');
            $table->string('contact_type')->default('business');
            $table->string('verification_status')->default('unverified');
            $table->text('source_url')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['email', 'verification_status']);
        });

        Schema::create('crawl_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('queued')->index();
            $table->unsignedInteger('pages_crawled')->default(0);
            $table->text('error_message')->nullable();
            $table->jsonb('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('crawl_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_run_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('title')->nullable();
            $table->text('meta_description')->nullable();
            $table->string('canonical_url')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->jsonb('headings')->nullable();
            $table->jsonb('links')->nullable();
            $table->jsonb('images')->nullable();
            $table->jsonb('structured_data')->nullable();
            $table->timestamps();
            $table->unique(['crawl_run_id', 'url']);
        });

        Schema::create('website_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('crawl_run_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('overall_score')->default(0);
            $table->jsonb('scores')->nullable();
            $table->jsonb('summary')->nullable();
            $table->timestamp('audited_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_audit_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->string('severity')->default('info');
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('evidence')->nullable();
            $table->text('recommendation')->nullable();
            $table->timestamps();
        });

        Schema::create('opportunity_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_audit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->default('claude');
            $table->string('model')->nullable();
            $table->jsonb('analysis');
            $table->text('business_summary')->nullable();
            $table->unsignedSmallInteger('confidence')->default(0);
            $table->timestamps();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('proposal_number')->unique();
            $table->string('title');
            $table->unsignedInteger('version')->default(1);
            $table->jsonb('content');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('currency', 3)->default('IDR');
            $table->string('status')->default('draft')->index();
            $table->string('pdf_path')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('proposal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->string('service_name');
            $table->text('description')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient_email');
            $table->string('subject');
            $table->longText('body');
            $table->string('status')->default('draft')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->jsonb('provider_metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason')->default('opt_out');
            $table->timestamp('suppressed_at');
            $table->timestamps();
        });

        Schema::create('prospectai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->jsonb('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'prospectai_settings', 'email_suppressions', 'crm_activities',
            'outreach_messages', 'proposal_items', 'proposals',
            'opportunity_analyses', 'audit_findings', 'website_audits',
            'crawl_pages', 'crawl_runs', 'lead_contacts', 'leads',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
