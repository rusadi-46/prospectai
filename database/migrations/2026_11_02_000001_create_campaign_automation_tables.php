<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_campaigns')) {
            Schema::create('email_campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('workspace_key')->default('internal')->index();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('status')->default('draft')->index();
                $table->string('sender_name')->nullable();
                $table->string('sender_email')->nullable();
                $table->string('reply_to')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('paused_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_campaign_steps')) {
            Schema::create('email_campaign_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
                $table->unsignedSmallInteger('step_number');
                $table->unsignedSmallInteger('delay_days')->default(0);
                $table->string('subject_template');
                $table->longText('body_template');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['campaign_id', 'step_number']);
            });
        }

        if (! Schema::hasTable('email_campaign_recipients')) {
            Schema::create('email_campaign_recipients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->string('recipient_email');
                $table->string('status')->default('active')->index();
                $table->unsignedSmallInteger('current_step')->default(0);
                $table->timestamp('last_sent_at')->nullable();
                $table->timestamp('replied_at')->nullable();
                $table->timestamp('opted_out_at')->nullable();
                $table->timestamps();
                $table->unique(['campaign_id', 'lead_id']);
                $table->index(['workspace_key', 'status']);
            });
        }

        if (! Schema::hasTable('email_campaign_replies')) {
            Schema::create('email_campaign_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
                $table->foreignId('recipient_id')->constrained('email_campaign_recipients')->cascadeOnDelete();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('workspace_key')->default('internal')->index();
                $table->text('from_email');
                $table->string('subject')->nullable();
                $table->longText('body');
                $table->string('classification')->default('unknown')->index();
                $table->string('classification_method')->default('rules');
                $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('received_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('outreach_messages')) {
            Schema::table('outreach_messages', function (Blueprint $table) {
                if (! Schema::hasColumn('outreach_messages', 'workspace_key')) {
                    $table->string('workspace_key')->default('internal')->index();
                }
                if (! Schema::hasColumn('outreach_messages', 'campaign_id')) {
                    $table->foreignId('campaign_id')->nullable()->constrained('email_campaigns')->nullOnDelete();
                }
                if (! Schema::hasColumn('outreach_messages', 'campaign_step_id')) {
                    $table->foreignId('campaign_step_id')->nullable()->constrained('email_campaign_steps')->nullOnDelete();
                }
                if (! Schema::hasColumn('outreach_messages', 'campaign_recipient_id')) {
                    $table->foreignId('campaign_recipient_id')->nullable()->constrained('email_campaign_recipients')->nullOnDelete();
                }
                if (! Schema::hasColumn('outreach_messages', 'last_error')) {
                    $table->text('last_error')->nullable();
                }
                if (! Schema::hasColumn('outreach_messages', 'sending_at')) {
                    $table->timestamp('sending_at')->nullable();
                }
                if (! Schema::hasColumn('outreach_messages', 'rejected_at')) {
                    $table->timestamp('rejected_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('outreach_messages')) {
            Schema::table('outreach_messages', function (Blueprint $table) {
                foreach (['campaign_id', 'campaign_step_id', 'campaign_recipient_id'] as $column) {
                    if (Schema::hasColumn('outreach_messages', $column)) {
                        $table->dropConstrainedForeignId($column);
                    }
                }
                foreach (['workspace_key', 'last_error', 'sending_at', 'rejected_at'] as $column) {
                    if (Schema::hasColumn('outreach_messages', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        Schema::dropIfExists('email_campaign_replies');
        Schema::dropIfExists('email_campaign_recipients');
        Schema::dropIfExists('email_campaign_steps');
        Schema::dropIfExists('email_campaigns');
    }
};
