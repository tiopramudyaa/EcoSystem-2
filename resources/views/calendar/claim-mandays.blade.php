@extends('dashboard')
@section('title', 'Claim Mandays')
@section('page-title', 'Claim Mandays')
@section('page-subtitle', $isApprover ? 'Review and approve Mandays claims' : 'Claim your Support timesheets against the Mandays quota')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
        <div class="flex items-center gap-2.5">
            @if($canGoToTimesheets)
            <a href="{{ route('calendar.timesheets') }}" class="inline-flex items-center gap-1.5 px-3 py-2 mr-1 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200" title="Back to Timesheets">
                <i class="fas fa-arrow-left text-xs"></i>
                <span>Back</span>
            </a>
            @endif
            <div class="w-9 h-9 rounded-xl primary-gradient flex items-center justify-center shadow-sm">
                <i class="fas fa-file-invoice text-white text-sm"></i>
            </div>
            <div>
                <h1 class="text-xl font-bold text-gray-900 leading-tight">Claim Mandays</h1>
                <p class="text-xs text-gray-400 mt-0.5">
                    @if($isApprover)
                        Every Support claim is listed here. Open a claim to approve or reject it.
                    @else
                        Select the Support timesheets that belong together and claim the Mandays you used.
                    @endif
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" id="clmExportBtn" onclick="openClaimExport()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <i class="fas fa-file-excel text-green-600 text-xs"></i>
                <span id="clmExportLabel">Export Claims</span>
            </button>
            @if($canCreate)
            <button type="button" onclick="openClaimModal()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                New Claim
            </button>
            @endif
        </div>
    </div>

    <!-- Status cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-4">
        <div id="clmCardAll" class="bg-white rounded-xl border-2 border-red-600 px-4 py-3.5 hover:shadow-md transition-all duration-200 cursor-pointer select-none" onclick="filterClaims('')">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-2">Total</p>
            <p class="text-2xl font-bold text-gray-700 leading-none" id="clmStatTotal">0</p>
        </div>
        <div id="clmCardSubmitted" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-yellow-200 transition-all duration-200 cursor-pointer select-none" onclick="filterClaims('submitted')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-yellow-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">{{ $isApprover ? 'Pending Review' : 'Submitted' }}</p>
            </div>
            <p class="text-2xl font-bold text-yellow-600 leading-none" id="clmStatSubmitted">0</p>
        </div>
        <div id="clmCardApproved" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-green-200 transition-all duration-200 cursor-pointer select-none" onclick="filterClaims('approved')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Approved</p>
            </div>
            <p class="text-2xl font-bold text-green-600 leading-none" id="clmStatApproved">0</p>
        </div>
        <div id="clmCardRejected" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-red-200 transition-all duration-200 cursor-pointer select-none" onclick="filterClaims('rejected')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Rejected</p>
            </div>
            <p class="text-2xl font-bold text-red-600 leading-none" id="clmStatRejected">0</p>
        </div>
    </div>

    <!-- List -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        {{-- Bulk bar: shown while rows are ticked. Approve and Reject act on the claims that are still waiting. --}}
        <div id="clmBulkBar" class="hidden items-center justify-between gap-3 px-4 py-2.5 bg-purple-50 border-b border-purple-100">
            <p class="text-xs font-semibold text-purple-800"><span id="clmSelCount">0</span> selected<span id="clmSelWaiting" class="font-normal text-purple-700"></span></p>
            <div class="flex items-center gap-2">
                @if($isApprover)
                <button type="button" id="clmBulkApproveBtn" onclick="openClaimBulk('approve')" class="px-3 py-1.5 text-xs font-semibold text-white primary-gradient rounded-lg hover:opacity-90 transition-all disabled:opacity-40 disabled:cursor-not-allowed">Approve</button>
                <button type="button" id="clmBulkRejectBtn" onclick="openClaimBulk('reject')" class="px-3 py-1.5 text-xs font-semibold text-red-700 bg-white border border-red-300 rounded-lg hover:bg-red-50 transition-all disabled:opacity-40 disabled:cursor-not-allowed">Reject</button>
                @endif
                <button type="button" onclick="clearClaimSelection()" class="px-3 py-1.5 text-xs font-semibold text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-all">Clear</button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left" style="min-width:1000px;">
                <thead id="clmHead" class="bg-gray-50"></thead>
                <tbody id="clmBody"></tbody>
            </table>
        </div>
        {{-- Totals of the rows the filters show. --}}
        <div id="clmSummary" class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-3 border-t border-gray-200 bg-gray-50 text-xs text-gray-600"></div>
    </div>
</div>

{{-- ── New Claim modal ───────────────────────────────────────────────────── --}}
@if($canCreate)
<div id="claimModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-3">
    <div class="bg-white rounded-2xl w-full max-w-[1400px] h-[94vh] shadow-2xl overflow-hidden flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">New Claim</h3>
                <p class="text-xs text-gray-400 mt-0.5">Pick a ticket, tick the timesheets it covers, then enter the MD you consumed.</p>
            </div>
            <button type="button" onclick="closeClaimModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">&#10005;</button>
        </div>

        {{-- Wide screens: timesheets on the left, the claim itself on the right. Narrow screens stack them. --}}
        <form id="claimForm" class="flex-1 min-h-0 flex flex-col lg:flex-row overflow-y-auto lg:overflow-hidden" onsubmit="submitClaim(event)">
            <div class="flex-1 min-w-0 flex flex-col gap-4 p-6 lg:min-h-0">
                <div>
                    <label for="clmTicket" class="block text-xs font-semibold text-gray-600 mb-1.5">Ticket <span class="text-red-500">*</span></label>
                    <select id="clmTicket" onchange="onClaimTicketChange()"
                        class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50 hover:bg-white transition-colors">
                        <option value="">Select a Ticket</option>
                    </select>
                    <p id="clmTicketHint" class="mt-1 text-xs text-gray-400">Every ticket with your Support timesheets is listed.</p>
                </div>

                <div class="flex-1 flex flex-col min-h-[260px] lg:min-h-0">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Timesheets <span class="text-red-500">*</span> <span id="clmTsCount" class="font-normal text-gray-400"></span></label>
                    <div class="flex-1 min-h-0 border border-gray-200 rounded-lg overflow-auto">
                        <table class="min-w-full text-left">
                            <thead class="bg-gray-50 sticky top-0 shadow-sm">
                                <tr class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">
                                    <th class="px-3 py-3 w-10"><input type="checkbox" id="clmSelectAll" class="w-4 h-4 rounded border-gray-300" onchange="toggleAllClaimTimesheets(this.checked)"></th>
                                    <th class="px-3 py-3 whitespace-nowrap text-right">No</th>
                                    <th class="px-3 py-3 whitespace-nowrap">Activity Date</th>
                                    <th class="px-3 py-3 whitespace-nowrap">Time</th>
                                    <th class="px-3 py-3 whitespace-nowrap">Duration</th>
                                    <th class="px-3 py-3 whitespace-nowrap text-right">Days</th>
                                    <th class="px-3 py-3 w-full">Description</th>
                                    <th class="px-3 py-3 whitespace-nowrap">Claim</th>
                                </tr>
                            </thead>
                            <tbody id="clmTsBody">
                                <tr><td colspan="8" class="px-3 py-10 text-center text-xs text-gray-400">Select a ticket to see its timesheets.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-1.5 text-xs text-gray-400">Days = duration divided by 8 hours. The MD you claim may be higher than the days selected, but never higher than Remaining.</p>
                </div>
            </div>

            <div class="lg:w-80 flex-shrink-0 lg:overflow-y-auto border-t lg:border-t-0 lg:border-l border-gray-100 bg-gray-50/60 p-5 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Submit Date <span class="font-normal text-gray-400">(always today)</span></label>
                    <input type="date" id="clmSubmitDate" readonly
                        class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-100 text-gray-500 cursor-not-allowed">
                    <p id="clmPeriod" class="mt-1 text-xs text-gray-400"></p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
                    <div class="px-4 py-3">
                        <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-widest mb-0.5">Customer</p>
                        <p class="text-sm font-semibold text-gray-700 break-words" id="clmCustomer">-</p>
                    </div>
                    <div class="grid grid-cols-3 divide-x divide-gray-100">
                        <div class="px-4 py-3">
                            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-widest mb-0.5">Quota MD</p>
                            <p class="text-sm font-bold text-gray-700" id="clmQuota">-</p>
                        </div>
                        <div class="px-4 py-3">
                            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-widest mb-0.5">Remaining</p>
                            <p class="text-sm font-bold text-gray-700" id="clmRemaining">-</p>
                        </div>
                        <div class="px-4 py-3">
                            <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-widest mb-0.5">After Claim</p>
                            <p class="text-sm font-bold text-gray-700" id="clmAfter">-</p>
                        </div>
                    </div>
                    <div class="flex items-center justify-between px-4 py-3">
                        <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-widest">Total Days Selected</p>
                        <p id="clmTotalDays" class="text-2xl font-bold text-gray-800 leading-none">0</p>
                    </div>
                </div>

                <div>
                    <label for="clmMd" class="block text-xs font-semibold text-gray-600 mb-1.5">MD Consumed <span class="text-red-500">*</span></label>
                    <input type="number" id="clmMd" step="0.01" min="0.01" placeholder="e.g. 1.5" required oninput="updateClaimAfter()"
                        class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-white">
                    <p id="clmMdError" class="hidden mt-1 text-xs text-red-500"></p>
                    <p id="clmMdWarn" class="hidden mt-1.5 px-2.5 py-2 rounded-lg bg-yellow-100 text-yellow-700 text-xs"></p>
                </div>

                <div>
                    <label for="clmNotes" class="block text-xs font-semibold text-gray-600 mb-1.5">Notes <span class="text-gray-400 font-normal">(optional)</span></label>
                    <textarea id="clmNotes" rows="3" maxlength="1000" placeholder="Anything the approver should know"
                        class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent resize-none bg-white"></textarea>
                </div>
            </div>
        </form>

        <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100 flex-shrink-0 bg-gray-50/40">
            <p class="text-xs text-gray-400"><span class="text-red-500">*</span> Required fields</p>
            <div class="flex gap-2">
                <button type="button" onclick="closeClaimModal()" class="px-5 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
                <button type="submit" form="claimForm" id="clmSubmitBtn" class="px-8 py-2 text-sm font-semibold text-white primary-gradient hover:opacity-90 transition-all shadow-sm rounded-lg">Submit Claim</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ── Bulk approve / reject modal ───────────────────────────────────────── --}}
@if($isApprover)
<div id="clmBulkModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="text-base font-bold text-gray-900" id="clmBulkTitle">Approve claims</h3>
            <p class="text-xs text-gray-400 mt-0.5" id="clmBulkText"></p>
        </div>
        <div class="p-6 space-y-3">
            <div id="clmBulkReasonBox" class="hidden">
                <label for="clmBulkReason" class="block text-xs font-semibold text-gray-600 mb-1.5">Reason for rejection <span class="text-red-500">*</span></label>
                <textarea id="clmBulkReason" rows="3" maxlength="1000" placeholder="Tell the employees what to fix"
                    class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent resize-none bg-gray-50 hover:bg-white transition-colors"></textarea>
            </div>
            <p id="clmBulkResult" class="hidden text-xs text-red-600 whitespace-pre-line"></p>
        </div>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-100 bg-gray-50/40">
            <button type="button" onclick="closeClaimBulk()" class="px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button type="button" id="clmBulkConfirm" onclick="confirmClaimBulk()" class="px-5 py-2 text-sm font-semibold text-white primary-gradient hover:opacity-90 transition-all shadow-sm rounded-lg">Confirm</button>
        </div>
    </div>
</div>
@endif

{{-- ── Claim detail modal ────────────────────────────────────────────────── --}}
<div id="claimDetailModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-3">
    <div class="bg-white rounded-2xl w-full max-w-6xl shadow-2xl overflow-hidden flex flex-col max-h-[94vh]">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-lg font-bold text-gray-900" id="cdTitle">Claim</h3>
                    <span id="cdStatus"></span>
                </div>
                <p class="text-xs text-gray-400 mt-0.5" id="cdSubtitle"></p>
            </div>
            <button type="button" onclick="closeClaimDetail()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">&#10005;</button>
        </div>

        <div class="overflow-y-auto flex-1 min-h-0 p-6 space-y-5">
            <div id="cdFlag" class="hidden px-4 py-3 rounded-lg bg-yellow-100 text-yellow-700 text-sm font-medium"></div>

            <div id="cdTicket" class="rounded-xl border border-gray-200 px-4 py-3"></div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3" id="cdFacts"></div>

            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1.5">Quota of this employee on this ticket</p>
                <div id="cdQuota" class="grid grid-cols-2 md:grid-cols-5 gap-3"></div>
            </div>

            <div id="cdNotesBox" class="hidden">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1">Notes</p>
                <p class="text-sm text-gray-700 whitespace-pre-line" id="cdNotes"></p>
            </div>

            <div id="cdRejectBox" class="hidden p-3 bg-red-50 border border-red-200 rounded-lg">
                <p class="text-xs font-semibold text-red-700 mb-0.5">Rejection reason</p>
                <p class="text-sm text-red-800 whitespace-pre-line" id="cdRejectReason"></p>
            </div>

            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1.5">Timesheets in this claim</p>
                <div class="border border-gray-200 rounded-lg overflow-auto">
                    <table class="min-w-full text-left">
                        <thead class="bg-gray-50">
                            <tr class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">
                                <th class="px-4 py-3 whitespace-nowrap text-right">No</th>
                                <th class="px-4 py-3 whitespace-nowrap">Activity Date</th>
                                <th class="px-4 py-3 whitespace-nowrap">Time</th>
                                <th class="px-4 py-3 whitespace-nowrap">Duration</th>
                                <th class="px-4 py-3 whitespace-nowrap text-right">Days</th>
                                <th class="px-4 py-3">Where</th>
                                <th class="px-4 py-3 w-full">Work Description</th>
                            </tr>
                        </thead>
                        <tbody id="cdTsBody"></tbody>
                        <tfoot id="cdTsFoot" class="bg-gray-50"></tfoot>
                    </table>
                </div>
            </div>

            <div id="cdHistoryBox">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1.5">{{ $isApprover ? 'Other claims on this ticket' : 'Your other claims on this ticket' }}</p>
                <div id="cdHistory"></div>
            </div>

            <div id="cdRejectForm" class="hidden">
                <label for="cdReason" class="block text-xs font-semibold text-gray-600 mb-1.5">Reason for rejection <span class="text-red-500">*</span></label>
                <textarea id="cdReason" rows="3" maxlength="1000" placeholder="Tell the employee what to fix"
                    class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent resize-none bg-gray-50 hover:bg-white transition-colors"></textarea>
            </div>
        </div>

        <div id="cdFooter" class="hidden items-center justify-end gap-2 px-6 py-4 border-t border-gray-100 flex-shrink-0 bg-gray-50/40">
            <button type="button" id="cdRejectBtn" onclick="startRejectClaim()" class="px-4 py-2 bg-white text-red-700 text-sm font-semibold rounded-lg border border-red-300 hover:bg-red-50 transition-all">Reject</button>
            <button type="button" id="cdConfirmRejectBtn" onclick="confirmRejectClaim()" class="hidden px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Confirm Reject</button>
            <button type="button" id="cdApproveBtn" onclick="approveClaim()" class="px-5 py-2 text-sm font-semibold text-white primary-gradient hover:opacity-90 transition-all shadow-sm rounded-lg">Approve</button>
        </div>
    </div>
</div>

<script src="/js/custom-dropdown.js?v={{ filemtime(public_path('js/custom-dropdown.js')) }}"></script>
<script>
    window.claimIsApprover = {{ $isApprover ? 'true' : 'false' }};
    window.claimCanCreate  = {{ $canCreate ? 'true' : 'false' }};
</script>
<script src="/js/calendar-claim-mandays.js?v={{ filemtime(public_path('js/calendar-claim-mandays.js')) }}"></script>
@endsection
