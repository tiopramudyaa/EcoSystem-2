<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Menu Master > Employee Signatures beserta izin per aksi (unggah per karyawan,
 * unggah massal, hapus). Sesuai aturan baku MenuRegistrar hanya EC Administrator
 * yang aktif; role lain diatur lewat Control Center > Menu Access.
 */
return new class extends Migration
{
    private const PAGE = 'master.employee-signature';

    public function up(): void
    {
        MenuRegistrar::register('master', [self::PAGE => 'Employee Signatures'], 3, 'page');
        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.upload' => 'Employee Signatures - Upload',
            self::PAGE . '.bulk'   => 'Employee Signatures - Bulk Upload',
            self::PAGE . '.delete' => 'Employee Signatures - Delete',
        ], 1, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::PAGE . '.upload', self::PAGE . '.bulk', self::PAGE . '.delete', self::PAGE]);
    }
};
