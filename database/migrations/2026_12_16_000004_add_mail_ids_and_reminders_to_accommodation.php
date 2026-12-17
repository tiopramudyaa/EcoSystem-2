<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * accommodation_mail_ids: the Message-ID of every accommodation email that has one (the emails sent inside a ticket's
 * conversation), so a reply or a bounce report can be matched even when it does not quote the request number.
 * reminder_sent_at and expiry_reminder_sent_at: when the approvers were reminded, so each reminder goes out once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_mail_ids')) {
            Schema::create('accommodation_mail_ids', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('accommodation_request_id');
                $table->string('message_id', 255)->index();
                $table->string('kind', 20); // request | decision | chat | reminder
                $table->timestamps();

                $table->foreign('accommodation_request_id')->references('id')->on('accommodation_requests')->cascadeOnDelete();
            });
        }

        Schema::table('accommodation_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('accommodation_requests', 'reminder_sent_at')) {
                $table->timestamp('reminder_sent_at')->nullable();
            }
            if (!Schema::hasColumn('accommodation_requests', 'expiry_reminder_sent_at')) {
                $table->timestamp('expiry_reminder_sent_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accommodation_mail_ids');

        foreach (['reminder_sent_at', 'expiry_reminder_sent_at'] as $column) {
            if (Schema::hasColumn('accommodation_requests', $column)) {
                Schema::table('accommodation_requests', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
