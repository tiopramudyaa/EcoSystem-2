<?php

namespace App\Services;

use App\Models\EmployeeHistory;
use App\Models\EmployeeHrProfile;
use App\Services\HrProfile\ImageSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tanda tangan di master data karyawan (employee_hr_profile.signature_path), hanya bagian
 * tanda tangan. Format path dan disk sama dengan layanan HR profile di branch merge_z,
 * supaya data yang sudah diunggah tetap terbaca setelah branch itu digabung.
 */
class MasterSignatureService
{
    private const DISK = EmployeeHrProfile::FILE_DISK;

    /** @throws \InvalidArgumentException pesan aman untuk pengguna */
    public function store(int $employeeId, string $tmpPath, ?int $actorId = null, array $options = []): void
    {
        $clean = ImageSanitizer::sanitize($tmpPath, 'signature', $options);
        $path = sprintf('hr-profile/signature/%d-%s.%s', $employeeId, Str::random(24), $clean['extension']);
        if (!Storage::disk(self::DISK)->put($path, $clean['bytes'])) {
            throw new \InvalidArgumentException('The image could not be saved. Please try again.');
        }
        try {
            $byOther = $actorId !== null && $actorId !== $employeeId;
            $old = $this->write($employeeId, $path, $byOther ? 'Signature uploaded by administrator' : 'Signature uploaded', $actorId);
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path); // jangan menyisakan berkas yatim
            throw $e;
        }
        $this->drop($old);
    }

    public function delete(int $employeeId, ?int $actorId = null): bool
    {
        if (!EmployeeHrProfile::where('employee_id', $employeeId)->whereNotNull('signature_path')->exists()) {
            return false;
        }
        $this->drop($this->write($employeeId, null, 'Signature removed', $actorId));

        return true;
    }

    /** @return array{path: string, mime: string}|null berkas di disk privat */
    public function file(int $employeeId): ?array
    {
        $rel = EmployeeHrProfile::signaturePathOf($employeeId);
        if (!$rel || str_contains($rel, '..') || !str_starts_with($rel, 'hr-profile/')) {
            return null;
        }

        return ['path' => Storage::disk(self::DISK)->path($rel), 'mime' => str_ends_with($rel, '.png') ? 'image/png' : 'image/jpeg'];
    }

    private function write(int $employeeId, ?string $path, string $action, ?int $actorId = null): ?string
    {
        $actorId ??= $employeeId;

        return DB::transaction(function () use ($employeeId, $path, $action, $actorId) {
            $profile = EmployeeHrProfile::where('employee_id', $employeeId)->lockForUpdate()->first()
                ?: new EmployeeHrProfile(['employee_id' => $employeeId]);
            $old = $profile->signature_path;
            $profile->forceFill(['signature_path' => $path, 'updated_by' => $actorId])->save();
            // Hanya peristiwanya yang dicatat, bukan isi gambar.
            EmployeeHistory::create([
                'employee_id' => $employeeId, 'action' => $action, 'description' => 'HR profile: ' . strtolower($action),
                'performed_by' => $actorId, 'performed_at' => now(),
            ]);

            return $old;
        });
    }

    private function drop(?string $old): void
    {
        if ($old && str_starts_with($old, 'hr-profile/')) {
            Storage::disk(self::DISK)->delete($old);
        }
    }
}
