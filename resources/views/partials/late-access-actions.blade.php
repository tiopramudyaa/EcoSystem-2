{{-- Tombol di kepala daftar Late Access. Settings hanya untuk pengelola periode global (RPMO). --}}
<div class="ml-auto flex flex-wrap gap-2">
    @if(\App\Support\LateAccessApproval::canManageSettings(\App\Models\Employee::find(session('user')['id'] ?? 0)))
    <button type="button" onclick="openLateSettings()" class="px-4 py-2 text-sm font-semibold rounded-lg border bg-white text-gray-700 border-gray-300 hover:bg-gray-50 inline-flex items-center gap-1.5"><i class="fas fa-cog text-xs"></i> Settings</button>
    @endif
    <button type="button" id="exApproveAll" onclick="approveExAll()" class="hidden px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 disabled:opacity-40 transition-all items-center gap-1.5"><i class="fas fa-check-double text-xs mr-1.5"></i><span id="exApproveAllLabel">Approve All</span></button>
</div>
