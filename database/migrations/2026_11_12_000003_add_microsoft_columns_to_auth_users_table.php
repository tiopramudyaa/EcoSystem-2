<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Login dengan Microsoft (Microsoft Entra ID / akun M365, termasuk yang dipakai
 * di Teams).
 *
 * microsoft_oid = object id akun di tenant (klaim `oid`). Inilah pengenal yang
 * dipercaya saat login berikutnya, BUKAN email: email bisa berganti, oid tidak.
 * microsoft_email hanya untuk ditampilkan di Settings > Security.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Each column is checked first: a database that already ran the earlier HCM
        // Microsoft 365 migration has microsoft_oid and microsoft_email.
        Schema::table('auth_users', function (Blueprint $table) {
            if (! Schema::hasColumn('auth_users', 'microsoft_oid')) {
                $table->string('microsoft_oid', 64)->nullable()->unique();
            }
            if (! Schema::hasColumn('auth_users', 'microsoft_email')) {
                $table->string('microsoft_email')->nullable();
            }
            if (! Schema::hasColumn('auth_users', 'microsoft_linked_at')) {
                $table->timestamp('microsoft_linked_at')->nullable();
            }
        });

        // The earlier HCM migration called this column microsoft_connected_at.
        if (Schema::hasColumn('auth_users', 'microsoft_connected_at')) {
            DB::statement('UPDATE auth_users SET microsoft_linked_at = microsoft_connected_at WHERE microsoft_linked_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::table('auth_users', function (Blueprint $table) {
            $table->dropUnique(['microsoft_oid']);
            $table->dropColumn(['microsoft_oid', 'microsoft_email', 'microsoft_linked_at']);
        });
    }
};
