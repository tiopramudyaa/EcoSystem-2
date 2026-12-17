<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor permintaan menjadi RA-YYMMXXXX: tahun, bulan, dan urutan empat digit per bulan. Yang disimpan
 * hanya angkanya (YYMMXXXX); "RA-" ditambahkan saat ditampilkan. Nomor lama dipindah ke legacy_number.
 *
 * Nomor lama 7 digit dan nomor baru 8 digit, jadi keduanya tidak pernah bertabrakan, dan baris yang
 * sudah berformat baru dibiarkan (aman dijalankan ulang). Termasuk baris yang sudah dihapus, supaya
 * nomornya tidak dipakai ulang.
 */
return new class extends Migration
{
    private const FIRST_NEW = 10000000;

    public function up(): void
    {
        DB::transaction(function () {
            $rows = DB::table('accommodation_requests')->where('request_number', '<', self::FIRST_NEW)
                ->orderBy('created_at')->orderBy('id')->get(['id', 'request_number', 'created_at']);
            $last = [];
            foreach ($rows as $row) {
                $base = (int) ($row->created_at ? Carbon::parse($row->created_at) : now())->format('ym') * 10000;
                $last[$base] ??= (int) DB::table('accommodation_requests')
                    ->whereBetween('request_number', [$base + 1, $base + 9999])->max('request_number') ?: $base;

                DB::table('accommodation_requests')->where('id', $row->id)->update([
                    'legacy_number'  => $row->request_number,
                    'request_number' => ++$last[$base],
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('accommodation_requests')->whereNotNull('legacy_number')
            ->update(['request_number' => DB::raw('legacy_number'), 'legacy_number' => null]);
    }
};
