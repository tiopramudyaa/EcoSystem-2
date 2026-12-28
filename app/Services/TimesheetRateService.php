<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\TimesheetRate;
use App\Models\TimesheetRateType;
use App\Models\TimesheetRateVersion;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Master Rate Timesheet Recap: matriks tipe insentif x grade dengan riwayat versi.
 *
 * Aturan:
 *  - Versi tidak pernah diubah; menyimpan perubahan selalu membuat versi baru.
 *  - Satu tanggal berlaku hanya boleh dipakai satu versi.
 *  - Sel kosong berarti rate belum ada (rekap menandainya, tidak menghitung 0).
 *    Angka 0 berarti memang tidak berhak.
 *  - Kolom grade mengikuti tabel `grades` yang aktif.
 */
class TimesheetRateService
{
    public const MAX_AMOUNT = 99999999.99;

    /** @return \Illuminate\Support\Collection<int,Grade> */
    public function grades()
    {
        return Grade::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    /** @return \Illuminate\Support\Collection<int,TimesheetRateType> */
    public function types()
    {
        return TimesheetRateType::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return \Illuminate\Support\Collection<int,TimesheetRateVersion> terbaru di atas */
    public function versions()
    {
        return TimesheetRateVersion::query()->orderByDesc('effective_from')->get();
    }

    /** Versi yang berlaku pada tanggal tertentu (terbaru yang effective_from-nya belum lewat). */
    public function versionFor(Carbon|string $date): ?TimesheetRateVersion
    {
        $date = Carbon::parse($date)->toDateString();

        return TimesheetRateVersion::query()
            ->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Matriks sebuah versi: [rate_type_id][grade_id] => float. Sel yang tidak ada tidak termuat.
     *
     * @return array<int,array<int,float>>
     */
    public function matrix(?TimesheetRateVersion $version): array
    {
        if (!$version) {
            return [];
        }
        $out = [];
        foreach (TimesheetRate::query()->where('version_id', $version->id)->get() as $r) {
            $out[$r->rate_type_id][$r->grade_id] = (float) $r->amount;
        }

        return $out;
    }

    /** Rate satu tipe dan grade pada tanggal tertentu; null bila belum ada. */
    public function rateFor(int $typeId, ?int $gradeId, Carbon|string $date): ?float
    {
        if (!$gradeId) {
            return null;
        }
        $version = $this->versionFor($date);
        if (!$version) {
            return null;
        }
        $amount = TimesheetRate::query()
            ->where('version_id', $version->id)
            ->where('rate_type_id', $typeId)
            ->where('grade_id', $gradeId)
            ->value('amount');

        return $amount === null ? null : (float) $amount;
    }

    /**
     * Simpan matriks sebagai versi baru.
     *
     * @param  array<int|string,array<int|string,mixed>>  $cells  [rate_type_id][grade_id] => angka atau '' (kosong)
     * @throws InvalidArgumentException  pesan siap ditampilkan ke pengguna
     */
    public function saveVersion(array $cells, string $effectiveFrom, ?string $note, ?int $employeeId): TimesheetRateVersion
    {
        try {
            $effective = Carbon::createFromFormat('Y-m-d', $effectiveFrom)->startOfDay();
        } catch (\Throwable) {
            throw new InvalidArgumentException('The effective date is not valid.');
        }
        if (TimesheetRateVersion::query()->whereDate('effective_from', $effective->toDateString())->exists()) {
            throw new InvalidArgumentException('A version with the effective date ' . $effective->format('d M Y') . ' already exists. Choose another date.');
        }

        $typeIds  = $this->types()->pluck('id')->all();
        $gradeIds = $this->grades()->pluck('id')->all();

        $rows = [];
        foreach ($cells as $typeId => $byGrade) {
            if (!in_array((int) $typeId, $typeIds, true) || !is_array($byGrade)) {
                continue;
            }
            foreach ($byGrade as $gradeId => $value) {
                if (!in_array((int) $gradeId, $gradeIds, true)) {
                    continue;
                }
                if ($value === null || trim((string) $value) === '') {
                    continue;
                }
                $normalized = str_replace(',', '.', trim((string) $value));
                if (!is_numeric($normalized) || (float) $normalized < 0 || (float) $normalized > self::MAX_AMOUNT) {
                    throw new InvalidArgumentException('Each rate must be a number from 0 to ' . number_format(self::MAX_AMOUNT, 2, ',', '.') . '.');
                }
                $rows[] = ['rate_type_id' => (int) $typeId, 'grade_id' => (int) $gradeId, 'amount' => round((float) $normalized, 2)];
            }
        }

        $latest = $this->versions()->first();
        if ($latest && $this->sameCells($this->matrix($latest), $rows)) {
            throw new InvalidArgumentException('Nothing changed compared with the latest version.');
        }

        return DB::transaction(function () use ($effective, $note, $employeeId, $rows, $latest) {
            $version = TimesheetRateVersion::create([
                'effective_from' => $effective->toDateString(),
                'note'           => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
                'created_by'     => $employeeId,
            ]);
            $now = now();
            foreach (array_chunk(array_map(fn ($r) => $r + [
                'version_id' => $version->id, 'created_at' => $now, 'updated_at' => $now,
            ], $rows), 200) as $chunk) {
                TimesheetRate::query()->insert($chunk);
            }

            AuditLog::recordAction(
                'Timesheet Recap',
                TimesheetRateVersion::class,
                $version->id,
                'created',
                'Master Rate effective ' . $effective->format('d M Y'),
                'A new Master Rate version was created, effective ' . $effective->format('d M Y') . '.',
                $latest ? ['version_id' => $latest->id, 'effective_from' => $latest->effective_from->toDateString()] : null,
                ['version_id' => $version->id, 'effective_from' => $effective->toDateString(), 'cells' => count($rows)]
            );

            return $version;
        });
    }

    /** @param array<int,array<int,float>> $matrix */
    private function sameCells(array $matrix, array $rows): bool
    {
        $new = [];
        foreach ($rows as $r) {
            $new[$r['rate_type_id']][$r['grade_id']] = (float) $r['amount'];
        }
        ksort($new);
        ksort($matrix);
        foreach ($new as &$g) {
            ksort($g);
        }
        foreach ($matrix as &$g) {
            ksort($g);
        }

        return $new == $matrix;
    }
}
