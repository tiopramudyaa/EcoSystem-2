<?php

namespace App\Services;

use App\Models\ReportingPeriod;
use App\Models\TimesheetRateType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Data Timesheet Recap: baris per karyawan, project, dan presence dalam satu periode (21 s.d. 20),
 * hanya dari entri timesheet project yang sudah Approved.
 *
 * Aturan:
 *  - Days = jumlah tanggal berbeda yang punya entri Approved (bukan jumlah entri).
 *  - Type dipilih manual. Tanpa pilihan sendiri di periode ini, dipakai pilihan periode terakhir
 *    sebelumnya untuk karyawan, project, dan presence yang sama (ditandai `inherited`).
 *    Karyawan atau project baru dibiarkan kosong.
 *  - Rate = matriks Type x Grade versi yang berlaku pada tanggal akhir periode. Grade dari profil HR.
 *    Grade kosong atau sel rate kosong menghasilkan rate dan total null, bukan 0.
 *  - Total = Days x Rate. Tipe per jam belum bisa dipilih, jadi tidak dihitung di sini.
 */
class TimesheetRecapService
{
    public function __construct(private TimesheetRateService $rates)
    {
    }

    /**
     * @param  array{project_id?:int,grade_id?:int|string,type?:int|string,q?:string}  $filters
     *         grade_id 'none' = grade belum diisi; type 'none' = Type belum dipilih
     * @return Collection<int,array<string,mixed>>
     */
    public function rows(int $year, int $month, array $filters = []): Collection
    {
        $range  = ReportingPeriod::dateRange($year, $month);
        $period = sprintf('%04d-%02d', $year, $month);

        $q = DB::table('timesheets as t')
            ->join('employee as e', 'e.employee_id', '=', 't.employee_id')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->leftJoin('employee_hr_profile as h', 'h.employee_id', '=', 'e.employee_id')
            ->leftJoin('grades as g', 'g.id', '=', 'h.grade_id')
            ->join('delivery_projects as p', 'p.id', '=', 't.delivery_projects_id')
            ->whereNull('t.deleted_at')
            ->whereNotNull('t.delivery_projects_id')
            ->where('t.status', 'approved')
            ->whereBetween('t.date', [$range['start']->toDateString(), $range['end']->toDateString()]);

        if (!empty($filters['project_id'])) {
            $q->where('t.delivery_projects_id', (int) $filters['project_id']);
        }
        if (!empty($filters['q'])) {
            $like = '%' . addcslashes(trim($filters['q']), '%_\\') . '%';
            $q->where(function ($w) use ($like) {
                $w->where('e.eci', 'like', $like)
                    ->orWhereRaw("CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')) LIKE ?", [$like]);
            });
        }

        $raw = $q->groupBy('t.employee_id', 't.delivery_projects_id', DB::raw("COALESCE(t.presence,'')"), 'e.eci', 'b.first_name', 'b.last_name', 'p.name', 'h.grade_id', 'g.name')
            ->selectRaw("t.employee_id, t.delivery_projects_id AS project_id, COALESCE(t.presence,'') AS presence,
                e.eci, b.first_name, b.last_name, p.name AS project_name, h.grade_id, g.name AS grade_name,
                COUNT(DISTINCT t.date) AS days")
            ->orderBy('b.first_name')->orderBy('p.name')->orderBy('presence')
            ->get();

        $fallback = $this->qualificationGrades($raw->whereNull('grade_id')->pluck('employee_id')->unique()->all());
        $gradeOf  = [];
        foreach ($raw as $r) {
            $gradeOf[(int) $r->employee_id] = $r->grade_id ? (int) $r->grade_id : ($fallback[$r->employee_id][0] ?? null);
        }

        $chosen    = $this->chosenTypes($period, $raw, $gradeOf);
        $typeNames = TimesheetRateType::query()->pluck('name', 'id');
        $selectable = TimesheetRateType::query()->where('is_selectable', true)->pluck('id')->all();
        $asOf      = $range['end']->toDateString();
        $version   = $this->rates->versionFor($asOf);
        $matrix    = $this->rates->matrix($version);

        $rows = $raw->map(function ($r) use ($chosen, $typeNames, $selectable, $matrix, $fallback) {
            // Sumber grade: profil HR (utama). Bila kosong, Level tertinggi dari Employee Qualification (tipe Certification).
            $gradeId = $r->grade_id ? (int) $r->grade_id : null;
            $gradeName = $r->grade_name;
            $gradeSource = $gradeId ? 'hr' : null;
            if (!$gradeId && isset($fallback[$r->employee_id])) {
                [$gradeId, $gradeName] = $fallback[$r->employee_id];
                $gradeSource = 'qualification';
            }
            $key  = $r->employee_id . '|' . $r->project_id . '|' . $r->presence;
            $pick = $chosen[$key] ?? null;
            $typeId = $pick['type_id'] ?? null;
            // Type lama yang sudah tidak bisa dipilih tidak dihitung, supaya angkanya tidak menyesatkan.
            $usable = $typeId !== null && in_array($typeId, $selectable, true);
            $rate = $usable && $gradeId ? ($matrix[$typeId][$gradeId] ?? null) : null;

            return [
                'key'         => $key,
                'employee_id' => (int) $r->employee_id,
                'project_id'  => (int) $r->project_id,
                'presence'    => $r->presence,
                'eci'         => $r->eci,
                'name'        => TimesheetFormService::personName($r->first_name, $r->last_name),
                'project'     => $r->project_name,
                'grade_id'    => $gradeId,
                'grade'       => $gradeName,
                'grade_source' => $gradeSource,
                'days'        => (int) $r->days,
                'type_id'     => $typeId,
                'type'        => $typeId !== null ? ($typeNames[$typeId] ?? null) : null,
                'inherited'   => (bool) ($pick['inherited'] ?? false),
                'inherited_from' => $pick['from'] ?? null,
                'rate'        => $rate,
                'total'       => $rate === null ? null : round($rate * (int) $r->days, 2),
                'flag'        => $this->flag($usable, $gradeId, $rate),
            ];
        });

        return $rows->filter(function ($row) use ($filters) {
            $g = $filters['grade_id'] ?? '';
            if ($g === 'none' && $row['grade_id'] !== null) {
                return false;
            }
            if ($g !== '' && $g !== 'none' && $row['grade_id'] !== (int) $g) {
                return false;
            }
            $t = $filters['type'] ?? '';
            if ($t === 'none' && $row['type_id'] !== null) {
                return false;
            }
            if ($t !== '' && $t !== 'none' && $row['type_id'] !== (int) $t) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Simpan atau hapus pilihan Type untuk satu kunci pada satu periode.
     *
     * @throws InvalidArgumentException  pesan siap ditampilkan
     */
    public function setType(string $period, int $employeeId, int $projectId, string $presence, ?int $typeId, ?int $byEmployeeId): void
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }
        $where = ['employee_id' => $employeeId, 'delivery_project_id' => $projectId, 'presence' => $presence, 'period' => $period];

        if ($typeId === null) {
            DB::table('timesheet_recap_types')->where($where)->delete();

            return;
        }
        $type = TimesheetRateType::query()->find($typeId);
        if (!$type || !$type->is_selectable) {
            throw new InvalidArgumentException('Type tidak dapat dipilih.');
        }

        $now = now();
        $gradeId = $this->currentGradeId($employeeId);
        $exists = DB::table('timesheet_recap_types')->where($where)->exists();
        if ($exists) {
            DB::table('timesheet_recap_types')->where($where)->update(['rate_type_id' => $typeId, 'grade_id' => $gradeId, 'updated_by' => $byEmployeeId, 'updated_at' => $now]);
        } else {
            DB::table('timesheet_recap_types')->insert($where + ['rate_type_id' => $typeId, 'grade_id' => $gradeId, 'updated_by' => $byEmployeeId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Grade karyawan saat ini: profil HR, atau cadangan dari Employee Qualification. */
    private function currentGradeId(int $employeeId): ?int
    {
        $hr = DB::table('employee_hr_profile')->where('employee_id', $employeeId)->value('grade_id');
        if ($hr) {
            return (int) $hr;
        }

        return $this->qualificationGrades([$employeeId])[$employeeId][0] ?? null;
    }

    /**
     * Pilihan Type per kunci untuk satu periode. Periode yang belum punya pilihan sendiri memakai pilihan
     * periode terakhir sebelumnya untuk karyawan, project, dan presence yang sama, asalkan grade karyawan
     * masih sama dengan saat Type dipilih (grade berubah berarti Type kosong lagi).
     *
     * @param  array<int,int|null>  $gradeOf  employee_id => grade saat ini
     */
    private function chosenTypes(string $period, Collection $raw, array $gradeOf = []): array
    {
        if ($raw->isEmpty()) {
            return [];
        }
        $employeeIds = $raw->pluck('employee_id')->unique()->all();
        $projectIds  = $raw->pluck('project_id')->unique()->all();

        $out = [];
        $all = DB::table('timesheet_recap_types')
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('delivery_project_id', $projectIds)
            ->where('period', '<=', $period)
            ->orderBy('period') // periode lebih baru menimpa yang lama di bawah
            ->get();
        foreach ($all as $r) {
            $now = $gradeOf[(int) $r->employee_id] ?? null;
            $then = isset($r->grade_id) && $r->grade_id !== null ? (int) $r->grade_id : null;
            if ($r->period !== $period && $now !== null && $then !== null && $now !== $then) {
                continue;
            }
            $out[$r->employee_id . '|' . $r->delivery_project_id . '|' . $r->presence] = [
                'type_id'   => (int) $r->rate_type_id,
                'inherited' => $r->period !== $period,
                'from'      => $r->period !== $period ? $r->period : null,
            ];
        }

        return $out;
    }

    /**
     * Grade cadangan untuk karyawan yang profil HR-nya belum punya grade: Level tertinggi di Employee Qualification
     * (tipe Certification), dicocokkan ke master `grades` lewat nama tanpa akhiran " Consultant".
     * Level yang tidak cocok dengan master (mis. "Trainee") tidak dipakai, supaya tidak menebak.
     *
     * @param  int[]  $employeeIds
     * @return array<int, array{0:int,1:string}>  employee_id => [grade_id, nama grade]
     */
    public function qualificationGrades(array $employeeIds): array
    {
        if (!$employeeIds) {
            return [];
        }
        $byLevel = [];
        foreach (DB::table('grades')->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'sort_order']) as $g) {
            $byLevel[mb_strtolower(trim(preg_replace('/\s*Consultant$/', '', $g->name)))] = [(int) $g->id, $g->name, (int) $g->sort_order];
        }
        $best = [];
        $levels = DB::table('employee_qualification')->whereIn('employee_id', $employeeIds)
            ->where('qualification_type', 'Certification')->whereNotNull('qualification_level')
            ->get(['employee_id', 'qualification_level']);
        foreach ($levels as $l) {
            $hit = $byLevel[mb_strtolower(trim($l->qualification_level))] ?? null;
            if ($hit && (!isset($best[$l->employee_id]) || $hit[2] > $best[$l->employee_id][2])) {
                $best[$l->employee_id] = $hit;
            }
        }

        return array_map(fn ($h) => [$h[0], $h[1]], $best);
    }

    private function flag(bool $typeUsable, $gradeId, ?float $rate): ?string
    {
        if (!$typeUsable) {
            return 'no_type';
        }
        if (!$gradeId) {
            return 'no_grade';
        }

        return $rate === null ? 'no_rate' : null;
    }
}
