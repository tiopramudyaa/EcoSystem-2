<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Percakapan pada satu permintaan Accommodation (tampilan chat seperti ticket).
 *
 * kind = message : tulisan pemohon atau approver.
 * kind = event   : catatan sistem (diajukan, disetujui, ditolak, email terkirim atau gagal).
 *                  sender_id berisi pelaku bila ada, kosong untuk kejadian sistem.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accommodation_messages')) {
            return;
        }

        Schema::create('accommodation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_request_id')->constrained('accommodation_requests')->cascadeOnDelete();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->enum('kind', ['message', 'event'])->default('message');
            $table->text('body');
            $table->timestamps();

            $table->index(['accommodation_request_id', 'id'], 'acc_msg_request_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accommodation_messages');
    }
};
