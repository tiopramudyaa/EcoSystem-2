<?php

namespace App\Services;

use App\Models\DeliveryProjectCost;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Merapikan Plan Cost project: urut menurut kode, dan sub-item masuk ke induk sesuai "kepala" kodenya.
 *
 * - Urutan: kode angka dari kecil ke besar (100, 101, 104, 105, 107). Kode yang sama (duplikat) tetap
 *   boleh dan tetap berdampingan, urutannya mengikuti urutan input lama. Kode kosong atau bukan angka
 *   ditaruh paling bawah, tidak diubah urutannya.
 * - Induk: sub-item dengan kode 202 masuk ke induk berkode 200 (kepala = ratusan). Pemindahan hanya
 *   dilakukan bila induk dengan kepala itu ada. Bila tidak ada, atau induk itu punya nilai sendiri
 *   (budget, release, expense) yang akan tersembunyi saat menjadi agregat, sub-item dibiarkan di tempatnya.
 *
 * Penyimpanan urutan memakai kolom order_sequence yang sudah ada, jadi semua pembaca lama (tampilan,
 * export, laporan bulanan) otomatis ikut rapi tanpa perubahan.
 */
class PlanCostOrganizer
{
    /** Nilai angka sebuah kode, atau null bila kosong atau bukan angka murni ("210", "210.5", "210,5"). */
    public static function numeric(?string $code): ?float
    {
        $code = trim((string) $code);
        if ($code === '' || !preg_match('/^\d+(?:[.,]\d+)?$/', $code)) {
            return null;
        }

        $n = (float) str_replace(',', '.', $code);

        return $n > 1e15 ? null : $n;
    }

    /** Kepala ratusan sebuah kode (202 menjadi 200, 107 menjadi 100). Null bila di bawah 100 atau bukan angka. */
    public static function head(?string $code): ?int
    {
        $n = self::numeric($code);

        return $n === null || $n < 100 ? null : (int) (floor($n / 100) * 100);
    }

    /** Kunci urut: angka dulu, lalu kode lain; seri memakai urutan lama lalu id. */
    private static function sorted(Collection $rows): Collection
    {
        return $rows->sort(function ($a, $b) {
            $x = self::numeric($a->code);
            $y = self::numeric($b->code);
            if (($x === null) !== ($y === null)) {
                return $x === null ? 1 : -1;
            }
            if ($x !== null && $x !== $y) {
                return $x <=> $y;
            }

            return [(int) $a->order_sequence, (int) $a->id] <=> [(int) $b->order_sequence, (int) $b->id];
        })->values();
    }

    /**
     * Menulis ulang order_sequence (1..n) per induk menurut kode. Hanya baris yang berubah yang ditulis,
     * lewat query builder supaya tidak dianggap aktivitas project dan tidak memenuhi Audit Log.
     *
     * @param bool $apply false = hanya menghitung (dry run)
     * @return int jumlah baris yang urutannya berubah
     */
    public function organize(int $projectId, bool $apply = true): int
    {
        $changes = $this->pendingOrder($projectId);
        if (!$changes || !$apply) {
            return count($changes);
        }

        // Ada yang perlu ditulis: kunci baris project, baca ulang (pengguna lain bisa baru menyimpan), lalu tulis
        // berurutan. Dua penyimpan bersamaan jadi antre, bukan saling kunci. Coba ulang bila MySQL memilih deadlock.
        return DB::transaction(function () use ($projectId) {
            DB::table('delivery_projects')->where('id', $projectId)->lockForUpdate()->value('id');
            $changes = $this->pendingOrder($projectId);
            foreach ($changes as $id => $seq) {
                DB::table('delivery_project_costs')->where('id', $id)->update(['order_sequence' => $seq]);
            }

            return count($changes);
        }, 3);
    }

    /** @return array<int,int> id => order_sequence baru, hanya baris yang berubah */
    private function pendingOrder(int $projectId): array
    {
        $rows = DB::table('delivery_project_costs')->where('delivery_projects_id', $projectId)
            ->get(['id', 'parent_id', 'code', 'order_sequence']);
        $changes = [];
        foreach ($rows->groupBy(fn ($r) => (string) ($r->parent_id ?? 0)) as $group) {
            foreach (self::sorted($group) as $i => $r) {
                if ((int) $r->order_sequence !== $i + 1) {
                    $changes[(int) $r->id] = $i + 1;
                }
            }
        }

        return $changes;
    }

    /**
     * Induk tujuan untuk sub-item berdasarkan kode, atau null bila tidak perlu pindah.
     *
     * @return array{parent: object|null, reason: ?string}
     */
    public function targetParent(object $cost): array
    {
        if (empty($cost->parent_id)) {
            return ['parent' => null, 'reason' => null];
        }
        $head = self::head($cost->code);
        if ($head === null) {
            return ['parent' => null, 'reason' => null];
        }
        $target = DB::table('delivery_project_costs')
            ->where('delivery_projects_id', $cost->delivery_projects_id)->whereNull('parent_id')
            ->orderBy('order_sequence')->orderBy('id')
            ->get()->first(fn ($p) => self::numeric($p->code) === (float) $head);
        if (!$target || (int) $target->id === (int) $cost->parent_id) {
            return ['parent' => null, 'reason' => null];
        }

        $hasChildren = DB::table('delivery_project_costs')->where('parent_id', $target->id)->exists();
        if (!$hasChildren && ($target->budget || $target->release_amount || $target->actual_amount
            || DB::table('delivery_project_cost_items')->where('delivery_project_cost_id', $target->id)->exists()
            || DB::table('delivery_project_cost_release_schedules')->where('delivery_project_cost_id', $target->id)->exists())) {
            return ['parent' => null, 'reason' => "{$target->code} {$target->name} holds its own amounts, so the item stays where it is."];
        }

        return ['parent' => $target, 'reason' => null];
    }

    /**
     * Setelah sub-item dibuat atau kodenya diubah: pindahkan ke induk yang sesuai bila perlu, lalu rapikan urutan.
     *
     * @return array{moved_to: ?string, note: ?string}
     */
    public function place(DeliveryProjectCost $cost): array
    {
        return DB::transaction(function () use ($cost) {
            $t = $this->targetParent($cost);
            $movedTo = null;
            if ($t['parent']) {
                // Lewat Eloquent: perpindahan tercatat di Audit Log.
                $cost->parent_id = $t['parent']->id;
                $cost->cost_type = $t['parent']->cost_type;
                $cost->save();
                $movedTo = trim($t['parent']->code . ' ' . $t['parent']->name);
            }
            $this->organize((int) $cost->delivery_projects_id);

            return ['moved_to' => $movedTo, 'note' => $t['reason']];
        });
    }

    /**
     * Laporan untuk data yang sudah ada: sub-item yang kodenya tidak cocok dengan induknya sekarang.
     *
     * @return array<int,array{id:int,code:?string,name:string,from:string,to:string,blocked:?string}>
     */
    public function misplaced(int $projectId): array
    {
        $out = [];
        $rows = DB::table('delivery_project_costs')->where('delivery_projects_id', $projectId)->whereNotNull('parent_id')->get();
        $parents = DB::table('delivery_project_costs')->where('delivery_projects_id', $projectId)->whereNull('parent_id')->get()->keyBy('id');
        foreach ($rows as $r) {
            $t = $this->targetParent($r);
            if ($t['parent'] || $t['reason']) {
                $from = $parents[$r->parent_id] ?? null;
                $out[] = [
                    'id' => (int) $r->id, 'code' => $r->code, 'name' => $r->name,
                    'from' => $from ? trim($from->code . ' ' . $from->name) : '?',
                    'to' => $t['parent'] ? trim($t['parent']->code . ' ' . $t['parent']->name) : '-',
                    'blocked' => $t['reason'],
                ];
            }
        }

        return $out;
    }
}
