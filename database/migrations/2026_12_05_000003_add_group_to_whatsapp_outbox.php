<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu kejadian kini bisa dikirim ke beberapa grup: satu baris per kejadian PER GRUP.
 * Unique pindah dari (event_type, source_id) ke (event_type, source_id, target).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_outbox') || Schema::hasColumn('whatsapp_outbox', 'group_name')) {
            return;
        }

        Schema::table('whatsapp_outbox', function (Blueprint $table) {
            $table->string('group_name', 150)->nullable();
            $table->dropUnique(['event_type', 'source_id']);
            $table->unique(['event_type', 'source_id', 'target'], 'whatsapp_outbox_event_group_unique');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('whatsapp_outbox', 'group_name')) {
            return;
        }

        // Unique lama tidak dipasang lagi: baris per grup bisa membuatnya gagal.
        Schema::table('whatsapp_outbox', function (Blueprint $table) {
            $table->dropUnique('whatsapp_outbox_event_group_unique');
            $table->dropColumn('group_name');
        });
    }
};
