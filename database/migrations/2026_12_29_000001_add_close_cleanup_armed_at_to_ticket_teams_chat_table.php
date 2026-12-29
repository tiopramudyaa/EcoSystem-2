<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus chat saat tiket ditutup hanya berlaku untuk tiket yang ditutup SETELAH
 * fitur dinyalakan (keputusan 29 Des 2026). Chat tiket yang sudah Closed
 * sebelumnya dibiarkan.
 *
 * Tiket tidak punya kolom tanggal tutup, dan statusnya ditulis dari beberapa
 * jalur (termasuk JARVIES langsung ke DB), jadi patokannya pengamatan:
 * teams:cleanup-chats mengisi kolom ini untuk chat yang tiketnya terlihat
 * masih terbuka. Hanya chat yang sudah terisi yang boleh dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_teams_chat', function (Blueprint $table) {
            // Pertama kali tiketnya terlihat terbuka saat fitur aktif; NULL = jangan dihapus.
            $table->timestamp('close_cleanup_armed_at')->nullable()->after('lifecycle_error');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_teams_chat', function (Blueprint $table) {
            $table->dropColumn('close_cleanup_armed_at');
        });
    }
};
