@extends('dashboard')

@section('title', 'Leave & Permit Request')
@section('page-title', 'Leave & Permit Request')
@section('page-subtitle', 'Application ' . $application->application_no)

@section('content')
@php
    $badge = match($application->status) {
        'approved'  => 'bg-green-100 text-green-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'revision'  => 'bg-blue-100 text-blue-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
        default     => 'bg-amber-100 text-amber-700',
    };
    $statusLabel = ['revision' => 'Ask for Edit'][$application->status] ?? ucfirst($application->status);
    $tier = $application->notice_tier;
    $tierLabel = ['standard' => 'On time', 'short' => 'Short notice', 'urgent' => 'Urgent exception'][$tier] ?? null;
    $tierClass = ['standard' => 'bg-green-100 text-green-700', 'short' => 'bg-amber-100 text-amber-800', 'urgent' => 'bg-red-100 text-red-700'][$tier] ?? '';
@endphp

<div class="max-w-4xl mx-auto space-y-5">
    <div class="bg-white rounded-xl p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-5 pb-4 border-b-2 border-gray-100">
            <div>
                <p class="font-mono text-xs font-semibold text-red-800">{{ $application->application_no }}</p>
                <h2 class="text-2xl font-bold text-gray-900 mt-1">{{ $application->employee?->fullNameLabel() ?? '-' }}</h2>
                <p class="text-sm text-gray-500 mt-0.5">{{ $application->leavePermitType?->name }} · {{ $application->start_date->format('d M Y') }}@if($application->start_date->ne($application->end_date)) to {{ $application->end_date->format('d M Y') }}@endif · {{ $application->total_days + 0 }} day(s)</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($tierLabel)<span class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ $tierClass }}">{{ $tierLabel }}@if($application->notice_days !== null) · {{ $application->notice_days }} day(s) ahead @endif</span>@endif
                <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ $badge }}">{{ $statusLabel }}</span>
            </div>
        </div>

        @if(in_array($tier, ['short', 'urgent'], true))
            <div class="mb-5 rounded-lg border {{ $tier === 'urgent' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-800' }} px-4 py-3 text-sm">
                <p class="font-semibold">{{ $tier === 'urgent' ? 'Urgent exception: this request is below the minimum notice.' : 'Short notice: below the standard lead time.' }}</p>
                <p class="mt-1 whitespace-pre-line">{{ $application->notice_justification ?: 'No justification was written (logged by HR).' }}</p>
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Reason</p>
                <p class="text-sm text-gray-900 whitespace-pre-line">{{ $application->reason }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Backup</p>
                <p class="text-sm text-gray-900">{{ $application->backup?->fullNameLabel() ?? ($application->no_backup ? 'No backup needed (the employee confirmed this with their supervisor)' : 'None named') }}</p>
                @if($application->handover_notes)
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mt-3 mb-1">Handover notes</p>
                    <p class="text-sm text-gray-900 whitespace-pre-line">{{ $application->handover_notes }}</p>
                @endif
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl p-6 shadow-sm">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide mb-3">Approval steps</h3>
        <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @foreach($application->approvals as $approval)
                @php $dot = match($approval->status) { 'approved' => 'bg-green-500', 'rejected' => 'bg-red-500', 'skipped' => 'bg-gray-300', default => 'bg-amber-400' }; @endphp
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full {{ $dot }}"></span>
                    <span class="text-gray-700">{{ $approval->step_name }}</span>
                    @if($approval->acted_at)<span class="text-gray-400">· {{ $approval->actor?->fullNameLabel() }} · {{ $approval->acted_at->format('d M') }}</span>@endif
                    @if($approval->notes)<span class="text-gray-400 italic">"{{ $approval->notes }}"</span>@endif
                </span>
            @endforeach
        </div>
    </div>

    @if($canAct)
        <div class="bg-white rounded-xl p-6 shadow-sm space-y-4" id="lpDecision" data-id="{{ $application->id }}">
            <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Your decision</h3>
            <textarea id="lpNote" rows="2" maxlength="500" placeholder="Note (required when rejecting or asking for an edit)..."
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800"></textarea>
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="lpDecide('approve')" class="px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90">Approve</button>
                <button type="button" onclick="lpDecide('revision')" class="px-5 py-2.5 border border-amber-300 text-amber-800 text-sm font-semibold rounded-lg hover:bg-amber-50">Ask for Edit</button>
                <button type="button" onclick="lpDecide('reject')" class="px-5 py-2.5 border border-red-300 text-red-700 text-sm font-semibold rounded-lg hover:bg-red-50">Reject</button>
            </div>
        </div>
    @elseif($application->isOpen())
        <p class="text-sm text-gray-500 text-center">This application is not waiting for your decision right now.</p>
    @endif
</div>
@endsection

@push('scripts')
<script>
async function lpDecide(kind) {
    const box = document.getElementById('lpDecision');
    const note = document.getElementById('lpNote').value.trim();
    if (kind !== 'approve' && note.length < 3) { showToast('Write a note: it is shown to the employee.', 'warning'); return; }

    const url = `/api/hr-general/leave-permit/applications/${box.dataset.id}/${kind}`;
    const body = kind === 'approve' ? { notes: note || null } : (kind === 'reject' ? { rejection_reason: note } : { revision_notes: note });
    box.querySelectorAll('button').forEach(b => b.disabled = true);
    try {
        const res = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify(body),
        });
        const json = await res.json();
        if (json.success) { showToast(json.message, 'success'); setTimeout(() => location.href = @json(route('general.approvals.index')), 700); return; }
        showToast(json.message || 'Could not save the decision.', 'error');
    } catch (e) { showToast('Could not reach the server.', 'error'); }
    box.querySelectorAll('button').forEach(b => b.disabled = false);
}
</script>
@endpush
