<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\ListColumnPreference;
use App\Models\ListColumnTemplate;
use App\Support\ListColumns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pengaturan kolom yang tampil di tabel list, pribadi per karyawan. Hanya memengaruhi
 * tampilan: data dan izin melihat list tetap dicek di halaman/endpoint list-nya.
 */
class ListColumnController extends Controller
{
    private function employeeId(): ?int
    {
        $id = session('user.id');

        return $id ? (int) $id : null;
    }

    /** Daftar kolom yang bisa diatur + yang sedang disembunyikan. */
    public function show(string $list): JsonResponse
    {
        $employeeId = $this->employeeId();
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        if (!ListColumns::isValidList($list)) {
            abort(404);
        }

        return response()->json([
            'success' => true,
            'columns' => ListColumns::catalog($list, Employee::find($employeeId)),
            'hidden'  => ListColumns::hiddenFor($list, $employeeId),
            'templates' => $this->templatesFor($list, $employeeId),
        ]);
    }

    /** Template milik karyawan ini untuk satu list (personal; milik orang lain tidak pernah ikut). */
    private function templatesFor(string $list, int $employeeId): array
    {
        return ListColumnTemplate::where('employee_id', $employeeId)
            ->where('list_key', $list)
            ->orderBy('name')
            ->get()
            ->map(fn (ListColumnTemplate $t) => [
                'id'     => $t->id,
                'name'   => $t->name,
                // Kolom yang sudah tidak ada atau terkunci dibuang diam-diam.
                'hidden' => ListColumns::sanitizeHidden($list, $t->hidden),
            ])
            ->values()
            ->all();
    }

    /** Simpan kolom yang disembunyikan. Daftar kosong = kembali ke tampilan standar. */
    public function update(Request $request, string $list): JsonResponse
    {
        $employeeId = $this->employeeId();
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        if (!ListColumns::isValidList($list)) {
            abort(404);
        }

        $data = $request->validate([
            'hidden'   => 'present|array',
            'hidden.*' => 'string|max:60',
        ]);

        $hidden = ListColumns::sanitizeHidden($list, $data['hidden']);

        if (empty($hidden)) {
            ListColumnPreference::where('employee_id', $employeeId)->where('list_key', $list)->delete();
        } else {
            ListColumnPreference::updateOrCreate(
                ['employee_id' => $employeeId, 'list_key' => $list],
                ['hidden' => $hidden]
            );
        }

        return response()->json(['success' => true, 'hidden' => $hidden]);
    }

    /**
     * Simpan template (personal). Nama yang sudah Anda pakai di list ini ditimpa.
     * Template harus menyembunyikan minimal satu kolom: "semua kolom" adalah Tampilan standar.
     */
    public function storeTemplate(Request $request, string $list): JsonResponse
    {
        $employeeId = $this->employeeId();
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        if (!ListColumns::isValidList($list)) {
            abort(404);
        }

        $data = $request->validate([
            'name'     => 'required|string|max:80',
            'hidden'   => 'present|array',
            'hidden.*' => 'string|max:60',
        ]);

        $name   = trim($data['name']);
        $hidden = ListColumns::sanitizeHidden($list, $data['hidden']);

        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Template name is required.'], 422);
        }
        if (empty($hidden)) {
            return response()->json([
                'success' => false,
                'message' => 'Hide at least one column to save a template. Use Standard view to show every column.',
            ], 422);
        }

        $template = ListColumnTemplate::updateOrCreate(
            ['employee_id' => $employeeId, 'list_key' => $list, 'name' => $name],
            ['hidden' => $hidden]
        );

        return response()->json([
            'success'  => true,
            'template' => ['id' => $template->id, 'name' => $template->name, 'hidden' => $hidden],
        ]);
    }

    /** Hapus template milik sendiri. POST, bukan DELETE: verb DELETE diblokir WAF di production. */
    public function destroyTemplate(int $id): JsonResponse
    {
        $employeeId = $this->employeeId();
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        // Template orang lain diperlakukan seolah tidak ada.
        $deleted = ListColumnTemplate::where('id', $id)->where('employee_id', $employeeId)->delete();

        if (!$deleted) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }

        return response()->json(['success' => true]);
    }
}
