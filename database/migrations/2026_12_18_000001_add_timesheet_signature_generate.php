<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generate signature di Timesheet Review: fungsi izin baru, catatan siapa yang
 * memasang, dan PM default (dipakai bila Project Owner tidak ditemukan).
 */
return new class extends Migration
{
    private const SLUG = 'calendar.timesheet-review.sign';
    private const ROLE = 'Timesheet Reviewer';
    private const DEFAULT_PM = 'ferdinand maruahal halomoan';
    private const DEFAULT_TITLE = 'Project Manager';

    public function up(): void
    {
        if (Schema::hasTable('timesheet_signatures') && !Schema::hasColumn('timesheet_signatures', 'generated_by_employee_id')) {
            Schema::table('timesheet_signatures', function (Blueprint $table) {
                $table->unsignedBigInteger('generated_by_employee_id')->nullable()->after('signer_employee_id');
            });
        }

        MenuRegistrar::register('calendar.timesheet-review', [self::SLUG => 'Timesheet Review - Signature'], 4, 'function');

        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id');
        $menuId = DB::table('menu')->where('slug', self::SLUG)->value('id');
        if ($roleId && $menuId) {
            DB::table('role_menu')->updateOrInsert(
                ['role_id' => $roleId, 'menu_id' => $menuId],
                ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'created_at' => now(), 'updated_at' => now()]
            );
            foreach (DB::table('employee_role_assignment')->where('role_id', $roleId)->pluck('employee_id') as $id) {
                Cache::forget("perm_slugs_{$id}");
            }
        }

        $pm = DB::table('employee as e')->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)
            ->whereRaw("LOWER(TRIM(CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')))) = ?", [self::DEFAULT_PM])
            ->pluck('e.employee_id');
        if ($pm->count() === 1) {
            $this->setting('approver_fallback_employee_id', (string) $pm->first());
        }
        $this->setting('approver_fallback_title', self::DEFAULT_TITLE);
        Cache::forget('timesheet_review_settings');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::SLUG]);
        if (Schema::hasColumn('timesheet_signatures', 'generated_by_employee_id')) {
            Schema::table('timesheet_signatures', fn (Blueprint $table) => $table->dropColumn('generated_by_employee_id'));
        }
    }

    private function setting(string $key, string $value): void
    {
        \App\Models\AppConfig::set('timesheet_review.' . $key, $value, 'Timesheet Review');
    }
};
