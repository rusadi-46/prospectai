<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('google_places_usage')) {
            Schema::create('google_places_usage', function (Blueprint $table) {
                $table->id();
                $table->string('period', 7)->unique();   // YYYY-MM in Google's billing timezone (America/Los_Angeles)
                $table->unsignedInteger('requests')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('google_places_usage');
    }
};
