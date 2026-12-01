<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin "membebankan ke project dan tiket mana pun" pada Reimbursement dan Cash Advance, untuk administrator yang tidak
 * tercatat di tim mana pun. Sesuai aturan baku MenuRegistrar: bawaan hanya EC Administrator; role lain diberi lewat
 * Control Center, Menu Access.
 */
return new class extends Migration
{
    public function up(): void
    {
        MenuRegistrar::register('general', ['general.reimbursement.charge-any' => 'Reimbursement - Charge any project or ticket'], 71, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove(['general.reimbursement.charge-any']);
    }
};
