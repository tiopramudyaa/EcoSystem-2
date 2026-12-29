<?php

namespace Tests\Unit;

use App\Services\PowerAutomateService;
use App\Support\TeamsEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Employee nonaktif, di-block, atau kena deletion flag tidak dilibatkan
 * integrasi Teams: tidak dimasukkan ke group chat, tidak diundang, tidak
 * di-@mention (29 Des 2026).
 */
class TeamsEligibilityTest extends TestCase
{
    private const AKTIF     = 1;
    private const BLOCK     = 2;
    private const HAPUS     = 3;
    private const NONAKTIF  = 4;
    private const TANPA_BD  = 5; // belum punya basic data: tetap boleh
    private const REKRUT    = 6; // email sama dengan BLOCK, tapi aktif

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Tes ini drop & create tabel: jangan pernah jalan di database sungguhan.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        foreach (['employee', 'employee_basic_data', 'employee_address', 'auth_users'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('employee', function ($t) {
            $t->id('employee_id');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->boolean('block')->default(false);
            $t->boolean('deletion_flag')->default(false);
            $t->timestamps();
        });
        Schema::create('employee_address', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('email_work')->nullable();
            $t->boolean('is_primary')->default(true);
        });
        Schema::create('auth_users', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('email')->nullable();
        });

        DB::table('employee')->insert([
            ['employee_id' => self::AKTIF, 'is_active' => true],
            ['employee_id' => self::BLOCK, 'is_active' => true],
            ['employee_id' => self::HAPUS, 'is_active' => true],
            ['employee_id' => self::NONAKTIF, 'is_active' => false],
            ['employee_id' => self::TANPA_BD, 'is_active' => true],
            ['employee_id' => self::REKRUT, 'is_active' => true],
        ]);
        DB::table('employee_basic_data')->insert([
            ['employee_id' => self::AKTIF, 'first_name' => 'Aktif', 'block' => false, 'deletion_flag' => false],
            ['employee_id' => self::BLOCK, 'first_name' => 'Block', 'block' => true, 'deletion_flag' => false],
            ['employee_id' => self::HAPUS, 'first_name' => 'Hapus', 'block' => false, 'deletion_flag' => true],
            ['employee_id' => self::NONAKTIF, 'first_name' => 'Nonaktif', 'block' => false, 'deletion_flag' => false],
            ['employee_id' => self::REKRUT, 'first_name' => 'Rekrut', 'block' => false, 'deletion_flag' => false],
        ]);
        DB::table('employee_address')->insert([
            ['employee_id' => self::AKTIF, 'email_work' => 'aktif@eclectic.co.id'],
            ['employee_id' => self::BLOCK, 'email_work' => 'block@eclectic.co.id'],
            ['employee_id' => self::NONAKTIF, 'email_work' => 'nonaktif@eclectic.co.id'],
            ['employee_id' => self::TANPA_BD, 'email_work' => 'baru@eclectic.co.id'],
            ['employee_id' => self::REKRUT, 'email_work' => 'sama@gmail.com'],
            ['employee_id' => self::BLOCK, 'email_work' => 'sama@gmail.com'],
        ]);
        // Consultant guest yang emailnya hanya ada di akun login.
        DB::table('auth_users')->insert([
            ['employee_id' => self::HAPUS, 'email' => 'Konsultan.Hapus@gmail.com'],
        ]);

        config(['services.power_automate.teams_exclude_members' => '']);
    }

    public function test_hanya_employee_aktif_tanpa_block_dan_deletion_flag(): void
    {
        $this->assertSame(
            [self::AKTIF, self::TANPA_BD, self::REKRUT],
            TeamsEligibility::eligibleEmployeeIds([self::AKTIF, self::BLOCK, self::HAPUS, self::NONAKTIF, self::TANPA_BD, self::REKRUT])
        );
    }

    public function test_email_employee_terblokir_dibuang_dari_daftar(): void
    {
        $this->assertSame(
            ['aktif@eclectic.co.id', 'baru@eclectic.co.id', 'luar@contoh.com'],
            TeamsEligibility::rejectIneligibleEmails([
                'aktif@eclectic.co.id',
                'BLOCK@eclectic.co.id',
                'nonaktif@eclectic.co.id',
                'konsultan.hapus@gmail.com',
                'baru@eclectic.co.id',
                'luar@contoh.com',
            ])
        );
    }

    public function test_email_bersama_tetap_ikut_kalau_salah_satu_pemiliknya_aktif(): void
    {
        $this->assertTrue(TeamsEligibility::isEligibleEmail('sama@gmail.com'));
    }

    public function test_alamat_yang_bukan_milik_employee_tidak_tersentuh(): void
    {
        $this->assertTrue(TeamsEligibility::isEligibleEmail('support@eclectic.co.id'));
    }

    public function test_lead_terblokir_tidak_ikut_grup_dan_tidak_ditag(): void
    {
        $emails = app(PowerAutomateService::class)->leadEmails([
            ['employee_id' => self::AKTIF, 'name' => 'Aktif', 'email' => 'aktif@eclectic.co.id'],
            ['employee_id' => self::BLOCK, 'name' => 'Block', 'email' => 'block@eclectic.co.id'],
        ]);

        $this->assertSame(['aktif@eclectic.co.id'], $emails);
    }

    public function test_pic_terblokir_tidak_dimasukkan_lewat_flow_6(): void
    {
        $pa = app(PowerAutomateService::class);

        $this->assertNull($pa->employeeContact(self::BLOCK));
        $this->assertNull($pa->employeeContact(self::NONAKTIF));
        $this->assertSame('aktif@eclectic.co.id', $pa->employeeContact(self::AKTIF)['email']);
    }
}
