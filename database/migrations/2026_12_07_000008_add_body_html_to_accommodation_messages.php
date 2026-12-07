<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat Accommodation memakai editor teks kaya (tebal, miring, daftar, tautan, warna) seperti balasan ticket.
 *
 *   body_html   HTML hasil editor yang SUDAH disaring (MessageHtmlSanitizerService). Kosong untuk pesan
 *               lama dan catatan sistem, yang tetap teks biasa.
 *
 * Kolom body tetap berisi versi teks biasa dari pesan yang sama: dipakai untuk notifikasi, batas 2000
 * karakter, dan sebagai cadangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accommodation_messages') && !Schema::hasColumn('accommodation_messages', 'body_html')) {
            Schema::table('accommodation_messages', function (Blueprint $table) {
                $table->mediumText('body_html')->nullable()->after('body');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('accommodation_messages') && Schema::hasColumn('accommodation_messages', 'body_html')) {
            Schema::table('accommodation_messages', function (Blueprint $table) {
                $table->dropColumn('body_html');
            });
        }
    }
};
