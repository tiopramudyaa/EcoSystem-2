<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which addresses already got the request email. When a send fails halfway, sending again only goes to the
 * addresses that did not get it, and the links of those that did stay valid ('copy' = the CC and BCC copy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_requests') || Schema::hasColumn('accommodation_requests', 'email_sent_to')) {
            return;
        }
        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->json('email_sent_to')->nullable()->after('email_error');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('accommodation_requests') && Schema::hasColumn('accommodation_requests', 'email_sent_to')) {
            Schema::table('accommodation_requests', function (Blueprint $table) {
                $table->dropColumn('email_sent_to');
            });
        }
    }
};
