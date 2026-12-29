<?php

namespace App\Http\Controllers;

use App\Services\TimesheetApprovalFlow;
use App\Support\SessionUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Calendar > Timesheet Approval (slug calendar.timesheet-approval): antrean approval bertingkat
 * timesheet project. Satu paket = karyawan + project + period. Hanya penyetuju level aktif yang
 * dapat menyetujui atau menolak; aturannya dijaga oleh TimesheetApprovalFlow.
 */
class TimesheetPackageApprovalController extends Controller
{
    public function __construct(private TimesheetApprovalFlow $flow)
    {
    }

    private function me(): int
    {
        $u = SessionUser::fromSession(session('user'));
        abort_unless($u, 401);

        return (int) $u->id;
    }

    public function index(Request $request)
    {
        $me = $this->me();
        $tab = $request->query('tab') === 'history' ? 'history' : 'queue';
        $f = [
            'q'       => mb_substr(trim((string) $request->query('q', '')), 0, 80),
            'project' => (int) $request->query('project', 0) ?: null,
            'period'  => preg_match('/^\d{4}-\d{2}$/', (string) $request->query('period', '')) ? $request->query('period') : null,
            'result'  => in_array($request->query('result'), ['approved', 'rejected', 'cancelled', 'pending'], true) ? $request->query('result') : null,
        ];

        $data = ['tab' => $tab, 'f' => $f, 'queue' => [], 'queuePager' => null, 'history' => null];
        if ($tab === 'queue') {
            $data['queuePager'] = $this->flow->queuePage($me, $f, (int) $request->query('page', 1));
            $data['queue'] = $data['queuePager']['rows'];
        } else {
            $data['history'] = $this->flow->historyPage($me, $f, (int) $request->query('page', 1));
        }
        $data['filtered'] = (bool) array_filter($f);

        // Pencarian dan filter memuat ulang hanya daftar (tanpa layout), jadi terasa langsung.
        if ($request->ajax() || $request->query('partial')) {
            return response(view('calendar.partials.approval-list', $data)->render())
                ->header('X-Waiting-Count', (string) $this->flow->pendingCount($me));
        }

        return view('calendar.timesheet-approval', $data + [
            'waiting' => $this->flow->pendingCount($me),
            'options' => $this->flow->filterOptions($me),
        ]);
    }

    /** Isi paket: entri timesheet per hari, untuk panel detail. */
    public function entries(int $id)
    {
        $b = DB::table('timesheet_approval_batches')->find($id);
        abort_unless($b, 404);
        $me = $this->me();
        $involved = DB::table('timesheet_approval_steps')->where('batch_id', $id)->where('approver_employee_id', $me)->exists() || (int) $b->employee_id === $me;
        abort_unless($involved, 403);

        $rows = $this->flow->packageRows($b)->whereIn('status', ['submitted', 'approved', 'rejected'])->orderBy('date')->orderBy('start_time')
            ->get(['date', 'start_time', 'end_time', 'duration_minutes', 'presence', 'location', 'description', 'status']);

        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => [
            'date' => substr((string) $r->date, 0, 10), 'time' => substr((string) $r->start_time, 0, 5) . ' - ' . substr((string) $r->end_time, 0, 5),
            'hours' => round($r->duration_minutes / 60, 1), 'presence' => ucfirst((string) $r->presence), 'location' => $r->location,
            'description' => $r->description, 'status' => $r->status,
        ])]);
    }

    public function approve(Request $request, int $id)
    {
        return $this->act(fn () => $this->flow->approvePackage($id, $this->me(), $request->input('note')), 'Approved.');
    }

    public function reject(Request $request, int $id)
    {
        $reason = (string) $request->input('reason', '');

        return $this->act(fn () => $this->flow->rejectPackage($id, $this->me(), $reason), 'Rejected.');
    }

    /** Approve semua paket terpilih yang sedang menunggu orang ini. Tiap paket diproses terpisah. */
    public function bulk(Request $request)
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
        if (!$ids) {
            return response()->json(['success' => false, 'message' => 'Select at least one package.'], 422);
        }
        // Satu permintaan tidak boleh menahan server terlalu lama: sama dengan ukuran satu halaman antrean.
        if (count($ids) > 50) {
            return response()->json(['success' => false, 'message' => 'Select at most 50 packages at a time.'], 422);
        }
        $done = 0;
        $failed = [];
        foreach ($ids as $id) {
            try {
                $this->flow->approvePackage($id, $this->me());
                $done++;
            } catch (RuntimeException $e) {
                $failed[] = '#' . $id . ': ' . $e->getMessage();
            } catch (\Throwable $e) {
                Log::error('Bulk package approve failed: ' . $e->getMessage());
                $failed[] = '#' . $id . ': unexpected error';
            }
        }

        return response()->json([
            'success' => $done > 0,
            'message' => $done . ' package(s) approved' . ($failed ? ', ' . count($failed) . ' skipped.' : '.'),
            'failed'  => $failed,
        ], $done > 0 ? 200 : 422);
    }

    private function act(callable $run, string $ok)
    {
        try {
            $result = $run();

            return response()->json(['success' => true, 'message' => $ok, 'result' => $result]);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Timesheet package action failed: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Something went wrong. Try again.'], 500);
        }
    }
}
