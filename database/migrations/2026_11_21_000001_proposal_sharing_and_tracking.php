<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online proposal link with view tracking and a client response (accept / call / question / decline).
 * Events are append-only; the counters on `proposals` are a cache for lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            if (! Schema::hasColumn('proposals', 'share_token')) {
                $table->string('share_token', 64)->nullable()->unique();
                $table->timestamp('shared_at')->nullable();
                $table->unsignedInteger('view_count')->default(0);
                $table->timestamp('first_viewed_at')->nullable();
                $table->timestamp('last_viewed_at')->nullable();
                $table->string('client_response', 20)->nullable();   // accept | call | question | decline
                $table->timestamp('client_responded_at')->nullable();
            }
        });

        if (! Schema::hasTable('proposal_events')) {
            Schema::create('proposal_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
                $table->string('type', 20);                  // viewed | accept | call | question | decline
                $table->string('visitor_hash', 64)->nullable(); // sha256(ip + user agent + app key): counts unique visitors without storing the IP
                $table->string('name', 120)->nullable();
                $table->text('message')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['proposal_id', 'type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_events');
        Schema::table('proposals', function (Blueprint $table) {
            foreach (['share_token', 'shared_at', 'view_count', 'first_viewed_at', 'last_viewed_at', 'client_response', 'client_responded_at'] as $c) {
                if (Schema::hasColumn('proposals', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
