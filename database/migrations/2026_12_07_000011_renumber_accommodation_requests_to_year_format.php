<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor permintaan berubah dari urutan 3000001 dan seterusnya menjadi YYXXXXX (dua digit tahun dan
 * urutan lima digit, mulai 00001 tiap tahun). Permintaan yang sudah ada diberi nomor baru menurut
 * tahun pembuatannya, berurutan menurut id. Baris yang sudah dihapus ikut, supaya nomor tidak dipakai ulang.
 *
 * Fitur ini belum dipakai di produksi saat migrasi ini dibuat, jadi semua baris yang ada masih berformat lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accommodation_requests')) {
            return;
        }

        DB::transaction(function () {
            $rows = DB::table('accommodation_requests')->orderBy('id')->get(['id', 'created_at']);
            if ($rows->isEmpty()) {
                return;
            }

            // Pindahkan dulu ke rentang sementara supaya nomor baru tidak bertabrakan dengan yang lama.
            DB::table('accommodation_requests')->update(['request_number' => DB::raw('request_number + 9000000000')]);

            $counters = [];
            foreach ($rows as $row) {
                $year = (int) date('y', strtotime((string) ($row->created_at ?: 'now')));
                $counters[$year] = ($counters[$year] ?? 0) + 1;
                DB::table('accommodation_requests')->where('id', $row->id)->update(['request_number' => $year * 100000 + $counters[$year]]);
            }
        });
    }

    public function down(): void
    {
        // Nomor lama tidak disimpan, jadi tidak ada yang dikembalikan.
    }
};
