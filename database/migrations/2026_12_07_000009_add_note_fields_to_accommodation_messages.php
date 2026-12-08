<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Percakapan Accommodation dibuat seperti balasan ticket: pesan dikirim lewat email ke To, CC, dan BCC,
 * atau ditulis sebagai internal note (hanya di aplikasi). Note bisa dibalas, diedit, dan dihapus.
 *
 *   kind         message = dikirim lewat email (atau pesan lama), note = internal note, event = catatan sistem
 *   reply_to_id  pesan yang dibalas (kutipan di bubble)
 *   edited_at    kapan note terakhir diedit
 *   is_deleted   note yang dihapus (isinya disembunyikan, barisnya tetap ada)
 *   recipients   {to, cc, bcc} yang menerima email pesan itu
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_messages')) {
            return;
        }
        Schema::table('accommodation_messages', function (Blueprint $table) {
            if (!Schema::hasColumn('accommodation_messages', 'reply_to_id')) {
                $table->unsignedBigInteger('reply_to_id')->nullable()->after('sender_id');
            }
            if (!Schema::hasColumn('accommodation_messages', 'edited_at')) {
                $table->timestamp('edited_at')->nullable()->after('body_html');
            }
            if (!Schema::hasColumn('accommodation_messages', 'is_deleted')) {
                $table->boolean('is_deleted')->default(false)->after('edited_at');
            }
            if (!Schema::hasColumn('accommodation_messages', 'recipients')) {
                $table->json('recipients')->nullable()->after('is_deleted');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('accommodation_messages')) {
            return;
        }
        Schema::table('accommodation_messages', function (Blueprint $table) {
            foreach (['reply_to_id', 'edited_at', 'is_deleted', 'recipients'] as $column) {
                if (Schema::hasColumn('accommodation_messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
