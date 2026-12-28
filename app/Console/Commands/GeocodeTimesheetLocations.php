<?php

namespace App\Console\Commands;

use App\Services\ReverseGeocodingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Isi alamat (dan kota) dari titik GPS timesheet yang baru dibuat.
 *
 * Pencarian alamat memanggil layanan luar yang bisa memakan beberapa detik, jadi
 * tidak dilakukan saat timesheet disimpan: simpan langsung selesai, lalu command
 * ini melengkapi alamatnya dalam hitungan menit. Dijadwalkan tiap menit.
 */
class GeocodeTimesheetLocations extends Command
{
    protected $signature = 'timesheets:geocode-missing {--limit=20 : Jumlah entri paling banyak per jalan}';

    protected $description = 'Isi alamat dari titik GPS timesheet yang belum punya alamat';

    public function handle(ReverseGeocodingService $geocoder): int
    {
        $rows = DB::table('timesheets')
            ->whereNotNull('gps_latitude')->whereNotNull('gps_longitude')
            ->whereNull('gps_address')->whereNull('deleted_at')
            ->where('gps_captured_at', '>=', now()->subDays(3)) // yang gagal terus tidak dicoba selamanya
            ->orderByDesc('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get(['id', 'gps_latitude', 'gps_longitude']);

        $done = 0;
        foreach ($rows as $i => $row) {
            if ($i > 0) {
                usleep(1100000); // kebijakan layanan: paling banyak sekitar 1 permintaan per detik
            }
            $address = $geocoder->reverse((float) $row->gps_latitude, (float) $row->gps_longitude);
            if ($address) {
                // Query builder: tidak mengubah updated_at dan tidak masuk Audit Log (kolom isian sistem).
                DB::table('timesheets')->where('id', $row->id)->whereNull('gps_address')->update(['gps_address' => $address]);
                $done++;
            }
        }
        $this->info("Alamat terisi: {$done} dari {$rows->count()} entri.");

        return self::SUCCESS;
    }
}
