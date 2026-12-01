<?php

namespace Database\Seeders;

use App\Models\EmployeeBasicData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Akun uji UAT Offering Letter: satu penguji dengan hak seperlunya (bukan administrator), lengkap dengan tanda tangan
 * contoh supaya ia bisa menjadi penandatangan surat.
 *
 *   php artisan db:seed --class=UatOfferingAccountSeeder
 *   UAT_PASSWORD='...' php artisan db:seed --class=UatOfferingAccountSeeder      # tentukan kata sandinya sendiri
 *   UAT_CLEAN=1 php artisan db:seed --class=UatOfferingAccountSeeder             # hapus akun, role, dan tanda tangan uji
 *
 * Tanpa UAT_PASSWORD, kata sandi acak dibuat dan ditampilkan sekali (tidak disimpan di repo). Menjalankan ulang
 * mengganti kata sandinya. Berhenti di production.
 */
class UatOfferingAccountSeeder extends Seeder
{
    private const ECI = 'UAT-OFFER';
    private const USERNAME = 'uat.offering';
    private const EMAIL = 'uat.offering@ecosystem.local';
    private const ROLE = 'UAT Offering Letter';
    private const SIGNATURE = 'uat-signatures/uat-offering.png';

    /** slug menu => [view, create, edit, delete]. Create juga dipakai untuk impor Excel. */
    private const GRANTS = [
        'general.offering-letter'    => [1, 0, 0, 0],
        'general.recruitment.offers' => [1, 1, 1, 0],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->say('Dihentikan: akun uji tidak boleh dibuat di production.');

            return;
        }

        if (env('UAT_CLEAN')) {
            $this->clean();

            return;
        }

        $password = (string) (env('UAT_PASSWORD') ?: 'Uat-' . Str::password(10, symbols: false));

        DB::transaction(fn () => $this->account($password));
        $this->signature();
        // Hak menu di-cache per karyawan.
        Cache::flush();

        $this->say('Akun uji siap. Username: ' . self::USERNAME . '  |  Password: ' . $password);
    }

    private function account(string $password): void
    {
        $now = now();
        $employeeId = $this->employeeId() ?: (int) DB::table('employee')->insertGetId(['eci' => self::ECI, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('employee')->where('employee_id', $employeeId)->update(['is_active' => true, 'updated_at' => $now]);

        DB::table('employee_basic_data')->updateOrInsert(['employee_id' => $employeeId], [
            'title' => 'Mr.', 'first_name' => 'UAT', 'last_name' => 'Offering', 'nick_name' => 'UAT Offering',
            'search_term_1' => 'UAT', 'search_term_2' => 'OFFERING', 'gender' => 'Male', 'marital_status' => 'Single',
            'birth_date' => '1995-01-01', 'birth_place' => 'Jakarta', 'position' => 'HR Staff (UAT)',
            'department' => 'HUMAN CAPITAL', 'division' => 'Human Capital', 'employee_group' => 'INTERNAL', 'home_base' => 'Jakarta',
            'employee_type' => EmployeeBasicData::deriveEmployeeType('Jakarta'),
            'created_by' => 'UatSeeder', 'created_on' => $now, 'block' => false, 'deletion_flag' => false,
        ]);

        DB::table('auth_users')->updateOrInsert(['employee_id' => $employeeId], [
            'customer_id' => null, 'username' => self::USERNAME, 'email' => self::EMAIL, 'password' => Hash::make($password),
            'is_active' => true, 'is_already_cp' => true, 'email_verified_at' => $now, 'cp_token' => null, 'cp_token_expires_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('employee_role')->updateOrInsert(['name' => self::ROLE], ['description' => 'UAT only: Offering Letter', 'updated_at' => $now]);
        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id');

        foreach (self::GRANTS as $slug => [$view, $create, $edit, $delete]) {
            $menuId = DB::table('menu')->where('slug', $slug)->value('id');
            if (!$menuId) {
                throw new \RuntimeException("Menu \"{$slug}\" tidak ada di database ini.");
            }
            DB::table('role_menu')->updateOrInsert(['role_id' => $roleId, 'menu_id' => $menuId], [
                'can_view' => $view, 'can_create' => $create, 'can_edit' => $edit, 'can_delete' => $delete,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // "User System Registered" wajib untuk masuk; "EC User" memberi dashboard.
        foreach (['User System Registered', 'EC User', self::ROLE] as $role) {
            $id = DB::table('employee_role')->where('name', $role)->value('id');
            if (!$id) {
                throw new \RuntimeException("Role \"{$role}\" tidak ada di database ini.");
            }
            DB::table('employee_role_assignment')->insertOrIgnore(['employee_id' => $employeeId, 'role_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Gambar tanda tangan contoh, bertuliskan jelas bahwa ini data uji. */
    private function signature(): void
    {
        $image = imagecreatetruecolor(320, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 20, 40, 120);
        imagestring($image, 5, 70, 40, 'UAT SAMPLE SIGNATURE', $ink);
        imageline($image, 40, 72, 280, 64, $ink);
        ob_start();
        imagepng($image);
        Storage::disk(\App\Models\EmployeeHrProfile::FILE_DISK)->put(self::SIGNATURE, ob_get_clean());

        $employeeId = $this->employeeId();
        $exists = DB::table('employee_hr_profile')->where('employee_id', $employeeId)->exists();
        DB::table('employee_hr_profile')->updateOrInsert(
            ['employee_id' => $employeeId],
            ['signature_path' => self::SIGNATURE, 'updated_at' => now()] + ($exists ? [] : ['created_at' => now()])
        );
    }

    /** Hapus HANYA akun uji, role uji, dan tanda tangannya. Surat dan karyawan yang dibuat saat pengujian tidak disentuh. */
    private function clean(): void
    {
        if ($employeeId = $this->employeeId()) {
            foreach (['employee_hr_profile', 'auth_users', 'employee_role_assignment', 'employee_basic_data', 'employee'] as $table) {
                DB::table($table)->where('employee_id', $employeeId)->delete();
            }
        }

        if ($roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id')) {
            DB::table('role_menu')->where('role_id', $roleId)->delete();
            DB::table('employee_role_assignment')->where('role_id', $roleId)->delete();
            DB::table('employee_role')->where('id', $roleId)->delete();
        }

        Storage::disk(\App\Models\EmployeeHrProfile::FILE_DISK)->delete(self::SIGNATURE);
        Cache::flush();
        $this->say('Akun uji UAT Offering Letter sudah dihapus.');
    }

    private function employeeId(): int
    {
        return (int) DB::table('employee')->where('eci', self::ECI)->value('employee_id');
    }

    private function say(string $msg): void
    {
        $this->command?->info($msg);
    }
}
