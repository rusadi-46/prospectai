<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gambar lampiran pesan (path di disk privat); null = pesan teks biasa.
        Schema::table('wa_messages', function (Blueprint $table) {
            $table->string('media_path')->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('wa_messages', function (Blueprint $table) {
            $table->dropColumn('media_path');
        });
    }
};
