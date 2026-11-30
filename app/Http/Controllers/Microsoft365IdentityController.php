<?php

namespace App\Http\Controllers;

use App\Jobs\SyncM365DirectoryJob;
use App\Models\AuditLog;
use App\Models\AuthUser;
use App\Models\M365SyncRun;
use App\Models\M365SyncSetting;
use App\Services\Microsoft365\M365DirectoryClient;
use App\Services\Microsoft365\M365IdentityConfig;
use App\Support\MicrosoftLoginSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class Microsoft365IdentityController extends Controller
{
    public function index(M365DirectoryClient $client, M365IdentityConfig $identity)
    {
        $setting = M365SyncSetting::current();
        $groups = [];
        $groupsError = null;

        if ($client->isConfigured()) {
            try {
                $groups = Cache::remember('m365-security-groups', now()->addMinutes(10), fn () => $client->securityGroups());
            } catch (Throwable $e) {
                $groupsError = $e->getMessage();
            }
        }

        $admins = AuthUser::query()
            ->join('employee as e', 'e.employee_id', '=', 'auth_users.employee_id')
            ->leftJoin('employee_basic_data as ebd', 'ebd.employee_id', '=', 'e.employee_id')
            ->join('employee_role_assignment as era', 'era.employee_id', '=', 'e.employee_id')
            ->join('employee_role as er', 'er.id', '=', 'era.role_id')
            ->where('er.name', config('roles.admin_role_name', 'EC Administrator'))
            ->where('auth_users.is_active', true)
            ->whereNotNull('auth_users.password')
            ->where('auth_users.password', '<>', '')
            ->select('auth_users.id', 'auth_users.email', 'auth_users.username', DB::raw("TRIM(CONCAT(COALESCE(ebd.first_name, ''), ' ', COALESCE(ebd.last_name, ''))) as name"))
            ->distinct()->orderBy('name')->get();

        return view('admin.microsoft-365', [
            'configured' => $client->isConfigured(),
            'secretStored' => $identity->hasStoredSecret(),
            'secretConfigured' => $identity->hasUsableSecret(),
            'setting' => $setting,
            'groups' => $groups,
            'groupsError' => $groupsError,
            'admins' => $admins,
            'runs' => M365SyncRun::query()->latest()->limit(20)->get(),
            'preview' => $setting->latestPreview,
        ]);
    }

    public function credentials(Request $request, M365IdentityConfig $identity): RedirectResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'client_id' => ['required', 'uuid'],
            'client_secret' => ['nullable', 'string', 'min:8', 'max:2048'],
        ]);

        if (blank($validated['client_secret'] ?? null) && ! $identity->hasUsableSecret()) {
            throw ValidationException::withMessages([
                'client_secret' => 'Client secret is required the first time this App Registration is saved.',
            ]);
        }

        // One shared store: the same credentials serve "Login with Microsoft" and the directory sync.
        $before = [
            'enabled' => MicrosoftLoginSettings::enabled(),
            'tenant_id' => MicrosoftLoginSettings::storedTenantId(),
            'client_id' => MicrosoftLoginSettings::storedClientId(),
        ];
        $enabled = $request->boolean('identity_enabled');
        $result = MicrosoftLoginSettings::save(
            $enabled,
            $validated['tenant_id'],
            $validated['client_id'],
            $validated['client_secret'] ?? null,
        );

        [$auditType, $auditId] = MicrosoftLoginSettings::auditTarget();
        AuditLog::recordAction(
            module: 'Security',
            auditableType: $auditType,
            auditableId: $auditId,
            event: 'updated',
            recordLabel: 'Microsoft 365 identity',
            description: 'updated Microsoft 365 identity configuration'.($result['secret_changed'] ? ' (client secret replaced)' : ''),
            old: $before,
            new: ['enabled' => $enabled, 'tenant_id' => $validated['tenant_id'], 'client_id' => $validated['client_id']],
        );

        $identity->forget();
        Cache::forget('m365-security-groups');

        return back()->with('success', $result['identity_changed']
            ? 'App Registration saved. Select the security group again, then run a fresh preview.'
            : 'App Registration configuration saved.');
    }

    public function test(M365DirectoryClient $client): RedirectResponse
    {
        $setting = M365SyncSetting::current();
        try {
            $client->testConnection();
            Cache::forget('m365-security-groups');
            $setting->update([
                'last_connection_test_at' => now(), 'last_connection_test_ok' => true,
                'last_connection_error' => null,
            ]);

            return back()->with('success', 'Microsoft 365 connection and required directory permissions are working.');
        } catch (Throwable $e) {
            $setting->update([
                'last_connection_test_at' => now(), 'last_connection_test_ok' => false,
                'last_connection_error' => mb_substr($e->getMessage(), 0, 4000),
            ]);

            return back()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, M365DirectoryClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'group_id' => ['required', 'string', 'max:191'],
            'break_glass_auth_user_id' => ['required', 'integer', 'exists:auth_users,id'],
        ]);
        if (! $client->isConfigured()) {
            return back()->with('error', 'Configure the dedicated Microsoft 365 Identity App Registration first.');
        }

        try {
            $group = collect($client->securityGroups())->firstWhere('id', $validated['group_id']);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! $group) {
            return back()->withErrors(['group_id' => 'Select a valid Microsoft 365 security group.']);
        }
        if (! $this->isBreakGlassAdmin((int) $validated['break_glass_auth_user_id'])) {
            return back()->withErrors(['break_glass_auth_user_id' => 'Select an active EC Administrator account with a local password.']);
        }

        $setting = M365SyncSetting::current();
        $changed = $setting->group_id !== $group['id']
            || $setting->break_glass_auth_user_id !== (int) $validated['break_glass_auth_user_id'];
        $setting->update([
            'group_id' => $group['id'], 'group_name' => $group['displayName'],
            'break_glass_auth_user_id' => (int) $validated['break_glass_auth_user_id'],
            'mode' => $changed ? M365SyncSetting::MODE_PREVIEW : $setting->mode,
            'latest_preview_run_id' => $changed ? null : $setting->latest_preview_run_id,
        ]);

        return back()->with('success', $changed
            ? 'Organization scope saved. Enforcement is paused until a fresh preview is activated.'
            : 'Microsoft 365 organization settings saved.');
    }

    public function preview(): RedirectResponse
    {
        return $this->queue(M365SyncRun::ACTION_PREVIEW, 'Preview queued. Refresh this page after the queue worker runs.');
    }

    public function activate(Request $request): RedirectResponse
    {
        $validated = $request->validate(['preview_run_id' => ['required', 'integer']]);
        $setting = M365SyncSetting::current();
        if ((int) $setting->latest_preview_run_id !== (int) $validated['preview_run_id']) {
            return back()->with('error', 'That preview is no longer current. Run a new preview.');
        }

        return $this->queue(
            M365SyncRun::ACTION_ACTIVATE,
            'Activation queued. It will apply only if Microsoft 365 still exactly matches the preview.',
            (int) $validated['preview_run_id']
        );
    }

    public function sync(): RedirectResponse
    {
        if (! M365SyncSetting::current()->isEnforced()) {
            return back()->with('error', 'Enforcement is paused. Activate a fresh preview first.');
        }

        return $this->queue(M365SyncRun::ACTION_SYNC, 'Microsoft 365 sync queued.');
    }

    public function pause(): RedirectResponse
    {
        $setting = M365SyncSetting::current();
        $setting->update(['mode' => filled($setting->group_id) ? M365SyncSetting::MODE_PREVIEW : M365SyncSetting::MODE_DISABLED]);

        return back()->with('success', 'Microsoft 365 enforcement paused. Existing account states were not changed.');
    }

    private function queue(string $action, string $message, ?int $previewRunId = null): RedirectResponse
    {
        $setting = M365SyncSetting::current();
        if (! filled($setting->group_id) || ! $setting->break_glass_auth_user_id) {
            return back()->with('error', 'Select a security group and break-glass administrator first.');
        }
        if (M365SyncRun::query()->whereIn('status', ['queued', 'running'])->exists()) {
            return back()->with('error', 'Another Microsoft 365 sync is already queued or running.');
        }
        $run = M365SyncRun::queued($action, $setting, $this->currentAuthUserId(), $previewRunId);
        SyncM365DirectoryJob::dispatch($run->id);

        return back()->with('success', $message);
    }

    private function currentAuthUserId(): ?int
    {
        $employeeId = session('user.id');

        return $employeeId ? AuthUser::query()->where('employee_id', $employeeId)->value('id') : null;
    }

    private function isBreakGlassAdmin(int $authUserId): bool
    {
        return DB::table('auth_users as au')->join('employee_role_assignment as era', 'era.employee_id', '=', 'au.employee_id')
            ->join('employee_role as er', 'er.id', '=', 'era.role_id')
            ->where('au.id', $authUserId)->where('au.is_active', true)->whereNotNull('au.password')
            ->where('au.password', '<>', '')
            ->where('er.name', config('roles.admin_role_name', 'EC Administrator'))->exists();
    }
}
