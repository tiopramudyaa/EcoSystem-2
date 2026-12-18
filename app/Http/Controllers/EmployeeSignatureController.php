<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Services\MasterSignatureService;
use App\Services\TimesheetFormService;
use App\Support\SessionUser;
use App\Support\SignatureOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Master > Employee Signatures: administrator mengelola gambar tanda tangan karyawan,
 * satu per satu atau massal. Hanya mengisi gambar di data karyawan; menandatangani
 * timesheet tetap dilakukan orangnya sendiri. Izin per aksi dipasang di route.
 */
class EmployeeSignatureController extends Controller
{
    use ChecksMenuAccess;

    private const PAGE = 'master.employee-signature';

    public function __construct(private MasterSignatureService $signatures)
    {
    }

    public function index()
    {
        return view('master.signature.index', [
            'canUpload' => $this->menuAllowed(self::PAGE . '.upload'),
            'canBulk'   => $this->menuAllowed(self::PAGE . '.bulk'),
            'canDelete' => $this->menuAllowed(self::PAGE . '.delete'),
        ]);
    }

    public function list(Request $request)
    {
        $v = $request->validate([
            'q' => 'nullable|string|max:100', 'status' => 'nullable|in:with,without', 'page' => 'nullable|integer|min:1',
        ]);

        $q = $this->employees()->where('e.is_active', 1);
        if (!empty($v['q'])) {
            $like = '%' . addcslashes($v['q'], '%_\\') . '%';
            $q->where(fn ($w) => $w->where('e.eci', 'like', $like)
                ->orWhereRaw("CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')) LIKE ?", [$like]));
        }
        $total = (clone $q)->count();
        $with  = (clone $q)->whereNotNull('h.signature_path')->count();
        if (($v['status'] ?? null) === 'with') {
            $q->whereNotNull('h.signature_path');
        } elseif (($v['status'] ?? null) === 'without') {
            $q->whereNull('h.signature_path');
        }

        $page = $q->orderBy('b.first_name')->orderBy('e.employee_id')->paginate(
            25,
            ['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name', 'h.signature_path', 'h.updated_at', 'h.updated_by'],
            'page',
            $v['page'] ?? 1
        );
        $actors = DB::table('employee_basic_data')->whereIn('employee_id', collect($page->items())->pluck('updated_by')->filter()->unique())
            ->get(['employee_id', 'first_name', 'last_name'])->keyBy('employee_id');

        return response()->json([
            'success' => true,
            'summary' => ['total' => $total, 'with' => $with, 'without' => $total - $with],
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'data' => collect($page->items())->map(function ($r) use ($actors) {
                $by = $r->updated_by ? ($actors[$r->updated_by] ?? null) : null;

                return [
                    'employee_id' => (int) $r->employee_id, 'eci' => $r->eci,
                    'name' => TimesheetFormService::personName($r->first_name, $r->last_name),
                    'has_signature' => (bool) $r->signature_path,
                    'updated_at' => $r->updated_at ? date('d M Y H:i', strtotime($r->updated_at)) : null,
                    'updated_by' => $by ? TimesheetFormService::personName($by->first_name, $by->last_name) : null,
                ];
            })->values(),
        ]);
    }

    /** Unggah massal: cocokkan nama berkas (Eclectic ID) dengan karyawan sebelum dikirim. */
    public function match(Request $request)
    {
        $v = $request->validate(['ecis' => 'required|array|max:200', 'ecis.*' => 'string|max:100']);
        $found = $this->employees()->whereIn('e.eci', $v['ecis'])
            ->get(['e.employee_id', 'e.eci', 'e.is_active', 'b.first_name', 'b.last_name', 'h.signature_path']);

        return response()->json(['success' => true, 'data' => $found->map(fn ($r) => [
            'employee_id' => (int) $r->employee_id, 'eci' => $r->eci, 'is_active' => (bool) $r->is_active,
            'name' => TimesheetFormService::personName($r->first_name, $r->last_name),
            'has_signature' => (bool) $r->signature_path,
        ])->values()]);
    }

    /** Satu berkas per permintaan, juga untuk unggah massal (ada hasil per berkas). */
    public function upload(Request $request)
    {
        $v = $request->validate(['employee_id' => 'required|integer|exists:employee,employee_id', 'signature' => 'required|file|max:1024'] + SignatureOptions::RULES, SignatureOptions::MESSAGES);
        try {
            $this->signatures->store((int) $v['employee_id'], $request->file('signature')->getRealPath(), $this->actor(), SignatureOptions::from($request));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function delete(Request $request)
    {
        $v = $request->validate(['employee_id' => 'required|integer|exists:employee,employee_id']);
        $this->signatures->delete((int) $v['employee_id'], $this->actor());

        return response()->json(['success' => true]);
    }

    public function image(int $id)
    {
        $file = $this->signatures->file($id);
        abort_if(!$file, 404);

        return response()->file($file['path'], ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function employees()
    {
        return DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->leftJoin('employee_hr_profile as h', 'h.employee_id', '=', 'e.employee_id');
    }

    private function actor(): ?int
    {
        $user = SessionUser::fromSession(session('user'));

        return $user && $user->type === 'employee' ? $user->id : null;
    }
}
