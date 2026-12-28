<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;
use Illuminate\Support\Facades\DB;

class DeliveryProjectCost extends Model
{
    use HasFactory, Auditable, Concerns\TouchesProjectActivity;

    protected static ?string $auditModule = 'Delivery Project';

    protected $table = 'delivery_project_costs';

    protected $fillable = [
        'delivery_projects_id',
        'parent_id',
        'code',
        'name',
        'cost_type',
        'budget',
        'release_amount',
        'actual_amount',
        'order_sequence',
    ];

    /** Baris standar di bawah 200 DIRECT COST: kode => nama. */
    public const STANDARD_DIRECT = [
        '210' => 'Internal Consultant',
        '220' => 'External Consultant',
        '230' => 'Traveling',
        '240' => 'General Household',
        '250' => 'Promotion',
    ];

    protected $casts = [
        'budget'         => 'float',
        'release_amount' => 'float',
        'actual_amount'  => 'float',
    ];

    /**
     * Menambah baris standar yang belum ada di bawah DIRECT COST. Baris yang sudah ada
     * tidak diubah; yang namanya sama (mis. "Travelling") tidak ditambah lagi. DIRECT COST
     * yang menyimpan nilainya sendiri tanpa sub-item dilewati, karena totalnya akan
     * berganti menjadi jumlah sub-item. Memakai query builder supaya tidak dianggap
     * aktivitas project oleh pengguna.
     *
     * @return int jumlah baris yang ditambahkan
     */
    public static function addStandardDirectLines(int $projectId): int
    {
        $parent = DB::table('delivery_project_costs')
            ->where('delivery_projects_id', $projectId)->whereNull('parent_id')->where('cost_type', 'direct')
            ->orderBy('order_sequence')->first();
        if (!$parent) {
            return 0;
        }

        $children = DB::table('delivery_project_costs')->where('parent_id', $parent->id)->get(['name', 'order_sequence']);
        if ($children->isEmpty() && ($parent->budget || $parent->release_amount || $parent->actual_amount
            || DB::table('delivery_project_cost_items')->where('delivery_project_cost_id', $parent->id)->exists()
            || DB::table('delivery_project_cost_release_schedules')->where('delivery_project_cost_id', $parent->id)->exists())) {
            return 0;
        }

        $key = fn (string $name) => str_replace(['travelling', ' '], ['traveling', ''], mb_strtolower($name));
        $taken = $children->map(fn ($c) => $key((string) $c->name))->all();
        $order = (int) $children->max('order_sequence');
        $now = now();
        $rows = [];
        foreach (self::STANDARD_DIRECT as $code => $name) {
            if (in_array($key($name), $taken, true)) {
                continue;
            }
            $rows[] = [
                'delivery_projects_id' => $projectId, 'parent_id' => $parent->id, 'code' => (string) $code, 'name' => $name,
                'cost_type' => 'direct', 'actual_amount' => 0, 'order_sequence' => ++$order, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('delivery_project_costs')->insert($rows);

        return count($rows);
    }

    // ── Relationships ──────────────────────────────────────────────

    public function project()
    {
        return $this->belongsTo(DeliveryProject::class, 'delivery_projects_id');
    }

    public function parent()
    {
        return $this->belongsTo(DeliveryProjectCost::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(DeliveryProjectCost::class, 'parent_id')
                    ->orderBy('order_sequence');
    }

    public function items()
    {
        return $this->hasMany(DeliveryProjectCostItem::class, 'delivery_project_cost_id')
                    ->orderBy('created_at');
    }

    public function releaseSchedules()
    {
        return $this->hasMany(DeliveryProjectCostReleaseSchedule::class, 'delivery_project_cost_id')
                    ->orderBy('schedule_date')
                    ->orderBy('id');
    }

    // ── Computed helpers ──────────────────────────────────────────

    /**
     * Available Budget = Budget − Release  (how much of budget is still un-released)
     * Returns null when both inputs are null.
     */
    public function getAvailableBudgetAttribute(): ?float
    {
        if ($this->budget === null && $this->release_amount === null) {
            return null;
        }
        return ($this->budget ?? 0) - ($this->release_amount ?? 0);
    }

    /**
     * Available Release = Release − Actual  (released amount not yet spent)
     * Returns null when both inputs are null.
     */
    public function getAvailableReleaseAttribute(): ?float
    {
        if ($this->release_amount === null && $this->actual_amount === null) {
            return null;
        }
        return ($this->release_amount ?? 0) - ($this->actual_amount ?? 0);
    }

    // ── Aggregated totals (for parent rows) ──────────────────────

    public function totalBudget(): float
    {
        if ($this->children()->exists()) {
            return $this->children()->sum('budget');
        }
        return (float) ($this->budget ?? 0);
    }

    public function totalRelease(): float
    {
        if ($this->children()->exists()) {
            return $this->children()->sum('release_amount');
        }
        return (float) ($this->release_amount ?? 0);
    }

    public function totalActual(): float
    {
        if ($this->children()->exists()) {
            return $this->children()->sum('actual_amount');
        }
        return (float) ($this->actual_amount ?? 0);
    }
}
