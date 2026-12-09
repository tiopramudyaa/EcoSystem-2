<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pembatalan sebelumnya disimpan sebagai status 'rejected' dengan decided_via = 'staff'. Sekarang punya status
 * sendiri, 'cancelled'. Kolom status dibuat ENUM('draft','submitted','approved','rejected'), jadi MySQL menolak nilai
 * baru; jadikan teks biasa (seperti kolom kind) supaya status baru tidak perlu mengubah skema lagi. Data lama
 * dipindahkan: yang ditolak lewat pembatalan menjadi 'cancelled'.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_requests')) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE accommodation_requests MODIFY status VARCHAR(20) NOT NULL DEFAULT 'draft'");
        }

        DB::table('accommodation_requests')
            ->where('status', 'rejected')
            ->where('decided_via', 'staff')
            ->update(['status' => 'cancelled']);
    }

    public function down(): void
    {
        if (!Schema::hasTable('accommodation_requests')) {
            return;
        }

        DB::table('accommodation_requests')->where('status', 'cancelled')->update(['status' => 'rejected', 'decided_via' => 'staff']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE accommodation_requests MODIFY status ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft'");
        }
    }
};
