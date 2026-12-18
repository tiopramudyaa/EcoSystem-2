<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin tanda tangan milik sendiri, di bawah My Profile > Basic Data dan terpisah dari
 * Update Basic Data. Sesuai aturan baku MenuRegistrar semuanya nonaktif kecuali
 * EC Administrator; role lain diaktifkan lewat Control Center > Menu Access.
 */
return new class extends Migration
{
    private const BASE = 'my-profile.section.basic_data.signature.';

    public function up(): void
    {
        MenuRegistrar::register('my-profile.section.basic_data', [
            self::BASE . 'view'   => 'View Signature',
            self::BASE . 'create' => 'Create Signature',
            self::BASE . 'update' => 'Update Signature',
            self::BASE . 'delete' => 'Delete Signature',
        ], 3);
    }

    public function down(): void
    {
        MenuRegistrar::remove(array_map(fn ($a) => self::BASE . $a, ['view', 'create', 'update', 'delete']));
    }
};
