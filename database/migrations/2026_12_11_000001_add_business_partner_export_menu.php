<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Slug izin Master → Business Partner → Export Excel. Default hanya EC
 * Administrator; role lain diberi akses lewat Control Center → Menu Access.
 */
return new class extends Migration
{
    private const SLUG = 'master.customer.export';

    public function up(): void
    {
        MenuRegistrar::register('master.customer', [
            self::SLUG => 'Export Business Partner',
        ], 3, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::SLUG]);
    }
};
