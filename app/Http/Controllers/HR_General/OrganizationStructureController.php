<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\HrProfile\HrProfileService;
use App\Services\OrganizationStructure\ChartLayout;
use App\Services\OrganizationStructure\OrganizationChart;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrganizationStructureController extends Controller
{
    public const MENU = 'general.organization-structure';

    public function __construct(private OrganizationChart $chart, private ChartLayout $layouts)
    {
    }

    public function index(Request $request)
    {
        $validated = $request->validate(['department' => 'nullable|string|max:255']);
        [$department, $departments, $cards] = $this->scope($validated['department'] ?? null);

        return view('hr-general.organization-structure.index', [
            'department' => $department,
            'departments' => $departments,
            'levels' => $cards->groupBy('level'),
            'layout' => $this->layouts->read($department, $cards),
            'canEdit' => Employee::find(session('user.id'))?->hasMenuPermission(self::MENU, 'can_edit') ?? false,
        ]);
    }

    public function save(Request $request)
    {
        $validated = $request->validate([
            'department' => 'nullable|string|max:255',
            'version' => 'required|integer|min:0|max:2147483646',
            'state' => 'required|array:offsets,customRelations,hiddenSystemKeys,dashedKeys',
            'state.offsets' => 'present|array|max:10000',
            'state.offsets.*' => 'required|array:x',
            'state.offsets.*.x' => 'required|numeric|between:-12000,12000',
            'state.customRelations' => 'present|array|list|max:10000',
            'state.customRelations.*' => 'required|array:from,to',
            'state.customRelations.*.from' => 'required|integer|min:1',
            'state.customRelations.*.to' => 'required|integer|min:1',
            'state.hiddenSystemKeys' => 'present|array|list|max:10000',
            'state.hiddenSystemKeys.*' => 'required|string|max:41|regex:/^[1-9][0-9]*:[1-9][0-9]*$/D',
            'state.dashedKeys' => 'present|array|list|max:10000',
            'state.dashedKeys.*' => 'required|string|max:41|regex:/^[1-9][0-9]*:[1-9][0-9]*$/D',
        ]);
        [$department, , $cards] = $this->scope($validated['department'] ?? null);
        $version = (int) $validated['version'];

        if (!$this->layouts->save($department, $version, $validated['state'], $cards)) {
            return response()->json(['message' => 'Tata letak telah diubah. Muat ulang bagan untuk melanjutkan.'], 409);
        }

        return response()->json(['version' => $version + 1]);
    }

    public function photo(int $employee, HrProfileService $profiles)
    {
        abort_unless($this->chart->containsEmployee($employee), 404);
        $file = $profiles->imageFile($employee, 'photo');
        abort_unless($file, 404);

        return response()->file($file['path'], [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function scope(?string $name): array
    {
        $department = $this->chart->departmentKey($name);
        ['departments' => $departments, 'cards' => $cards] = $this->chart->load();
        if ($department !== '' && !isset($departments[$department])) {
            throw ValidationException::withMessages(['department' => 'Departemen tidak tersedia.'])
                ->redirectTo(route('general.organization-structure.index'));
        }

        return [
            $department,
            $departments,
            $department === '' ? $cards : $cards->where('department', $department),
        ];
    }
}
