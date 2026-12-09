<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "To" menjadi daftar alamat (seperti To pada ticket) supaya satu alamat bisa dipindah antara To dan CC.
 *
 * accommodation_requests.to_email (satu alamat) diganti accommodation_requests.to_emails (json).
 * Isi lama disalin: satu alamat menjadi daftar berisi satu alamat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_requests') || Schema::hasColumn('accommodation_requests', 'to_emails')) {
            return;
        }

        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->json('to_emails')->nullable()->after('notes');
        });

        DB::table('accommodation_requests')->orderBy('id')->each(function ($row) {
            DB::table('accommodation_requests')->where('id', $row->id)->update([
                'to_emails' => json_encode($row->to_email ? [strtolower(trim($row->to_email))] : []),
            ]);
        });

        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->dropColumn('to_email');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('accommodation_requests') || !Schema::hasColumn('accommodation_requests', 'to_emails')) {
            return;
        }

        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->string('to_email')->nullable()->after('notes');
        });

        DB::table('accommodation_requests')->orderBy('id')->each(function ($row) {
            $list = json_decode((string) $row->to_emails, true) ?: [];
            DB::table('accommodation_requests')->where('id', $row->id)->update(['to_email' => $list[0] ?? '']);
        });

        Schema::table('accommodation_requests', function (Blueprint $table) {
            $table->dropColumn('to_emails');
        });
    }
};
