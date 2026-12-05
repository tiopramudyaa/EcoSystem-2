<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Antrean pesan WhatsApp (Fonnte) ke grup helpdesk.
 *
 * Satu kejadian = satu baris. Unique (event_type, source_id) adalah penjaga
 * agar pemindaian tiap menit tidak pernah mengirim kejadian yang sama dua kali.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_outbox')) {
            return;
        }

        Schema::create('whatsapp_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 40);
            $table->unsignedBigInteger('source_id'); // staging_tickets.id atau ticket_message.id
            $table->string('status', 20)->default('pending'); // pending|sending|sent|failed|skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('target', 100)->nullable();
            $table->text('message')->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['event_type', 'source_id']);
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_outbox');
    }
};
