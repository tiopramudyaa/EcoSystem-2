<?php

namespace App\Services;

use App\Exceptions\MenuVisibilityException;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Status tampil menu, global untuk semua role (tidak menyentuh role_menu maupun menu.is_active).
 *
 *   tanpa baris : tampil normal
 *   'hidden'    : hilang dari sidebar saja, URL tetap jalan bagi yang punya akses
 *   'disabled'  : hilang dari sidebar DAN URL/API ditutup (lihat BlockDisabledMenus)
 *
 * Status sebuah menu berlaku juga untuk semua turunannya (parent_id). Menu yang dilindungi tidak pernah ikut tersembunyi,
 * dan induk (grup) dari menu yang dilindungi juga tidak pernah tersembunyi, sebab sidebar menyembunyikan seluruh grup.
 * Semua pembacaan fail-open: bila tabel belum ada atau terjadi galat, hasilnya kosong dan halaman tetap tampil.
 */
class MenuVisibilityService
{
    public const HIDDEN   = 'hidden';
    public const DISABLED = 'disabled';

    // Satu entri cache memuat semuanya (status, hasil turunan, perlindungan): rute bermiddleware menu cukup satu pembacaan cache.
    private const KEY_DERIVED    = 'menu_visibility:derived:v2';
    private const KEY_TABLES     = 'menu_visibility:tables:v1';
    private const KEY_LOCK       = 'menu_visibility:lock:v1';
    private const DERIVED_TTL    = 900; // struktur menu bisa berubah lewat seeder/migrasi tanpa melewati service ini
    private const AUDIT_LIST_CAP = 50;

    /**
     * Kunci item ESS (EssSettingsController::ESS_ITEMS) => slug menu yang menjaga halamannya, supaya sidebar ESS ikut
     * menghormati status Menu Management. Kunci tanpa slug (null) tidak punya baris menu dan tetap diatur ESS Settings saja.
     */
    public const ESS_MENU_SLUGS = [
        'home'                  => 'dashboard',
        'my_profile'            => 'my-profile',
        'my_attendance'         => 'general.my-attendance',
        'my_leave_permit'       => 'ess.my_leave_permit',
        'overtime'              => 'general.my-overtime',
        'paystub'               => 'general.my-paystub',
        'expense_reimbursement' => 'general.my-reimbursement',
        'purchase_request'      => 'general.my-purchase-request',
        'advance_payment_ca'    => 'general.my-cash-advance',
        'advance_payment_car'   => 'general.my-cash-advance-report',
        'loans'                 => null,
        'my_letter_requests'    => 'general.my-letter-requests',
        'my_compliance'         => 'ess.my_compliance',
        'my_kpis'               => 'general.my-kpi',
        'ai_assistant'          => 'ai-assistant',
        'ai_research'           => 'ai-research',
    ];

    /**
     * Memo di bawah ini PER PROSES, bukan per request: service ini singleton. Di PHP-FPM umurnya satu request, tetapi di
     * worker berumur panjang (Octane, queue worker, test) memo hidup selama proses dan hanya direset oleh flush() di
     * proses itu sendiri. Proses lain bergantung pada cache bersama (flush menghapus kuncinya) dan TTL DERIVED_TTL.
     */
    private ?array $memoDerived = null;
    private ?bool $memoTables = null;

    // ── pembacaan ───────────────────────────────────────────────────────────

    /** @return array<string,string> [slug => state] sesuai baris di tabel (tanpa cascade) */
    public function states(): array
    {
        return $this->derived()['states'];
    }

    /** @return string[] slug yang hilang dari sidebar (hidden + disabled, termasuk turunan) */
    public function hiddenSlugs(): array
    {
        return $this->derived()['hidden'];
    }

    /** @return string[] slug yang URL/API-nya ditutup (disabled, termasuk turunan) */
    public function disabledSlugs(): array
    {
        return $this->derived()['disabled'];
    }

    /** @return string[] */
    public function protectedSlugs(): array
    {
        return $this->derived()['protected'];
    }

    public function isProtected(string $slug): bool
    {
        return in_array($slug, $this->protectedSlugs(), true);
    }

    /** Apakah tabel Menu Management sudah ada (hasilnya diingat per instance). */
    public function tablesReady(): bool
    {
        return $this->tablesExist();
    }

    // ── penulisan ───────────────────────────────────────────────────────────

    /**
     * Ubah status sebuah menu. $state null = kembali tampil normal.
     *
     * @throws MenuVisibilityException
     */
    public function setState(string $slug, ?string $state, ?string $reason, ?int $employeeId): void
    {
        $this->assertTables();

        if ($state !== null && !in_array($state, [self::HIDDEN, self::DISABLED], true)) {
            throw new MenuVisibilityException('Status menu tidak dikenal.');
        }

        $menu = DB::table('menu')->where('slug', $slug)->first();
        if (!$menu) {
            throw new MenuVisibilityException('Menu tidak ditemukan.');
        }

        $old = DB::table('menu_visibility')->where('menu_slug', $slug)->first();

        if ($state === null) {
            DB::table('menu_visibility')->where('menu_slug', $slug)->delete();
            $this->flush();
            if ($old) {
                $this->audit($menu->id, $slug, $menu->name, 'updated', 'showed menu ' . $menu->name . ' again', ['state' => $old->state, 'reason' => $old->reason], ['state' => null]);
            }
            return;
        }

        if ($menu->type === 'function') {
            throw new MenuVisibilityException('Slug izin fungsi tidak bisa disembunyikan atau dinonaktifkan.');
        }
        // Dibaca langsung dari tabel (bukan cache) supaya keputusan tulis tidak bergantung pada cache yang mungkin usang.
        if (DB::table('menu_protected')->where('menu_slug', $slug)->exists()) {
            throw new MenuVisibilityException('Menu ini dilindungi dan tidak bisa disembunyikan atau dinonaktifkan.');
        }
        $child = $this->protectedDescendantName((int) $menu->id);
        if ($child !== null) {
            throw new MenuVisibilityException("Menu ini berisi menu yang dilindungi ({$child}), jadi tidak bisa disembunyikan atau dinonaktifkan. Lepas perlindungan menu itu lebih dulu.");
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new MenuVisibilityException('Alasan wajib diisi.');
        }
        $reason = mb_substr($reason, 0, 255);

        $now = now();
        DB::table('menu_visibility')->updateOrInsert(
            ['menu_slug' => $slug],
            ['state' => $state, 'reason' => $reason, 'updated_by' => $employeeId, 'created_at' => $old->created_at ?? $now, 'updated_at' => $now]
        );
        $this->flush();

        $this->audit($menu->id, $slug, $menu->name, 'updated', "set menu {$menu->name} to {$state}",
            $old ? ['state' => $old->state, 'reason' => $old->reason] : ['state' => null],
            ['state' => $state, 'reason' => $reason]);
    }

    /**
     * Tambah atau lepas perlindungan sebuah menu.
     *
     * @throws MenuVisibilityException
     */
    public function setProtected(string $slug, bool $protected, ?string $reason, ?int $employeeId): void
    {
        $this->assertTables();

        $menu = DB::table('menu')->where('slug', $slug)->first();
        $row  = DB::table('menu_protected')->where('menu_slug', $slug)->first();

        if (!$protected) {
            if (!$row) {
                return;
            }
            if ($row->locked) {
                throw new MenuVisibilityException('Perlindungan menu ini terkunci dan tidak bisa dilepas.');
            }
            DB::table('menu_protected')->where('menu_slug', $slug)->delete();
            $this->flush();
            $this->audit((int) ($menu->id ?? 0), $slug, $menu->name ?? $slug, 'updated', 'removed protection from menu ' . ($menu->name ?? $slug), ['protected' => true], ['protected' => false]);
            return;
        }

        if (!$menu) {
            throw new MenuVisibilityException('Menu tidak ditemukan.');
        }
        if ($row) {
            return;
        }

        $removed = DB::table('menu_visibility')->where('menu_slug', $slug)->first();

        $now = now();
        DB::table('menu_protected')->insert([
            'menu_slug' => $slug, 'reason' => $reason !== null ? mb_substr(trim($reason), 0, 255) : null, 'locked' => false,
            'updated_by' => $employeeId, 'created_at' => $now, 'updated_at' => $now,
        ]);
        // Menu yang dilindungi tidak boleh punya status tersembunyi.
        DB::table('menu_visibility')->where('menu_slug', $slug)->delete();
        $this->flush();

        // Status yang ikut terhapus dicatat di kunci terpisah (bukan 'state') supaya entri ini tetap dibaca sebagai entri perlindungan.
        $oldValues = ['protected' => false];
        if ($removed) {
            $oldValues += ['removed_state' => $removed->state, 'removed_reason' => $removed->reason];
        }
        $this->audit($menu->id, $slug, $menu->name, 'updated', "protected menu {$menu->name}", $oldValues, ['protected' => true, 'reason' => $reason]);
    }

    /**
     * Buang baris yang slug-nya sudah tidak ada di tabel menu. @return int jumlah baris dibuang
     *
     * @throws MenuVisibilityException bila tabel menu kosong (pembersihan dibatalkan, tidak ada yang dihapus)
     */
    public function pruneOrphans(): int
    {
        $this->assertTables();

        $existing = DB::table('menu')->pluck('slug')->all();
        if (!$existing) {
            throw new MenuVisibilityException('Tabel menu kosong, pembersihan dibatalkan.');
        }

        // Daftar proteksi yang terkunci tidak ikut dibuang walau menunya hilang; yang tidak terkunci dibersihkan.
        $visibilityOrphans = DB::table('menu_visibility')->whereNotIn('menu_slug', $existing)->pluck('menu_slug')->all();
        $protectedOrphans  = DB::table('menu_protected')->whereNotIn('menu_slug', $existing)->where('locked', false)->pluck('menu_slug')->all();

        $count = DB::table('menu_visibility')->whereNotIn('menu_slug', $existing)->delete();
        $count += DB::table('menu_protected')->whereNotIn('menu_slug', $existing)->where('locked', false)->delete();
        $this->flush();

        if ($count > 0) {
            $removed = array_values(array_unique(array_merge($visibilityOrphans, $protectedOrphans)));
            $this->audit(0, '*', 'Menu Management', 'updated', "cleaned {$count} orphan menu slug(s)", $this->listForAudit($removed, $count), null);
        }

        return $count;
    }

    /** Buang semua status tersembunyi/nonaktif. @return int jumlah baris */
    public function clearAll(): int
    {
        if (!$this->tablesExist()) {
            return 0;
        }
        $rows = DB::table('menu_visibility')->pluck('state', 'menu_slug')->all();
        $count = count($rows);
        DB::table('menu_visibility')->delete();
        $this->flush();

        if ($count > 0) {
            $list = [];
            foreach ($rows as $slug => $state) {
                $list[] = "{$slug}:{$state}";
            }
            $this->audit(0, '*', 'Menu Management', 'updated', "cleared {$count} menu state(s)", $this->listForAudit($list, $count), null);
        }

        return $count;
    }

    public function flush(): void
    {
        // Lewat kunci yang sama dengan pengisian cache supaya pembaca yang sedang menghitung dari data lama
        // tidak menulis hasil usangnya SETELAH kunci dihapus.
        $this->withLock(function () {
            foreach ([self::KEY_DERIVED, self::KEY_TABLES] as $key) {
                Cache::forget($key);
            }
        });
        $this->memoDerived = null;
        $this->memoTables = null;
    }

    // ── internal ────────────────────────────────────────────────────────────

    /** @return array{hidden: string[], disabled: string[], protected: string[], states: array<string,string>} */
    private function derived(): array
    {
        if ($this->memoDerived !== null) {
            return $this->memoDerived;
        }

        $empty = ['hidden' => [], 'disabled' => [], 'protected' => [], 'states' => []];

        return $this->memoDerived = $this->safely(function () use ($empty) {
            // Jalur hangat: satu pembacaan cache, tanpa memeriksa tabel.
            $hit = Cache::get(self::KEY_DERIVED);
            if (is_array($hit)) {
                return $hit;
            }
            if (!$this->tablesExist()) {
                return $empty;
            }

            return $this->withLock(function (bool $locked) {
                if ($locked) {
                    $hit = Cache::get(self::KEY_DERIVED);
                    if (is_array($hit)) {
                        return $hit;
                    }
                }
                $value = $this->compute();
                // Tanpa kunci hasil tidak disimpan: lebih baik menghitung ulang daripada berisiko menyimpan data usang.
                if ($locked) {
                    Cache::put(self::KEY_DERIVED, $value, self::DERIVED_TTL);
                }

                return $value;
            });
        }, $empty);
    }

    /** @return array{hidden: string[], disabled: string[], protected: string[], states: array<string,string>} */
    private function compute(): array
    {
        $states    = DB::table('menu_visibility')->pluck('state', 'menu_slug')->all();
        $protected = DB::table('menu_protected')->pluck('menu_slug')->all();
        $result    = ['hidden' => [], 'disabled' => [], 'protected' => $protected, 'states' => $states];
        if (!$states) {
            return $result;
        }

        $rows = DB::table('menu')->get(['id', 'parent_id', 'slug']);
        $slugById = $rows->pluck('slug', 'id')->all();
        $idBySlug = array_flip($slugById);
        $children = [];
        $parentOf = [];
        foreach ($rows as $r) {
            if ($r->parent_id) {
                $children[$r->parent_id][] = $r->id;
                $parentOf[$r->id] = $r->parent_id;
            }
        }

        // Tidak pernah ikut tersembunyi: menu yang dilindungi DAN semua induknya (sidebar menyembunyikan seluruh grup bila grupnya hilang).
        $exempt = array_flip($protected);
        foreach ($protected as $slug) {
            $id = $idBySlug[$slug] ?? null;
            $guard = 0;
            while ($id !== null && isset($parentOf[$id]) && $guard++ < 50) {
                $id = $parentOf[$id];
                if (isset($slugById[$id])) {
                    $exempt[$slugById[$id]] = true;
                }
            }
        }

        // Turunkan status ke seluruh keturunan, lalu keluarkan yang dikecualikan.
        $expand = function (array $slugs) use ($idBySlug, $children, $slugById, $exempt) {
            $out = [];
            $stack = [];
            foreach ($slugs as $s) {
                if (isset($idBySlug[$s])) {
                    $stack[] = $idBySlug[$s];
                }
            }
            while ($stack) {
                $id = array_pop($stack);
                $slug = $slugById[$id];
                if (isset($out[$slug])) {
                    continue;
                }
                $out[$slug] = true;
                foreach ($children[$id] ?? [] as $childId) {
                    $stack[] = $childId;
                }
            }

            return array_values(array_filter(array_keys($out), fn ($s) => !isset($exempt[$s])));
        };

        $result['disabled'] = $expand(array_keys(array_filter($states, fn ($s) => $s === self::DISABLED)));
        $result['hidden']   = $expand(array_keys($states));

        return $result;
    }

    /** Nama menu pertama yang dilindungi di bawah menu $menuId (keturunan di semua tingkat), atau null. */
    private function protectedDescendantName(int $menuId): ?string
    {
        $protected = DB::table('menu_protected')->pluck('menu_slug')->all();
        if (!$protected) {
            return null;
        }

        $rows = DB::table('menu')->get(['id', 'parent_id', 'slug', 'name']);
        $children = [];
        foreach ($rows as $r) {
            if ($r->parent_id) {
                $children[$r->parent_id][] = $r;
            }
        }

        $protectedSet = array_flip($protected);
        $stack = [$menuId];
        $seen = [];
        while ($stack) {
            $id = array_pop($stack);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($children[$id] ?? [] as $child) {
                if (isset($protectedSet[$child->slug])) {
                    return $child->name . ' (' . $child->slug . ')';
                }
                $stack[] = $child->id;
            }
        }

        return null;
    }

    private function tablesExist(): bool
    {
        if ($this->memoTables !== null) {
            return $this->memoTables;
        }

        $cached = Cache::get(self::KEY_TABLES);
        if ($cached !== null) {
            return $this->memoTables = (bool) $cached;
        }

        $exists = Schema::hasTable('menu_visibility') && Schema::hasTable('menu_protected');
        // Jawaban "belum ada" hanya disimpan sebentar supaya langsung pulih setelah migrasi.
        $exists ? Cache::forever(self::KEY_TABLES, true) : Cache::put(self::KEY_TABLES, false, 60);

        return $this->memoTables = $exists;
    }

    private function assertTables(): void
    {
        if (!$this->tablesExist()) {
            throw new MenuVisibilityException('Tabel Menu Management belum dibuat. Jalankan migrasi terlebih dulu.');
        }
    }

    /**
     * Jalankan $fn di bawah kunci cache. $fn menerima true bila kunci didapat. Bila kunci tidak bisa didapat (driver tanpa
     * kunci, timeout, galat) $fn tetap jalan dengan false: pemanggil harus menghindari menyimpan hasil usang.
     */
    private function withLock(callable $fn): mixed
    {
        $lock = null;
        $got = false;
        try {
            $lock = Cache::lock(self::KEY_LOCK, 10);
            $got = (bool) $lock->block(3);
        } catch (\Throwable) {
            $got = false;
        }

        try {
            return $fn($got);
        } finally {
            if ($got && $lock) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    // kunci kedaluwarsa sendiri dalam 10 detik
                }
            }
        }
    }

    /** Fail-open: galat apa pun saat membaca menghasilkan nilai $fallback, bukan halaman rusak. */
    private function safely(callable $read, mixed $fallback): mixed
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            Log::warning('MenuVisibilityService read failed', ['error' => $e->getMessage()]);

            return $fallback;
        }
    }

    /** @param string[] $items @return array{removed: string[], count: int, truncated?: bool} */
    private function listForAudit(array $items, int $count): array
    {
        $out = ['removed' => array_slice($items, 0, self::AUDIT_LIST_CAP), 'count' => $count];
        if (count($items) > self::AUDIT_LIST_CAP) {
            $out['truncated'] = true;
        }

        return $out;
    }

    /** auditable_id di audit_logs bertipe angka, jadi yang disimpan id menu (0 untuk aksi massal); slug ikut di nilai lama/baru untuk riwayat dan pemulihan. */
    private function audit(int $menuId, string $slug, ?string $label, string $event, string $description, ?array $old, ?array $new): void
    {
        $old = $old === null ? null : ['slug' => $slug] + $old;
        $new = $new === null ? null : ['slug' => $slug] + $new;

        AuditLog::recordAction(
            module: 'Menu Management',
            auditableType: 'MenuVisibility',
            auditableId: $menuId,
            event: $event,
            recordLabel: $label,
            description: $description,
            old: $old,
            new: $new,
        );
    }
}
