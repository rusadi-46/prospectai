<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_campaign_replies', function (Blueprint $table) {
            if (! Schema::hasColumn('email_campaign_replies', 'provider_message_id')) {
                $table->string('provider_message_id')->nullable()->unique();
            }
            if (! Schema::hasColumn('email_campaign_replies', 'ai_summary')) {
                $table->text('ai_summary')->nullable();
            }
            if (! Schema::hasColumn('email_campaign_replies', 'ai_suggested_action')) {
                $table->string('ai_suggested_action', 80)->nullable();
            }
            if (! Schema::hasColumn('email_campaign_replies', 'ai_confidence')) {
                $table->decimal('ai_confidence', 5, 4)->nullable();
            }
            if (! Schema::hasColumn('email_campaign_replies', 'received_at')) {
                $table->timestampTz('received_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_campaign_replies', function (Blueprint $table) {
            foreach (['provider_message_id', 'ai_summary', 'ai_suggested_action', 'ai_confidence', 'received_at'] as $column) {
                if (Schema::hasColumn('email_campaign_replies', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
