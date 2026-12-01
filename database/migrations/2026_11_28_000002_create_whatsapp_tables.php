<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per pesan: sekaligus antrean (gateway/ekstensi) dan riwayat kontak.
        Schema::create('wa_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20)->index();
            $table->text('message');
            $table->string('template_key', 40)->nullable();
            $table->string('driver', 20);          // manual | gateway | browser
            $table->string('status', 20)->index(); // lihat WaMessage::STATUSES
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('response', 500)->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('claimed_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        // Nomor yang meminta berhenti dihubungi.
        Schema::create('wa_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_suppressions');
        Schema::dropIfExists('wa_messages');
    }
};
