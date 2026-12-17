<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accommodation:
 *   - approval_note: catatan opsional saat menyetujui (terpisah dari rejection_reason, supaya tetap
 *     ada bila permintaan yang sudah disetujui kemudian dibatalkan).
 *   - ticket_message_id: salinan internal note di chat ticket, supaya edit dan hapus ikut ke sana.
 *   - legacy_number: nomor lama (YYXXXXX) sebelum berganti ke RA-YYMMXXXX, dipakai untuk mengenali
 *     balasan atas email yang sudah terlanjur terkirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accommodation_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('accommodation_requests', 'approval_note')) {
                $table->text('approval_note')->nullable()->after('rejection_reason');
            }
            if (!Schema::hasColumn('accommodation_requests', 'legacy_number')) {
                $table->unsignedBigInteger('legacy_number')->nullable()->after('request_number')->index();
            }
        });
        Schema::table('accommodation_messages', function (Blueprint $table) {
            if (!Schema::hasColumn('accommodation_messages', 'ticket_message_id')) {
                $table->unsignedBigInteger('ticket_message_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->dropIndex(['legacy_number']);
            $table->dropColumn(['approval_note', 'legacy_number']);
        });
        Schema::table('accommodation_messages', function (Blueprint $table) {
            $table->dropColumn('ticket_message_id');
        });
    }
};
