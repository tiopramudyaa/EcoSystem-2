<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pindahkan klaim MD yang sudah ada ke model Claim Mandays.
 *
 * Sebelum ini setiap timesheet Support membawa md_consumed sendiri dan di-approve per entri.
 * Mulai sekarang kuota hanya berkurang oleh klaim. Supaya sisa kuota (remaining) tiap karyawan
 * dan tiket tidak berubah dan tidak ada entri yang terjebak tanpa jalur approve, setiap timesheet
 * Support berstatus submitted atau approved dijadikan SATU klaim dengan status yang sama.
 *
 *   md_consumed klaim = md_consumed lama, bila kosong = durasi / 480 (8 jam = 1 hari)
 *   submit_date       = tanggal timesheet (date)
 *   approved_by / at  = disalin
 *
 * Timesheet draft dan rejected tidak dijadikan klaim: draft berarti belum diklaim, rejected
 * sudah mengembalikan MD-nya ke kuota. Aman dijalankan ulang (entri yang sudah punya klaim dilewati).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('timesheets')
            ->whereNull('deleted_at')
            ->whereNotNull('ticket_id')
            ->whereNull('delivery_projects_id')
            ->where('is_non_project', false)
            ->whereIn('status', ['submitted', 'approved'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('mandays_claim_timesheets')
                    ->whereColumn('mandays_claim_timesheets.timesheet_id', 'timesheets.id');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($now) {
                DB::transaction(function () use ($rows, $now) {
                    foreach ($rows as $ts) {
                        $md = $ts->md_consumed !== null
                            ? (float) $ts->md_consumed
                            : round(((int) $ts->duration_minutes) / 480, 2);

                        $claimId = DB::table('mandays_claims')->insertGetId([
                            'employee_id'  => $ts->employee_id,
                            'ticket_id'    => $ts->ticket_id,
                            'submit_date'  => $ts->date,
                            'md_consumed'  => $md,
                            'notes'        => null,
                            'status'       => $ts->status,
                            'approved_by'  => $ts->status === 'approved' ? $ts->approved_by : null,
                            'approved_at'  => $ts->status === 'approved' ? $ts->approved_at : null,
                            'period_year'  => $ts->period_year,
                            'period_month' => $ts->period_month,
                            'created_at'   => $ts->created_at ?? $now,
                            'updated_at'   => $now,
                        ]);

                        DB::table('mandays_claim_timesheets')->insert([
                            'mandays_claim_id' => $claimId,
                            'timesheet_id'     => $ts->id,
                        ]);
                    }
                });
            }, 'id');
    }

    public function down(): void
    {
        // Klaim hasil pemindahan dibuang bersama tabelnya oleh migrasi pembuat tabel.
    }
};
