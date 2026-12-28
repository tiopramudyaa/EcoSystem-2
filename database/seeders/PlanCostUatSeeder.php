<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data uji urutan Plan Cost (kode angka, pindah induk, duplikat). Memakai project demo TSDEMO-02
 * dan menghapus lalu membuat ulang Plan Cost project itu, jadi aman diulang.
 *
 *   php artisan db:seed --class=PlanCostUatSeeder
 *
 * Urutan baris sengaja diacak. Membuka Delivery > Project > Rollout SAP MM dan Warehouse (Demo 2 Tim)
 * lalu Plan Cost akan merapikannya. Baris "202 Stray" sengaja salah induk (di bawah 100) untuk uji
 * `php artisan plancost:tidy --apply --move`. Menolak berjalan di production.
 */
class PlanCostUatSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Seeder ini tidak boleh dijalankan di production.');

            return;
        }
        $pid = DB::table('delivery_projects')->where('io_number', 'TSDEMO-02')->value('id');
        if (!$pid) {
            $this->command?->warn('Project TSDEMO-02 belum ada. Jalankan TimesheetDemoSeeder dulu.');

            return;
        }

        DB::transaction(function () use ($pid) {
            $ids = DB::table('delivery_project_costs')->where('delivery_projects_id', $pid)->pluck('id');
            DB::table('delivery_project_cost_items')->whereIn('delivery_project_cost_id', $ids)->delete();
            DB::table('delivery_project_cost_release_schedules')->whereIn('delivery_project_cost_id', $ids)->delete();
            DB::table('delivery_project_costs')->where('delivery_projects_id', $pid)->whereNotNull('parent_id')->delete();
            DB::table('delivery_project_costs')->where('delivery_projects_id', $pid)->delete();

            $now = now();
            $add = function (?int $parent, string $code, string $name, string $type, int $seq, ?float $budget = null) use ($pid, $now) {
                return DB::table('delivery_project_costs')->insertGetId([
                    'delivery_projects_id' => $pid, 'parent_id' => $parent, 'code' => $code, 'name' => $name, 'cost_type' => $type,
                    'budget' => $budget, 'release_amount' => null, 'actual_amount' => $parent ? 0 : null,
                    'order_sequence' => $seq, 'created_at' => $now, 'updated_at' => $now,
                ]);
            };

            // Induk sengaja dibuat terbalik: 200 dulu, lalu 100.
            $direct = $add(null, '200', 'DIRECT COST', 'direct', 1);
            $indirect = $add(null, '100', 'INDIRECT COST', 'indirect', 2);

            // Kasus 1: 100, 101, 107, 105, 104 (ditambah satu kode kembar 105)
            foreach ([['100', 'Project Office'], ['101', 'Licence'], ['107', 'Insurance'], ['105', 'Software A'], ['104', 'Hardware'], ['105', 'Software B (duplicate code)']] as $i => [$c, $n]) {
                $add($indirect, $c, $n, 'indirect', $i + 1, 1000000);
            }
            // Kasus 2: kode 202 salah induk (di bawah 100), harus pindah ke 200
            $add($indirect, '202', 'Stray (should live under 200)', 'indirect', 7, 500000);
            // Induk 200 diacak
            foreach ([['230', 'Traveling'], ['210', 'Internal Consultant'], ['250', 'Promotion'], ['220', 'External Consultant']] as $i => [$c, $n]) {
                $add($direct, $c, $n, 'direct', $i + 1, 2000000);
            }
            // Tanpa induk 300: kode 305 hanya diurutkan, tidak dipindah. Kode bukan angka paling bawah.
            $add($direct, '305', 'No parent 300 exists', 'direct', 5, 300000);
            $add($direct, 'A-1', 'Not a number', 'direct', 6, 100000);
        });

        $this->command?->info('Plan Cost demo siap di project TSDEMO-02. Buka Plan Cost untuk melihat hasil rapi.');
    }
}
