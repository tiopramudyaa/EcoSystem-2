<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Services\MasterSignatureService;
use App\Support\SessionUser;
use App\Support\SignatureOptions;
use Illuminate\Http\Request;

/** Tanda tangan milik pengguna yang login (hanya karyawan, hanya miliknya sendiri). */
class MySignatureController extends Controller
{
    use ChecksMenuAccess;

    public function __construct(private MasterSignatureService $signatures)
    {
    }

    public function status()
    {
        return response()->json(['success' => true, 'has_signature' => (bool) $this->signatures->file($this->me())]);
    }

    public function image()
    {
        $file = $this->signatures->file($this->me());
        abort_if(!$file, 404);

        return response()->file($file['path'], [
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function upload(Request $request)
    {
        $id = $this->me();
        $action = $this->signatures->file($id) ? 'update' : 'create';
        abort_unless($this->menuAllowed("my-profile.section.basic_data.signature.{$action}"), 403,
            $action === 'update' ? 'Your role does not allow replacing your signature.' : 'Your role does not allow adding a signature.');
        $request->validate(['signature' => 'required|file|max:1024'] + SignatureOptions::RULES, SignatureOptions::MESSAGES);
        try {
            // Isi berkas diperiksa dan digambar ulang oleh ImageSanitizer (PNG/JPG saja).
            $this->signatures->store($id, $request->file('signature')->getRealPath(), null, SignatureOptions::from($request));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function delete()
    {
        $this->signatures->delete($this->me());

        return response()->json(['success' => true]);
    }

    // ── Master > Employee: melihat status, dan HR menghapus tanda tangan yang keliru ──

    public function employeeStatus(int $id)
    {
        $this->allow('view');

        return response()->json(['success' => true, 'has_signature' => (bool) $this->signatures->file($id), 'can_view' => $this->can('update')]);
    }

    public function employeeImage(int $id)
    {
        $this->allow('update'); // gambar hanya untuk yang boleh mengelola data karyawan
        $file = $this->signatures->file($id);
        abort_if(!$file, 404);

        return response()->file($file['path'], ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function employeeDelete(int $id)
    {
        $this->allow('update');
        $this->signatures->delete($id, $this->me());

        return response()->json(['success' => true]);
    }

    private function can(string $action): bool
    {
        return $this->menuAllowed("employee.section.basic_data.{$action}");
    }

    private function allow(string $action): void
    {
        abort_unless($this->can($action), 403, 'Your role does not allow this action.');
    }

    private function me(): int
    {
        $user = SessionUser::fromSession(session('user'));
        abort_unless($user && $user->type === 'employee', 403, 'Only employees have a signature.');

        return $user->id;
    }
}
