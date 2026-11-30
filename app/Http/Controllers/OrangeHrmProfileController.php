<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\OrangeHrm\OrangeHrmProfile;
use App\Support\OrangeHrmDirectory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class OrangeHrmProfileController extends Controller
{
    public function show(int $id)
    {
        $actor = $this->actor($id);
        $sections = [];
        foreach (DB::table('orangehrm_profile_sections')->where('employee_id', $id)->pluck('payload', 'section') as $section => $payload) {
            if (!$this->canView($actor, $section)) {
                continue;
            }
            $data = $this->decode($payload);
            unset($data['custom_values']);
            $files = [];
            if (in_array($section, ['attachments', 'photos'], true)) {
                foreach ($data as $index => $file) {
                    $files[] = ['index' => $index, 'name' => $file['name'] ?: 'Download file'];
                    $data[$index] = Arr::except($file, ['path', 'name', 'mime']);
                }
            }
            $sections[$section] = [
                'label' => OrangeHrmProfile::SECTIONS[$section][0],
                'values' => Arr::dot($data),
                'files' => $files,
            ];
        }

        $employee = DB::table('employee_basic_data')->where('employee_id', $id)->first(['first_name', 'last_name']);
        return response()->view('master.employee.orangehrm-profile', compact('id', 'employee', 'sections'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function download(int $id, string $section, int $index)
    {
        $actor = $this->actor($id);
        abort_unless(in_array($section, ['attachments', 'photos'], true) && $this->canView($actor, $section), 403);
        $payload = DB::table('orangehrm_profile_sections')->where('employee_id', $id)->where('section', $section)->value('payload');
        $file = $payload ? ($this->decode($payload)[$index] ?? null) : null;
        abort_unless($file && preg_match('~^orangehrm/files/[a-f0-9]{64}$~D', $file['path'] ?? ''), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file['path']), 404);
        $name = basename(str_replace('\\', '/', preg_replace('/[\x00-\x1F\x7F]/', '', $file['name'] ?? '')));
        return $disk->download($file['path'], $name ?: 'orangehrm-file', [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function actor(int $id): Employee
    {
        abort_unless(OrangeHrmDirectory::enabled() && OrangeHrmDirectory::includes($id), 404);
        $actor = session('user.type') === 'employee' ? Employee::find(session('user.id')) : null;
        abort_unless($actor?->hasPermission('employee.section.basic_data.view'), 403);
        return $actor;
    }

    private function canView(Employee $actor, string $section): bool
    {
        if (!isset(OrangeHrmProfile::SECTIONS[$section])) {
            return false;
        }
        foreach (array_slice(OrangeHrmProfile::SECTIONS[$section], 1) as $permission) {
            $slug = $permission === 'offboarding' ? 'general.offboarding.list' : "employee.section.$permission.view";
            if (!$actor->hasPermission($slug)) {
                return false;
            }
        }
        return true;
    }

    private function decode(string $payload): array
    {
        return json_decode(Crypt::decryptString($payload), true, 512, JSON_THROW_ON_ERROR);
    }
}
