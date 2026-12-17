<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin "Delete Timesheet in Any Status" dicabut. Tombol hapusnya sudah tidak ada di layar Timesheets
 * (hanya Draft yang bisa dihapus, lewat kotak centang di list), jadi izin ini tidak memberi apa pun
 * yang terlihat di Menu Access. Server juga tidak lagi menerimanya: hanya Draft yang bisa dihapus.
 *
 * Baris menu beserta grant-nya ikut terhapus. down() mengembalikannya seperti semula (hanya EC Administrator).
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'timesheet.delete.any-status' => 'Delete Timesheet in Any Status',
    ];

    public function up(): void
    {
        MenuRegistrar::remove(array_keys(self::PERMISSIONS));
    }

    public function down(): void
    {
        MenuRegistrar::register('calendar.timesheets', self::PERMISSIONS, 6);
    }
};
