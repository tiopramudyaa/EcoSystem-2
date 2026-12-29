<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Group chat tiket dihapus dari Teams saat tiketnya Closed/Cancelled dan
 * dipulihkan saat tiketnya dibuka lagi (teams:cleanup-chats).
 *
 * Barisnya TIDAK dihapus: chat_id tetap dibutuhkan untuk memulihkan chat lewat
 * undoSoftDelete, dan ticket_message_teams merujuk chat_id yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_teams_chat', function (Blueprint $table) {
            // Diisi saat chat berhasil dihapus dari Teams; NULL = chat masih ada.
            $table->timestamp('chat_deleted_at')->nullable()->after('poll_failures');
            // Galat terakhir hapus/pulihkan, supaya kegagalan terlihat sebagai data.
            $table->string('lifecycle_error', 500)->nullable()->after('chat_deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_teams_chat', function (Blueprint $table) {
            $table->dropColumn(['chat_deleted_at', 'lifecycle_error']);
        });
    }
};
