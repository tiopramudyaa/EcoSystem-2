<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * session('user') milik karyawan hanya punya key `id` (lihat AuthController::buildEmployeeSessionData),
 * TIDAK ada `employee_id`. Membaca `$user['employee_id']` selalu NULL, sehingga sender_id pesan
 * tiket, uploaded_by_id lampiran, dan created_by acara kalender dulu kosong. Tidak menyentuh database.
 */
class SessionUserKeyTest extends TestCase
{
    public function test_session_user_exposes_id_and_not_employee_id(): void
    {
        $src = File::get(app_path('Http/Controllers/AuthController.php'));
        $start = strpos($src, "'userData' => [");

        $this->assertNotFalse($start);
        $block = substr($src, $start, 900);

        $this->assertStringContainsString("'id'            => (int) \$employee->employee_id", $block);
        $this->assertStringNotContainsString("'employee_id'", $block);
    }

    public function test_no_controller_reads_the_nonexistent_employee_id_key_of_the_session_user(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            foreach (explode("\n", File::get($file->getPathname())) as $i => $line) {
                // `$user['id'] ?? $user['employee_id']` (fallback di TimesheetController) tetap boleh.
                if (preg_match('/\$(?:user|sessionUser|u)\[\'employee_id\'\]/', $line)
                    && ! preg_match('/\[\'id\'\]\s*\?\?\s*\$(?:user|sessionUser|u)\[\'employee_id\'\]/', $line)
                    && ! preg_match('/^\s*(\/\/|\*)/', $line)) {
                    $offenders[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . ':' . ($i + 1);
                }
            }
        }

        $this->assertSame([], $offenders, "Baca \$user['id'], bukan \$user['employee_id']:\n" . implode("\n", $offenders));
    }
}
