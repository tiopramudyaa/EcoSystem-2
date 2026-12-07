<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiap penerima di To mendapat tautan Approve atau Reject sendiri, jadi saat tautan dipakai sistem
 * sudah tahu siapa yang membalas (alamat emailnya) dan penerima tidak perlu mengetik nama.
 * Hanya hash token yang disimpan; token asli hanya ada di email. Tautan dibuat ulang tiap email
 * dikirim, jadi tautan lama langsung mati. Kolom decision_token_hash di permintaan (satu token
 * bersama, dari migrasi 000006) tidak dipakai lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_reply_links')) {
            Schema::create('accommodation_reply_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('accommodation_request_id');
                $table->string('email', 190);
                $table->string('token_hash', 64)->unique();
                $table->timestamps();

                $table->foreign('accommodation_request_id')->references('id')->on('accommodation_requests')->cascadeOnDelete();
                $table->index('accommodation_request_id');
            });
        }

        if (Schema::hasTable('accommodation_requests') && Schema::hasColumn('accommodation_requests', 'decision_token_hash')) {
            Schema::table('accommodation_requests', function (Blueprint $table) {
                $table->dropIndex(['decision_token_hash']);
                $table->dropColumn('decision_token_hash');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accommodation_reply_links');

        if (Schema::hasTable('accommodation_requests') && !Schema::hasColumn('accommodation_requests', 'decision_token_hash')) {
            Schema::table('accommodation_requests', function (Blueprint $table) {
                $table->string('decision_token_hash', 64)->nullable()->after('email_attempts')->index();
            });
        }
    }
};
