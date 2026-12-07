<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * accommodation_messages.kind dibuat sebagai ENUM('message','event'), sehingga internal note
 * ('note') ditolak MySQL ("Data truncated for column 'kind'"). Jadikan kolom teks biasa supaya jenis
 * baru tidak perlu mengubah skema lagi. Nilai yang sudah ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_messages') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE accommodation_messages MODIFY kind VARCHAR(20) NOT NULL DEFAULT 'message'");
    }

    public function down(): void
    {
        if (!Schema::hasTable('accommodation_messages') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::table('accommodation_messages')->where('kind', 'note')->update(['kind' => 'message']);
        DB::statement("ALTER TABLE accommodation_messages MODIFY kind ENUM('message','event') NOT NULL DEFAULT 'message'");
    }
};
