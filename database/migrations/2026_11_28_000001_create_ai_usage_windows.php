<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Current 5-hour and weekly token windows that AiGate enforces: one row per window, restarted once it has ended. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_windows')) {
            Schema::create('ai_usage_windows', function (Blueprint $table) {
                $table->id();
                $table->string('window_key', 20)->unique();   // five_hour | week
                $table->timestamp('starts_at');               // first request of the current window
                $table->unsignedInteger('requests')->default(0);
                $table->unsignedBigInteger('input_tokens')->default(0);
                $table->unsignedBigInteger('output_tokens')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_windows');
    }
};
