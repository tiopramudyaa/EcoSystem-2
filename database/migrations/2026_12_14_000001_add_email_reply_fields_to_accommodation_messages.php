<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reply that someone sends by email to an accommodation email is shown in the request's conversation.
 *
 *   sender_name       the name on the email (the sender may have no account, so sender_id can stay empty)
 *   sender_email      the address it came from
 *   email_message_id  the Message-ID of that email, so the same email is never added twice
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_messages')) {
            return;
        }
        Schema::table('accommodation_messages', function (Blueprint $table) {
            if (!Schema::hasColumn('accommodation_messages', 'sender_name')) {
                $table->string('sender_name', 150)->nullable()->after('sender_id');
            }
            if (!Schema::hasColumn('accommodation_messages', 'sender_email')) {
                $table->string('sender_email', 190)->nullable()->after('sender_name');
            }
            if (!Schema::hasColumn('accommodation_messages', 'email_message_id')) {
                $table->string('email_message_id', 255)->nullable()->after('sender_email');
                $table->index('email_message_id', 'acc_msg_email_id_idx');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('accommodation_messages')) {
            return;
        }
        Schema::table('accommodation_messages', function (Blueprint $table) {
            if (Schema::hasColumn('accommodation_messages', 'email_message_id')) {
                $table->dropIndex('acc_msg_email_id_idx');
                $table->dropColumn('email_message_id');
            }
            foreach (['sender_email', 'sender_name'] as $column) {
                if (Schema::hasColumn('accommodation_messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
