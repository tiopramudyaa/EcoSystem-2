@extends('dashboard')

@section('title', 'Microsoft 365 Identity')
@section('page-title', 'Microsoft 365 Identity')
@section('page-subtitle', 'SSO and organization access synchronized from one Entra security group')

@section('content')
@php
    $modeStyles = [
        'disabled' => 'bg-gray-100 text-gray-700',
        'preview' => 'bg-amber-100 text-amber-800',
        'enforced' => 'bg-emerald-100 text-emerald-800',
    ];
    $counts = $preview?->counts ?? [];
    $credentialsStored = filled($setting->tenant_id) && filled($setting->client_id) && $secretConfigured;
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @unless($credentialsStored)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
            <div class="flex gap-3"><i class="fas fa-triangle-exclamation mt-1"></i><div>
                <p class="font-semibold">Dedicated App Registration is not configured</p>
                <p class="mt-1 text-xs leading-relaxed">Complete the form below. In Entra, add delegated <strong>User.Read</strong>, application <strong>User.Read.All</strong> and <strong>GroupMember.Read.All</strong>, grant admin consent, and register <code>{{ route('microsoft.callback') }}</code> as a Web redirect URI.</p>
            </div></div>
        </div>
    @endunless

    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold text-gray-900">App Registration</h2>
                <p class="mt-1 text-xs text-gray-500">Credentials are encrypted with the application key. The client secret can be replaced but is never displayed again.</p>
            </div>
            <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $setting->identity_enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700' }}">{{ $setting->identity_enabled ? 'LOGIN ENABLED' : 'LOGIN DISABLED' }}</span>
        </div>
        <form method="POST" action="{{ route('admin.microsoft-365.credentials') }}" autocomplete="off" class="space-y-4">
            @csrf
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-gray-700">Directory (tenant) ID</label>
                    <input name="tenant_id" required value="{{ old('tenant_id', $setting->tenant_id) }}" placeholder="00000000-0000-0000-0000-000000000000" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-gray-700">Application (client) ID</label>
                    <input name="client_id" required value="{{ old('client_id', $setting->client_id) }}" placeholder="00000000-0000-0000-0000-000000000000" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-500 focus:ring-blue-500">
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-gray-700">Client secret value</label>
                    <input type="password" name="client_secret" autocomplete="new-password" placeholder="{{ $secretConfigured ? 'Stored securely - leave blank to keep it' : 'Enter the secret value (not secret ID)' }}" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-500 focus:ring-blue-500">
                    <p class="mt-1 text-[11px] {{ $secretConfigured ? 'text-emerald-600' : 'text-gray-400' }}">{{ $secretConfigured ? 'An encrypted secret is stored.' : ($secretStored ? 'The stored secret cannot be decrypted; replace it.' : 'Required on first save.') }}</p>
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-gray-700">Web redirect URI</label>
                    <input readonly value="{{ route('microsoft.callback') }}" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-600">
                    <p class="mt-1 text-[11px] text-gray-400">Copy this exact URL into Entra Authentication → Web.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                <label class="inline-flex items-center gap-2 text-xs font-medium text-gray-700">
                    <input type="checkbox" name="identity_enabled" value="1" @checked(old('identity_enabled', $setting->identity_enabled)) class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    Enable Microsoft login and directory connection
                </label>
                <button class="rounded-lg bg-gray-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-black">Save App Registration</button>
            </div>
        </form>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 px-6 py-5">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="font-semibold text-gray-900">Connection & enforcement</h2>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $modeStyles[$setting->mode] ?? $modeStyles['disabled'] }}">{{ strtoupper($setting->mode) }}</span>
                </div>
                <p class="mt-1 text-xs text-gray-500">A failed or incomplete Graph response aborts the whole run without changing accounts.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.microsoft-365.test') }}">@csrf
                    <button {{ !$configured ? 'disabled' : '' }} class="rounded-lg border border-gray-300 px-4 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">Test connection</button>
                </form>
                @if($setting->isEnforced())
                    <form method="POST" action="{{ route('admin.microsoft-365.sync') }}">@csrf
                        <button class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Sync now</button>
                    </form>
                    <form method="POST" action="{{ route('admin.microsoft-365.pause') }}" onsubmit="return confirm('Pause enforcement? Existing account states will remain unchanged.')">@csrf
                        <button class="rounded-lg border border-amber-300 px-4 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50">Pause</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="grid gap-4 px-6 py-4 text-xs sm:grid-cols-3">
            <div><p class="text-gray-400">Credentials</p><p class="mt-1 font-semibold {{ $configured ? 'text-emerald-700' : ($credentialsStored ? 'text-amber-700' : 'text-red-700') }}">{{ $configured ? 'Ready' : ($credentialsStored ? 'Stored, but disabled' : 'Missing') }}</p></div>
            <div><p class="text-gray-400">Permission health</p><p class="mt-1 font-semibold {{ $setting->last_connection_test_ok ? 'text-emerald-700' : 'text-gray-700' }}">{{ $setting->last_connection_test_at ? ($setting->last_connection_test_ok ? 'Passed' : 'Failed') : 'Not tested' }}</p></div>
            <div><p class="text-gray-400">Last connection test</p><p class="mt-1 font-semibold text-gray-700">{{ $setting->last_connection_test_at?->format('d M Y H:i') ?? '-' }}</p></div>
        </div>
        @if($setting->last_connection_error)
            <div class="mx-6 mb-5 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $setting->last_connection_error }}</div>
        @endif
    </section>

    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h2 class="font-semibold text-gray-900">Organization scope</h2>
            <p class="mt-1 text-xs text-gray-500">Only enabled Member users in this group (including nested membership) are eligible. Guests are excluded.</p>
        </div>
        @if($groupsError)
            <div class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">{{ $groupsError }}</div>
        @endif
        <form method="POST" action="{{ route('admin.microsoft-365.update') }}" class="grid gap-4 md:grid-cols-[1fr_1fr_auto] md:items-end">
            @csrf
            <div>
                <label class="mb-1.5 block text-xs font-semibold text-gray-700">Entra security group</label>
                <select name="group_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Select a security group</option>
                    @if($setting->group_id && !collect($groups)->contains('id', $setting->group_id))
                        <option value="{{ $setting->group_id }}" selected>{{ $setting->group_name ?: $setting->group_id }}</option>
                    @endif
                    @foreach($groups as $group)
                        <option value="{{ $group['id'] }}" @selected(old('group_id', $setting->group_id) === $group['id'])>{{ $group['displayName'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1.5 block text-xs font-semibold text-gray-700">Break-glass local administrator</label>
                <select name="break_glass_auth_user_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-500 focus:ring-blue-500">
                    <option value="">Select an EC Administrator</option>
                    @foreach($admins as $admin)
                        <option value="{{ $admin->id }}" @selected((int)old('break_glass_auth_user_id', $setting->break_glass_auth_user_id) === $admin->id)>{{ $admin->name ?: $admin->username }} - {{ $admin->email }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-gray-400">This account remains active and can always use its local password.</p>
            </div>
            <button {{ !$configured ? 'disabled' : '' }} class="rounded-lg bg-gray-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-black disabled:opacity-50">Save scope</button>
        </form>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-gray-900">Safe activation</h2>
                <p class="mt-1 text-xs text-gray-500">Preview performs no account writes. Activation fetches the directory again and rejects a changed snapshot.</p>
            </div>
            <div class="flex gap-2">
                <form method="POST" action="{{ route('admin.microsoft-365.preview') }}">@csrf
                    <button {{ !$setting->group_id || !$setting->break_glass_auth_user_id ? 'disabled' : '' }} class="rounded-lg border border-blue-300 px-4 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50">Preview sync</button>
                </form>
                @if($preview && $preview->status === 'success')
                    <form method="POST" action="{{ route('admin.microsoft-365.activate') }}" onsubmit="return confirm('Activate enforcement using this preview? Accounts outside the group will be disabled and their sessions revoked.')">@csrf
                        <input type="hidden" name="preview_run_id" value="{{ $preview->id }}">
                        <button {{ ($counts['conflicts'] ?? 0) > 0 ? 'disabled' : '' }} class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">Activate enforcement</button>
                    </form>
                @endif
            </div>
        </div>

        @if($preview && $preview->status === 'success')
            <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
                @foreach([
                    'matched' => 'Matched', 'unmatched_graph' => 'M365 only', 'unmatched_local' => 'Local only',
                    'conflicts' => 'Conflicts', 'to_link' => 'To link', 'to_disable' => 'To disable', 'to_reactivate' => 'Reactivate'
                ] as $key => $label)
                    <div class="rounded-lg border border-gray-100 bg-gray-50 p-3"><p class="text-[10px] uppercase tracking-wide text-gray-400">{{ $label }}</p><p class="mt-1 text-xl font-semibold {{ $key === 'to_disable' && ($counts[$key] ?? 0) ? 'text-red-700' : 'text-gray-900' }}">{{ $counts[$key] ?? 0 }}</p></div>
                @endforeach
            </div>
            <div class="mt-3 flex flex-wrap gap-4 text-[11px] text-gray-500">
                <span>Snapshot #{{ $preview->id }} · {{ $preview->completed_at?->format('d M Y H:i:s') }}</span>
                <span>{{ $counts['eligible_members'] ?? 0 }} eligible members</span>
                <span>{{ $counts['guests_excluded'] ?? 0 }} guests excluded</span>
                <span>{{ $counts['disabled_excluded'] ?? 0 }} disabled M365 users excluded</span>
            </div>
            @if(($counts['conflicts'] ?? 0) > 0)
                <div class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-xs text-red-700">Activation is blocked until all identity conflicts are resolved.</div>
            @endif
        @else
            <div class="mt-5 rounded-lg border border-dashed border-gray-300 px-4 py-8 text-center text-xs text-gray-500">No successful preview for the current scope.</div>
        @endif
    </section>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="border-b border-gray-100 px-6 py-4"><h2 class="font-semibold text-gray-900">Sync history</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 text-left text-xs">
                <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-500"><tr><th class="px-5 py-3">Run</th><th class="px-5 py-3">Action</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Group</th><th class="px-5 py-3">Summary</th><th class="px-5 py-3">Time</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($runs as $run)
                    <tr class="align-top"><td class="px-5 py-3 font-mono text-gray-500">#{{ $run->id }}</td><td class="px-5 py-3 font-medium text-gray-800">{{ ucfirst($run->action) }}</td><td class="px-5 py-3"><span class="rounded-full px-2 py-1 text-[10px] font-semibold {{ $run->status === 'success' ? 'bg-emerald-100 text-emerald-700' : ($run->status === 'failed' || $run->status === 'stale' ? 'bg-red-100 text-red-700' : 'bg-blue-100 text-blue-700') }}">{{ strtoupper($run->status) }}</span></td><td class="px-5 py-3 text-gray-600">{{ $run->group_name ?: '-' }}</td><td class="max-w-sm px-5 py-3 text-gray-600">@if($run->error)<span class="text-red-700">{{ $run->error }}</span>@elseif($run->counts){{ $run->counts['matched'] ?? 0 }} matched · {{ $run->counts['to_disable'] ?? 0 }} disabled @else-@endif</td><td class="whitespace-nowrap px-5 py-3 text-gray-500">{{ $run->created_at?->format('d M H:i') }}</td></tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">No sync runs yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
