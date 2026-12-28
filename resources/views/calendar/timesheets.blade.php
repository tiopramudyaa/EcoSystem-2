@extends('dashboard')
@section('title', 'Timesheets')
@section('page-title', 'Timesheets')
@section('page-subtitle', isset($isHead) && $isHead ? 'Review and approve employee timesheets' : 'Track your working hours')

@section('content')
@php
    $isApprovalMode = isset($isHead) && $isHead;
    // No type at all = no timesheet.log.* function for any of the user's roles (see CalendarController::timesheets()).
    $noLogTypes     = !$isApprovalMode && empty($allowedTypes ?? []);
    $isAdminMode    = isset($isAdmin) && $isAdmin;
    // $isHoSMode is true when the employee holds the Delivery Support Head role
    // (checked against ALL assigned roles in the controller, not just whichever
    // role happens to be "primary" in session - see CalendarController::timesheets()).
    // Delivery Support Users (role_id=2) also have lockedType='support' but do NOT get isHoSMode,
    // so they see support spreadsheet WITHOUT approve/reject buttons.
    $isHoSMode      = isset($isHoS) && $isHoS;
@endphp

<div class="space-y-6">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
        <div>
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl primary-gradient flex items-center justify-center shadow-sm">
                    <i class="fas fa-clock text-white text-sm"></i>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-gray-900 leading-tight">
                        @if($isApprovalMode || $isHoSMode)
                            Timesheet Approval
                        @else
                            Timesheets
                        @endif
                    </h1>
                    <p class="text-xs text-gray-400 mt-0.5">
                        @if($isApprovalMode || $isHoSMode)
                            Review and approve/reject employee timesheet submissions
                        @else
                            Log and manage your working hours
                        @endif
                    </p>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div id="tsPeriodBadge" class="hidden items-center gap-2 px-3 py-1.5 bg-gray-50 border border-gray-200 rounded-lg text-xs text-gray-600">
                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span id="tsBadgeLabel">-</span>
                <span id="tsBadgeStatus" class="font-semibold"></span>
            </div>
            @if(!$isApprovalMode && !$isHoSMode && !$noLogTypes && $can('timesheet.create'))
            <button onclick="openTimesheetModal()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Create Timesheet
            </button>
            <button onclick="openLateAccessModal()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <i class="fas fa-user-clock text-yellow-500 text-xs"></i>
                Request Late Access
            </button>
            @endif
            @if($can('general.reimbursement.from-timesheet'))
            <a href="{{ route('general.reimbursement.from-timesheet') }}" class="inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Create RB
            </a>
            @endif
            @if($can('timesheet.export'))
            <button id="btnTsPrint" onclick="printTimesheetsPdf()" class="hidden items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <i class="fas fa-print text-gray-500 text-xs"></i>
                Print / PDF
            </button>
            @endif
            @if(($lateApproval ?? false) || ($lateView ?? false))
            <button type="button" id="lateReviewBtn" onclick="toggleLateAccess()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <i class="fas fa-user-clock text-yellow-500 text-xs"></i>
                <span id="lateReviewLabel">Review Late Access</span>
            </button>
            @endif
            @if(!empty($exportOptions))
            <button id="btnTsExportNow" onclick="openTsExport()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <i class="fas fa-file-excel text-green-600 text-xs"></i>
                Export Timesheet
            </button>
            @endif
        </div>
    </div>

    <!-- Stats Cards -->
    @if($isApprovalMode || $isHoSMode)
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-4">
        <div id="cardAll" class="bg-white rounded-xl border-2 border-red-600 px-4 py-3.5 hover:shadow-md transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('')">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-2">Total</p>
            <p class="text-2xl font-bold text-gray-700 leading-none" id="statTotal">0</p>
        </div>
        <div id="cardSubmitted" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-yellow-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('submitted')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-yellow-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Pending Review</p>
            </div>
            <p class="text-2xl font-bold text-yellow-600 leading-none" id="statSubmittedCount">0</p>
        </div>
        <div id="cardApproved" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-green-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('approved')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Approved</p>
            </div>
            <p class="text-2xl font-bold text-green-600 leading-none" id="statApprovedCount">0</p>
        </div>
        <div id="cardRejected" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-red-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('rejected')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Rejected</p>
            </div>
            <p class="text-2xl font-bold text-red-600 leading-none" id="statRejectedCount">0</p>
        </div>
    </div>
    @else
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2 mb-4">
        <div id="cardAll" class="bg-white rounded-xl border-2 border-red-600 px-4 py-3.5 hover:shadow-md transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('')">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-2">Total</p>
            <p class="text-2xl font-bold text-gray-700 leading-none" id="statTotal">0</p>
        </div>
        <div id="cardDraft" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-gray-300 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('draft')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Draft</p>
            </div>
            <p class="text-2xl font-bold text-gray-600 leading-none" id="statDraftCount">0</p>
        </div>
        <div id="cardSubmitted" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-yellow-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('submitted')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-yellow-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Submitted</p>
            </div>
            <p class="text-2xl font-bold text-yellow-600 leading-none" id="statSubmittedCount">0</p>
        </div>
        <div id="cardApproved" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-green-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('approved')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Approved</p>
            </div>
            <p class="text-2xl font-bold text-green-600 leading-none" id="statApprovedCount">0</p>
        </div>
        <div id="cardRejected" class="bg-white rounded-xl border border-gray-200 px-4 py-3.5 hover:shadow-md hover:border-red-200 transition-all duration-200 cursor-pointer select-none" onclick="filterByStatus('rejected')">
            <div class="flex items-center gap-1.5 mb-2">
                <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest">Rejected</p>
            </div>
            <p class="text-2xl font-bold text-red-600 leading-none" id="statRejectedCount">0</p>
        </div>
    </div>
    @endif

    <!-- Support: the quota and the MD claim live in Claim Mandays. Shown only while the Support
         type filter is active (toggled by updateSupportMdSummary in calendar-timesheets.js). -->
    <div id="supportClaimHint" class="hidden items-center justify-between gap-3 mb-4 px-4 py-3 bg-purple-50 border border-purple-100 rounded-xl">
        <p class="text-xs text-purple-900">
            Support timesheets record your work only. To use Mandays quota, select them in <span class="font-semibold">Claim Mandays</span>.
            Total working hours per activity date are limited to 16 hours (2 MD).
        </p>
        @if($can('calendar.claim-mandays'))
        <a href="{{ route('calendar.claim-mandays') }}" class="shrink-0 whitespace-nowrap inline-flex items-center px-4 py-2 text-sm font-semibold text-white primary-gradient rounded-lg hover:opacity-90 transition-all duration-200">
            Open Claim Mandays
        </a>
        @endif
    </div>

    <!-- Type Tabs - hidden when locked to a single type, otherwise show only allowed types -->
    @php
        $lockedType   = $lockedType ?? null;
        $allowedTypes = $allowedTypes ?? ['project','support','office'];
        $tabProject   = in_array('project', $allowedTypes);
        $tabSupport   = in_array('support', $allowedTypes);
        $tabOffice    = in_array('office',  $allowedTypes);
        $tabNonProject = in_array('non_project', $allowedTypes);
        $showTabs     = !$lockedType && ($tabProject + $tabSupport + $tabOffice + $tabNonProject) > 1;
    @endphp
    {{-- Non Project colours are inline: Tailwind's compiled CSS has no teal peer-checked / hover variants. --}}
    <style>
        .ts-np-tab-active   { background:#0d9488 !important; border-color:#0d9488 !important; color:#fff !important; }
        .ts-np-tab-inactive:hover { border-color:#2dd4bf !important; color:#0f766e !important; }
        .ts-np-radio:checked + .ts-np-card { border-color:#14b8a6; background:#f0fdfa; }
        .ts-np-radio:checked + .ts-np-card .ts-np-label { color:#0f766e; }
        .ts-np-card:hover { border-color:#5eead4; }
    </style>
    @if($showTabs)
    <div class="flex flex-wrap items-center gap-2 mb-4">
        <button id="typeTabAll"
            onclick="filterByType('')"
            class="type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 border-red-600 bg-red-600 text-white transition-all duration-150">
            <i class="fas fa-list text-xs"></i> All
        </button>
        @if($tabProject)
        <button id="typeTabProject"
            onclick="filterByType('project')"
            class="type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 border-gray-200 bg-white text-gray-600 hover:border-blue-400 hover:text-blue-600 transition-all duration-150">
            <i class="fas fa-project-diagram text-xs"></i> Project
        </button>
        @endif
        @if($tabNonProject)
        <button id="typeTabNonProject"
            onclick="filterByType('non_project')"
            class="type-tab-btn ts-np-tab-inactive inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 border-gray-200 bg-white text-gray-600 transition-all duration-150">
            <i class="fas fa-briefcase text-xs"></i> Non Project
        </button>
        @endif
        @if($tabSupport)
        <button id="typeTabSupport"
            onclick="filterByType('support')"
            class="type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 border-gray-200 bg-white text-gray-600 hover:border-purple-400 hover:text-purple-600 transition-all duration-150">
            <i class="fas fa-headset text-xs"></i> Support
        </button>
        @endif
        @if($tabOffice)
        <button id="typeTabOffice"
            onclick="filterByType('office')"
            class="type-tab-btn inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold border-2 border-gray-200 bg-white text-gray-600 hover:border-gray-400 hover:text-gray-700 transition-all duration-150">
            <i class="fas fa-building text-xs"></i> Office
        </button>
        @endif
    </div>
    @endif

    @if(($lateApproval ?? false) || ($lateView ?? false))
    {{-- Dibuka dari tombol Review Late Access. Head Project memutuskan, pemantau lihat saja + Remind Head. --}}
    <div id="lateAccessPanel" class="hidden bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <h2 class="px-6 pt-4 text-base font-bold text-gray-900">Late Access Requests (Project)</h2>
        <div class="flex flex-wrap gap-2 px-6 pt-3">
            <button type="button" id="exTab_pending" onclick="setExTab('pending')" class="px-4 py-2 text-sm font-semibold rounded-lg border">Pending</button>
            <button type="button" id="exTab_approved" onclick="setExTab('approved')" class="px-4 py-2 text-sm font-semibold rounded-lg border">Approved</button>
            <button type="button" id="exTab_rejected" onclick="setExTab('rejected')" class="px-4 py-2 text-sm font-semibold rounded-lg border">Rejected</button>
            @include('partials.late-access-actions')
        </div>
        <div class="overflow-auto px-6 py-4">
            <div id="exRequestsList"><p class="text-xs text-gray-400 text-center py-8">Loading...</p></div>
        </div>
    </div>
    @endif

    <!-- Filters removed - column filters are now embedded in table headers -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" style="display:none">
            <!-- Period (hidden - replaced by column filters) -->
            <div class="flex flex-col">
                <label class="text-xs font-semibold text-gray-500 mb-1.5 uppercase tracking-wide">Period</label>
                <div class="flex items-center gap-2">
                    <div class="custom-dd relative flex-1" data-onchange="updateTsPeriodLabel">
                        <button type="button" class="custom-dd-btn w-full flex items-center justify-between pl-3 pr-2 py-2 bg-white border border-gray-300 rounded-lg text-sm hover:border-gray-400 transition-all text-left">
                            <span class="custom-dd-label text-gray-700">-</span>
                            <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="filterMonth" value="">
                        <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:220px;min-width:140px;">
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="1">January</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="2">February</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="3">March</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="4">April</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="5">May</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="6">June</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="7">July</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="8">August</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="9">September</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="10">October</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="11">November</button>
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="12">December</button>
                        </div>
                    </div>
                    <input type="number" id="filterYear" min="2000" step="1" onchange="updateTsPeriodLabel()"
                        class="px-3 py-2 border border-gray-300 rounded-lg text-sm primary-focus bg-white" style="width:86px;">
                </div>
                <p id="tsPeriodRange" class="text-xs text-gray-400 mt-1.5"></p>
            </div>
            <!-- Status -->
            <div class="flex flex-col">
                <label class="text-xs font-semibold text-gray-500 mb-1.5 uppercase tracking-wide">Status</label>
                <div class="custom-dd relative" data-onchange="">
                    <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm hover:border-gray-400 transition-all text-left">
                        <span class="custom-dd-label text-gray-500">All Status</span>
                        <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <input type="hidden" id="filterStatus" value="">
                    <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5">
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="">All Status</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="draft">Draft</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="submitted">Submitted</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="approved">Approved</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="rejected">Rejected</button>
                    </div>
                </div>
            </div>
            <!-- Activity Type -->
            <div class="flex flex-col">
                <label class="text-xs font-semibold text-gray-500 mb-1.5 uppercase tracking-wide">Activity Type</label>
                <div class="custom-dd relative" data-onchange="">
                    <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm hover:border-gray-400 transition-all text-left">
                        <span class="custom-dd-label text-gray-500">All Types</span>
                        <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <input type="hidden" id="filterActivityType" value="">
                    <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5">
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="">All Types</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="development">Development</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="meeting">Meeting</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="documentation">Documentation</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="testing">Testing</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="support">Support</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="training">Training</button>
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="other">Other</button>
                    </div>
                </div>
            </div>
        </div>
    <!-- hidden filter box end -->

    <!-- Timesheets Table -->
    <div class="ts-card bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        {{-- Table Toolbar --}}
        <div class="ts-toolbar flex flex-wrap items-center justify-between gap-y-2 px-4 py-2.5 border-b border-gray-100 bg-gray-50/60">
            <!-- Bulk Actions Bar (Hidden by default) -->
            <div id="bulkActions" class="hidden items-center gap-2">
                <span class="text-xs font-medium text-gray-700">
                    <span id="selectedCount">0</span> selected
                </span>
                @if($isApprovalMode || $isHoSMode)
                <button id="btnBulkApprove" onclick="openBulkApproveModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white text-xs font-semibold rounded-lg transition-all duration-200">
                    <i class="fas fa-check text-[10px]"></i> Approve
                </button>
                <button id="btnBulkReject" onclick="openBulkRejectModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-all duration-200">
                    <i class="fas fa-times text-[10px]"></i> Reject
                </button>
                @else
                <button id="btnBulkEdit" onclick="editSelectedTimesheet()" class="inline-flex items-center px-3 py-1.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                    Edit
                </button>
                <button id="btnBulkSubmit" onclick="openBulkSubmitModal()" class="inline-flex items-center px-3 py-1.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                    Submit
                </button>
                <button id="btnBulkDelete" onclick="openBulkDeleteModal()" class="inline-flex items-center px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-all duration-200">
                    Delete
                </button>
                @endif
            </div>
            <div id="noBulkActions" class="flex items-center gap-3">
                <span class="text-xs text-gray-400">
                    Showing <span class="font-semibold text-gray-600" id="currentRangeStart">1</span>-<span class="font-semibold text-gray-600" id="currentRangeEnd">20</span>
                    <span class="text-gray-300 mx-1">of</span>
                    <span class="font-semibold text-gray-700" id="totalItems">0</span> timesheets
                </span>
                <button onclick="resetFilters()" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs text-gray-500 border border-gray-200 rounded-lg hover:bg-gray-50 transition-all">
                    <i class="fas fa-times text-[10px]"></i> Reset Filter
                </button>
            </div>
            <div class="flex items-center gap-1">
                <button onclick="previousPage()" id="btnPrevPage" disabled
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-500 bg-white border border-gray-200 hover:bg-gray-50 hover:border-gray-300 disabled:opacity-30 disabled:cursor-not-allowed transition-all">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3 h-3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                    Prev
                </button>
                <button onclick="nextPage()" id="btnNextPage"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-500 bg-white border border-gray-200 hover:bg-gray-50 hover:border-gray-300 disabled:opacity-30 disabled:cursor-not-allowed transition-all">
                    Next
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3 h-3">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </button>
            </div>
        </div>
        <div class="ts-table-wrap overflow-auto" style="max-height: calc(100vh - 380px); min-height: 200px;">
            <table id="timesheetTable" class="w-full text-sm border-collapse" style="min-width: {{ $lockedType === 'support' ? '1460px' : '900px' }};">
                <thead id="timesheetTableHead" class="sticky top-0 z-10 bg-gray-50">
                    @if($isApprovalMode && $lockedType !== 'support')
                    {{-- ── Approval mode: Employee | Date(sort) | Time | Duration | Project/Ticket | Activity | Description | Status ──────── --}}
                    <tr>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:36px;">
                            <input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300">
                        </th>
                        {{-- Employee: text search + sort panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:150px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Employee')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Employee</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Employee" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span id="tsSortEmpIcon" onclick="event.stopPropagation(); toggleTsEmpSort()" title="Click to toggle sort (A-Z ↔ Z-A)" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_Employee" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search employee</label>
                                <input type="text" id="colFilterTsEmployee" placeholder="Type name…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <p class="text-[10px] text-gray-400 mt-1.5">Use the ⇅ icon in the header to sort by name.</p>
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Employee')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- Date: sort panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:110px; position:relative;">
                            <button type="button" onclick="toggleTsDatePanel(event)" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Submit Date</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsDateFilterIcon" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span id="tsSortDateIcon" onclick="event.stopPropagation(); toggleTsDateSort()" title="Click to toggle sort (descending ↔ ascending)" class="cursor-pointer text-[10px] text-red-500 font-bold shrink-0 ml-auto hover:text-red-700 transition-colors">↓</span>
                            </button>
                            <div id="tsDateFilterPanel" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:240px;">
                                <div class="space-y-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">From</label>
                                        <input type="date" id="tsDateFrom" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</label>
                                        <input type="date" id="tsDateTo" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <p id="tsDateFilterError" class="hidden text-xs text-red-500">"To" must be on/after "From".</p>
                                </div>
                                <div class="flex justify-end gap-2 mt-3">
                                    <button type="button" onclick="clearTsDateFilter()" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    <button type="button" onclick="applyTsDateFilter()" class="px-3 py-1.5 text-xs text-white bg-red-700 hover:bg-red-800 rounded-md">Apply</button>
                                </div>
                            </div>
                        </th>
                        @include('calendar.partials.ts-col-th', ['key' => 'Kind', 'label' => 'Type', 'kind' => 'select', 'sort' => 'kind', 'min' => 110, 'options' => ['project' => 'Project', 'non_project' => 'Non Project', 'support' => 'Support', 'office' => 'Office']])
                        @include('calendar.partials.ts-col-th', ['key' => 'Time', 'label' => 'Time', 'kind' => 'text', 'sort' => 'time', 'min' => 120, 'placeholder' => 'e.g. 09:00'])
                        @include('calendar.partials.ts-col-th', ['key' => 'Duration', 'label' => 'Duration', 'kind' => 'range', 'sort' => 'duration', 'min' => 100, 'unit' => 'In hours, for example 1.5'])
                        {{-- Project/Ticket: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:220px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Ticket')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Project/Ticket</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Ticket" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span data-ts-sort="project" onclick="event.stopPropagation(); toggleTsSort('project')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_Ticket" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search project, ticket or customer</label>
                                <input type="text" id="colFilterTsTicket" placeholder="Project, ticket or customer…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Ticket')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- Activity Type: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:130px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'ActivityType')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Activity</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_ActivityType" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span data-ts-sort="activity" onclick="event.stopPropagation(); toggleTsSort('activity')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_ActivityType" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search activity, place or presence</label>
                                <input type="text" id="colFilterTsActivityType" placeholder="e.g. Remote, Home, Kantor…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('ActivityType')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        @include('calendar.partials.ts-col-th', ['key' => 'Desc', 'label' => 'Description', 'kind' => 'text', 'sort' => 'description', 'min' => 200, 'placeholder' => 'Words in the description'])
                        {{-- Status: custom-dd --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:120px;">
                            <div class="custom-dd relative w-full" id="ddColFilterTsStatus" data-fixed="true" data-onchange="applyColFilter">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Status</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <span data-ts-sort="status" onclick="event.stopPropagation(); toggleTsSort('status')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                                </button>
                                <input type="hidden" id="colFilterTsStatus" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:150px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="draft">Draft</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="submitted">Submitted</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="approved">Approved</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="rejected">Rejected</button>
                                </div>
                            </div>
                        </th>
                        @include('calendar.partials.ts-col-th', ['key' => 'ActionBy', 'label' => 'Action By', 'kind' => 'text', 'sort' => 'actionBy', 'min' => 150, 'align' => 'right', 'placeholder' => 'Type name…'])
                    </tr>
                    @elseif($lockedType === 'support')
                    {{-- ── Support/HoS mode: Activity Date(sort) | Time | Duration | Period | Name | Status | Claim | Ticket | Ticket Description | Customer | Type | Work Description | On Site ── --}}
                    <tr>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:36px;"><input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300"></th>
                        {{-- Date: sort panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:110px; position:relative;">
                            <button type="button" onclick="toggleTsDatePanel(event)" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Activity Date</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsDateFilterIcon" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span id="tsSortDateIcon" onclick="event.stopPropagation(); toggleTsDateSort()" title="Click to toggle sort (descending ↔ ascending)" class="cursor-pointer text-[10px] text-red-500 font-bold shrink-0 ml-auto hover:text-red-700 transition-colors">↓</span>
                            </button>
                            <div id="tsDateFilterPanel" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:240px;">
                                <div class="space-y-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">From</label>
                                        <input type="date" id="tsDateFrom" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</label>
                                        <input type="date" id="tsDateTo" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <p id="tsDateFilterError" class="hidden text-xs text-red-500">"To" must be on/after "From".</p>
                                </div>
                                <div class="flex justify-end gap-2 mt-3">
                                    <button type="button" onclick="clearTsDateFilter()" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    <button type="button" onclick="applyTsDateFilter()" class="px-3 py-1.5 text-xs text-white bg-red-700 hover:bg-red-800 rounded-md">Apply</button>
                                </div>
                            </div>
                        </th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:110px;">Time</th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:80px;">Duration</th>
                        {{-- Period: custom-dd (options filled from the loaded data, see _populateTsPeriodDd in calendar-timesheets.js) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:100px;">
                            <div class="custom-dd relative w-full" id="ddColFilterTsPeriod" data-fixed="true" data-onchange="applyColFilter">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Period</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="colFilterTsPeriod" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:240px;min-width:120px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                </div>
                            </div>
                        </th>
                        {{-- Name: text search + sort panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:150px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Employee')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Name</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Employee" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span id="tsSortEmpIcon" onclick="event.stopPropagation(); toggleTsEmpSort()" title="Click to toggle sort (A-Z ↔ Z-A)" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_Employee" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search name</label>
                                <input type="text" id="colFilterTsEmployee" placeholder="Type name…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <p class="text-[10px] text-gray-400 mt-1.5">Use the ⇅ icon in the header to sort by name.</p>
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Employee')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- Status: custom-dd --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:120px;">
                            <div class="custom-dd relative w-full" id="ddColFilterTsStatus" data-fixed="true" data-onchange="applyColFilter">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Status</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="colFilterTsStatus" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:150px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="draft">Not claimed</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="submitted">Claim pending</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="approved">Claimed</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="rejected">Rejected</button>
                                </div>
                            </div>
                        </th>
                                                <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:90px;">Claim</th>
                        {{-- Ticket: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:150px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Ticket')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Ticket</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Ticket" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                            </button>
                            <div id="tsTextPanel_Ticket" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search ticket</label>
                                <input type="text" id="colFilterTsTicket" placeholder="e.g. TKT-001…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Ticket')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:180px;">Ticket Description</th>
                        {{-- Customer: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:130px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Customer')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Customer</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Customer" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                            </button>
                            <div id="tsTextPanel_Customer" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search customer</label>
                                <input type="text" id="colFilterTsCustomer" placeholder="Type customer…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Customer')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- Type: custom-dd --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:110px;">
                            <div class="custom-dd relative w-full" id="ddColFilterTsType" data-fixed="true" data-onchange="applyColFilter">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Type</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="colFilterTsType" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:150px;min-width:140px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="internal">Internal</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="non_internal">Non Internal</button>
                                </div>
                            </div>
                        </th>
                        {{-- Work Description: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:130px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'ActivityType')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Work Description</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_ActivityType" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                            </button>
                            <div id="tsTextPanel_ActivityType" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search work description</label>
                                <input type="text" id="colFilterTsActivityType" placeholder="Type words…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('ActivityType')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:70px;">On Site</th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:140px;">Location</th>
                    </tr>
                    @else
                    {{-- ── Employee mode: Date(sort) | Time | Duration | Project/Ticket | Activity | Description | Status ──────────────────────── --}}
                    <tr>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200" style="min-width:36px;">
                            <input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-gray-300">
                        </th>
                        {{-- Date: sort panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:110px; position:relative;">
                            <button type="button" onclick="toggleTsDatePanel(event)" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Submit Date</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsDateFilterIcon" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span id="tsSortDateIcon" onclick="event.stopPropagation(); toggleTsDateSort()" title="Click to toggle sort (descending ↔ ascending)" class="cursor-pointer text-[10px] text-red-500 font-bold shrink-0 ml-auto hover:text-red-700 transition-colors">↓</span>
                            </button>
                            <div id="tsDateFilterPanel" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:240px;">
                                <div class="space-y-2">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">From</label>
                                        <input type="date" id="tsDateFrom" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</label>
                                        <input type="date" id="tsDateTo" onclick="event.stopPropagation()" class="w-full px-3 py-1.5 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                    </div>
                                    <p id="tsDateFilterError" class="hidden text-xs text-red-500">"To" must be on/after "From".</p>
                                </div>
                                <div class="flex justify-end gap-2 mt-3">
                                    <button type="button" onclick="clearTsDateFilter()" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    <button type="button" onclick="applyTsDateFilter()" class="px-3 py-1.5 text-xs text-white bg-red-700 hover:bg-red-800 rounded-md">Apply</button>
                                </div>
                            </div>
                        </th>
                        @include('calendar.partials.ts-col-th', ['key' => 'Kind', 'label' => 'Type', 'kind' => 'select', 'sort' => 'kind', 'min' => 110, 'options' => ['project' => 'Project', 'non_project' => 'Non Project', 'support' => 'Support', 'office' => 'Office']])
                        @include('calendar.partials.ts-col-th', ['key' => 'Time', 'label' => 'Time', 'kind' => 'text', 'sort' => 'time', 'min' => 120, 'placeholder' => 'e.g. 09:00'])
                        @include('calendar.partials.ts-col-th', ['key' => 'Duration', 'label' => 'Duration', 'kind' => 'range', 'sort' => 'duration', 'min' => 100, 'unit' => 'In hours, for example 1.5'])
                        {{-- Project/Ticket: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:220px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'Ticket')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Project/Ticket</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_Ticket" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span data-ts-sort="project" onclick="event.stopPropagation(); toggleTsSort('project')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_Ticket" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search project, ticket or customer</label>
                                <input type="text" id="colFilterTsTicket" placeholder="Project, ticket or customer…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('Ticket')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- Activity Type: text search panel --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:130px; position:relative;">
                            <button type="button" onclick="toggleTsTextPanel(event,'ActivityType')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Activity</span>
                                <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <svg id="tsTextIcon_ActivityType" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                                <span data-ts-sort="activity" onclick="event.stopPropagation(); toggleTsSort('activity')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                            </button>
                            <div id="tsTextPanel_ActivityType" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search activity, place or presence</label>
                                <input type="text" id="colFilterTsActivityType" placeholder="e.g. Remote, Home, Kantor…" oninput="applyColFilter()" onclick="event.stopPropagation()"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="clearTsTextPanel('ActivityType')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        @include('calendar.partials.ts-col-th', ['key' => 'Desc', 'label' => 'Description', 'kind' => 'text', 'sort' => 'description', 'min' => 200, 'placeholder' => 'Words in the description'])
                        {{-- Status: custom-dd --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:120px;">
                            <div class="custom-dd relative w-full" id="ddColFilterTsStatus" data-fixed="true" data-onchange="applyColFilter">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">Status</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                <span data-ts-sort="status" onclick="event.stopPropagation(); toggleTsSort('status')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
                                </button>
                                <input type="hidden" id="colFilterTsStatus" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:150px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="draft">Draft</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="submitted">Submitted</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="approved">Approved</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="rejected">Rejected</button>
                                </div>
                            </div>
                        </th>
                    </tr>
                    @endif
                </thead>
                <tbody id="timesheetsTableBody" class="divide-y divide-gray-100 bg-white">
                    <!-- Data will be loaded here -->
                </tbody>
            </table>
        </div>

        @if($noLogTypes)
        <div style="margin:16px 24px" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Your role is not allowed to log any timesheet type. Ask your administrator to enable one under Menu Access.
        </div>
        @endif
        <div id="emptyState" class="hidden flex flex-col items-center justify-center py-20 text-center">
            <div class="w-16 h-16 rounded-2xl bg-gray-100 flex items-center justify-center mb-4">
                <i class="fas fa-clock text-gray-300 text-2xl"></i>
            </div>
            @if($isApprovalMode || $isHoSMode)
            <p class="text-gray-700 font-semibold mb-1">No Timesheets Pending Approval</p>
            <p class="text-gray-400 text-xs">All employee timesheets have been reviewed</p>
            @else
            <p class="text-gray-700 font-semibold mb-1">No Timesheets Found</p>
            <p class="text-gray-400 text-xs mb-5">Try adjusting your filters or create a new timesheet</p>
            @if($can('timesheet.create') && !$noLogTypes)
            <button onclick="openTimesheetModal()"
                class="inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-xl hover:opacity-90 transition-all shadow-sm">
                <i class="fas fa-plus text-xs"></i>Create Timesheet
            </button>
            @endif
            @endif
        </div>
    </div>
</div>

@if($isApprovalMode || $isHoSMode)
<!-- Rejection Reason Modal -->
<div id="rejectModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Reject Timesheet</h3>
                    <p class="text-xs text-gray-500">Please provide a reason for rejection</p>
                </div>
            </div>
            <button onclick="closeRejectModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <input type="hidden" id="rejectTimesheetId">
            <textarea id="rejectionReason" rows="3" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-800 focus:border-transparent resize-none" placeholder="Enter rejection reason..."></textarea>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="confirmReject()" class="flex-1 px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Reject</button>
        </div>
    </div>
</div>

<!-- Approval Confirmation Modal (single) -->
<div id="approveModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Approve Timesheet</h3>
                    <p class="text-xs text-gray-500">Confirm approval for this entry</p>
                </div>
            </div>
            <button onclick="closeApproveModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Are you sure you want to approve this timesheet entry?</p>
        </div>
        <input type="hidden" id="approveTimesheetId">
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="switchToRejectModal()" class="flex-1 px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Reject</button>
            <button onclick="confirmApprove()" class="flex-1 px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700 transition-all">Approve</button>
        </div>
    </div>
</div>

<!-- Bulk Approve Modal -->
<div id="bulkApproveModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Approve Selected Timesheets</h3>
                    <p class="text-xs text-gray-500">Bulk approval action</p>
                </div>
            </div>
            <button onclick="closeBulkApproveModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Approve <span id="bulkApproveCount" class="font-bold text-green-600">0</span> selected timesheet(s)?</p>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="confirmBulkApprove()" class="flex-1 px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700 transition-all">Approve All</button>
        </div>
    </div>
</div>

<!-- Bulk Reject Modal -->
<div id="bulkRejectModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Reject Selected Timesheets</h3>
                    <p class="text-xs text-gray-500">Bulk rejection action</p>
                </div>
            </div>
            <button onclick="closeBulkRejectModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600 mb-4">Reject <span id="bulkRejectCount" class="font-bold text-red-600">0</span> selected timesheet(s).</p>
            <textarea id="bulkRejectionReason" rows="3" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-800 focus:border-transparent resize-none" placeholder="Enter rejection reason for all selected..."></textarea>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="confirmBulkReject()" class="flex-1 px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Reject All</button>
        </div>
    </div>
</div>
@endif

<!-- Create/Edit Timesheet Modal -->
<div id="timesheetModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl flex flex-col max-h-[92vh] overflow-hidden" onclick="event.stopPropagation()">

        {{-- Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-red-50 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-clock text-red-700 text-sm"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-gray-900 leading-tight" id="timesheetModalTitle">Log Working Hours</h3>
                    <p class="text-xs text-gray-400 mt-0.5">Fill in your timesheet details below</p>
                </div>
            </div>
            <button type="button" onclick="closeTimesheetModal()"
                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-700 transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Body --}}
        <form id="timesheetForm" class="overflow-y-auto flex-1">
            <input type="hidden" id="timesheetId">

            @php
                $lockedType   = $lockedType ?? null;
                $allowedTypes = $allowedTypes ?? ['project', 'support', 'office'];
                $visProject   = in_array('project', $allowedTypes);
                $visSupport   = in_array('support', $allowedTypes);
                $visOffice    = in_array('office',  $allowedTypes);
                $visNonProject = in_array('non_project', $allowedTypes);
                $typeCount    = (int)$visProject + (int)$visSupport + (int)$visOffice + (int)$visNonProject;
                $typeGrid     = match($typeCount) { 1 => 'grid-cols-1', 2, 4 => 'grid-cols-2', default => 'grid-cols-3' };
                $defType      = $lockedType ?? ($allowedTypes[0] ?? 'support');
            @endphp

            <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-gray-100">

                {{-- ── Column 1: Type & Schedule ───────────────────────────── --}}
                <div class="p-6 space-y-5">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">Type &amp; Schedule</p>

                    {{-- Timesheet Type --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-2">
                            Type <span class="text-red-500">*</span>
                        </label>
                        <div class="grid {{ $typeGrid }} gap-2">
                            @if($visProject)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="timesheetType" value="project" class="peer sr-only" {{ $defType === 'project' ? 'checked' : '' }} onchange="handleTimesheetTypeChange()">
                                <div class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border-2 border-gray-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 hover:border-blue-300 transition-all">
                                    <div class="w-7 h-7 rounded-lg bg-blue-100 flex items-center justify-center flex-shrink-0">
                                        <i class="fas fa-project-diagram text-xs text-blue-600"></i>
                                    </div>
                                    <span class="text-xs font-semibold text-gray-700 peer-checked:text-blue-700">Project</span>
                                </div>
                            </label>
                            @endif
                            @if($visNonProject)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="timesheetType" value="non_project" class="peer sr-only ts-np-radio" {{ $defType === 'non_project' ? 'checked' : '' }} onchange="handleTimesheetTypeChange()">
                                <div class="ts-np-card flex items-center gap-2.5 px-3 py-2.5 rounded-lg border-2 border-gray-200 transition-all">
                                    <div class="w-7 h-7 rounded-lg flex items-center justify-center flex-shrink-0" style="background:#ccfbf1;">
                                        <i class="fas fa-briefcase text-xs" style="color:#0d9488;"></i>
                                    </div>
                                    <span class="ts-np-label text-xs font-semibold text-gray-700">Non Project</span>
                                </div>
                            </label>
                            @endif
                            @if($visSupport)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="timesheetType" value="support" class="peer sr-only" {{ $defType === 'support' ? 'checked' : '' }} onchange="handleTimesheetTypeChange()">
                                <div class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border-2 border-gray-200 peer-checked:border-purple-500 peer-checked:bg-purple-50 hover:border-purple-300 transition-all">
                                    <div class="w-7 h-7 rounded-lg bg-purple-100 flex items-center justify-center flex-shrink-0">
                                        <i class="fas fa-headset text-xs text-purple-600"></i>
                                    </div>
                                    <span class="text-xs font-semibold text-gray-700 peer-checked:text-purple-700">Support</span>
                                </div>
                            </label>
                            @endif
                            @if($visOffice)
                            <label class="relative cursor-pointer">
                                <input type="radio" name="timesheetType" value="office" class="peer sr-only" {{ $defType === 'office' ? 'checked' : '' }} onchange="handleTimesheetTypeChange()">
                                <div class="flex items-center gap-2.5 px-3 py-2.5 rounded-lg border-2 border-gray-200 peer-checked:border-gray-500 peer-checked:bg-gray-50 hover:border-gray-400 transition-all">
                                    <div class="w-7 h-7 rounded-lg bg-gray-100 flex items-center justify-center flex-shrink-0">
                                        <i class="fas fa-building text-xs text-gray-600"></i>
                                    </div>
                                    <span class="text-xs font-semibold text-gray-700 peer-checked:text-gray-900">Office</span>
                                </div>
                            </label>
                            @endif
                        </div>
                    </div>

                    {{-- Support: Activity Date + Total Working Hours (shown by handleTimesheetTypeChange).
                         Support entries have no Submit Date or reporting period; those belong to the claim. --}}
                    <div id="timesheetActivityDateBlock" class="hidden">
                        <label for="supportActivityDate" class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Activity Date <span class="text-red-500">*</span>
                        </label>
                        <input type="date" id="supportActivityDate"
                            class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50 hover:bg-white transition-colors">
                        <p class="mt-1 text-xs text-gray-400">The day the work happened. It cannot be in the future.</p>
                        <div class="mt-2 flex items-center justify-between gap-2 px-3 py-2 rounded-md border border-gray-200 bg-gray-50">
                            <span class="text-xs font-semibold text-gray-500">Total Working Hours</span>
                            <span id="supportTotalHours" class="text-xs font-bold text-gray-700">-</span>
                        </div>
                        <p class="mt-1 text-xs text-gray-400">All your entries on this date plus this one. The limit is 16 hours (2 MD) per activity date.</p>
                    </div>

                    {{-- Submit Date (Project, Non Project, Office) --}}
                    <div id="timesheetSubmitDateBlock">
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Submit Date <span class="text-red-500">*</span>
                        </label>
                        <input type="date" id="timesheetDate" required
                            class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50 hover:bg-white transition-colors">
                        {{-- Project: replaces the date input when approved Back Date access exists --}}
                        {{-- The wrapper is toggled: select-enhance.js draws its own button around the select --}}
                        <div id="timesheetDateSelectBox" class="hidden">
                            <select id="timesheetDateSelect" aria-label="Submit Date" onchange="onTsSubmitDateChange(this.value)"
                                class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent bg-gray-50 hover:bg-white transition-colors"></select>
                        </div>
                        {{-- Project: the date is locked to today (toggled by handleTimesheetTypeChange) --}}
                        <p id="timesheetDateHint" class="hidden mt-1 text-xs text-gray-400">Project and Non Project timesheets are always logged on today's date. To log Project work on an earlier day, use Request Late Access and choose Back Date.</p>
                        <p id="timesheetBackdateHint" class="hidden mt-1 text-xs text-gray-400"></p>
                        <span id="timesheetBackdateBadge" class="hidden mt-2 inline-block px-2 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-800">Back dated</span>
                    </div>

                    {{-- Period Selector (populated by JS - shown only when late exception exists) --}}
                    <div id="periodFieldRow" class="hidden"></div>

                    {{-- Start + End Time + Duration --}}
                    {{-- Custom time picker (NOT the native <input type="time">): a text field
                         the user can type an HH:MM value into, plus an app-styled per-minute
                         dropdown (hour column + minute column) rendered by _tsRenderTimePanel()
                         in calendar-timesheets.js. For Project timesheets, times already used by
                         the user's other project timesheets that day are disabled.
                         Order/overlap is enforced by tsUpdateStartTime / tsUpdateEndTime → _tsValidateTimeOrder. --}}
                    <div id="timesheetTimeBlock">
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Time <span class="text-red-500">*</span>
                        </label>
                        <div class="flex items-center gap-2">
                            @foreach (['Start' => '08:00', 'End' => '17:00'] as $side => $default)
                                @if ($side === 'End')
                                    <i class="fas fa-arrow-right text-xs text-gray-300 flex-shrink-0"></i>
                                @endif
                                <div class="relative flex-1 min-w-0" data-ts-timepicker="{{ strtolower($side) }}">
                                    <input type="text" id="timesheet{{ $side }}Time" value="{{ $default }}" required
                                        inputmode="numeric" autocomplete="off" spellcheck="false" maxlength="5" placeholder="{{ $default }}"
                                        oninput="tsUpdate{{ $side }}Time()"
                                        onchange="tsNormalizeTimeInput(this); tsUpdate{{ $side }}Time()"
                                        onblur="tsNormalizeTimeInput(this); tsUpdate{{ $side }}Time()"
                                        class="w-full pl-3 pr-8 py-2 border border-gray-200 rounded-md text-sm font-mono bg-gray-50 hover:bg-white focus:ring-2 focus:ring-red-700 focus:border-transparent transition-colors">
                                    <button type="button" tabindex="-1" aria-label="Choose time"
                                        class="ts-tp-toggle absolute inset-y-0 right-0 flex items-center px-2 text-gray-400 hover:text-gray-600">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div class="ts-tp-panel hidden absolute left-0 right-0 mt-1 z-[9999] bg-white border border-gray-200 rounded-md shadow-lg overflow-hidden" style="min-width:9rem;"></div>
                                </div>
                            @endforeach
                        </div>
                        {{-- Duration badge --}}
                        <p class="mt-1.5 text-xs text-gray-400">
                            Duration: <span id="timesheetDuration" class="font-semibold text-gray-600">-</span><span id="timesheetOverlapHint" class="hidden"></span>
                        </p>
                        {{-- Filled by tsApplyAttendanceTimes(): where the suggested Start/End came from --}}
                        <p id="timesheetAttendanceHint" class="hidden mt-1 text-xs text-gray-500"></p>
                        <p id="timesheetTimeError" class="hidden mt-1 text-xs text-red-500">End time must be later than start time.</p>
                        {{-- Project: time ranges already used today (filled by loadProjectFormContext) --}}
                        <div id="timesheetBookedTimes" class="hidden mt-2 text-xs text-gray-500"></div>
                    </div>
                </div>

                {{-- ── Column 2: Work Details ───────────────────────────────── --}}
                <div class="p-6 space-y-5">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest">Work Details</p>

                    {{-- Dynamic Fields Container (injected by JS based on type) --}}
                    <div id="dynamicFields" class="space-y-4"></div>

                    {{-- Activity Description (label is "Activity Detail" for project, set by JS) --}}
                    <div>
                        <label for="timesheetDescription" class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Description <span class="text-red-500">*</span>
                        </label>
                        <textarea id="timesheetDescription" required rows="3"
                            class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent resize-none bg-gray-50 hover:bg-white transition-colors"
                            placeholder="What did you work on?"></textarea>
                    </div>

                    {{-- Notes --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">Notes <span class="text-gray-400 font-normal">(optional)</span></label>
                        <textarea id="timesheetNotes" rows="2"
                            class="w-full px-3 py-2.5 border border-gray-200 rounded-md text-sm focus:ring-2 focus:ring-red-700 focus:border-transparent resize-none bg-gray-50 hover:bg-white transition-colors"
                            placeholder="Additional notes..."></textarea>
                    </div>
                </div>

            </div>
        </form>

        {{-- Footer --}}
        <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100 flex-shrink-0 bg-gray-50/40">
            <p class="text-xs text-gray-400"><span class="text-red-500">*</span> Required fields</p>
            <button type="submit" form="timesheetForm" id="btnSaveTimesheet"
                class="px-6 py-2 text-sm font-semibold text-white primary-gradient hover:opacity-90 transition-all shadow-sm rounded-lg">
                Save Timesheet
            </button>
        </div>

    </div>
</div>

<!-- Modal Konfirmasi Bulk Delete -->
<div id="confirmBulkDeleteModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Delete Timesheets</h3>
                    <p class="text-xs text-gray-500">This action cannot be undone</p>
                </div>
            </div>
            <button onclick="closeBulkDeleteModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Are you sure you want to delete <span id="bulkActionCount" class="font-semibold text-red-600">0</span> timesheet(s)? All selected entries will be permanently removed.</p>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="closeBulkDeleteModal()" class="flex-1 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="confirmBulkDelete()" class="flex-1 px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Delete</button>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Bulk Submit -->
<div id="confirmBulkSubmitModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Submit Timesheets</h3>
                    <p class="text-xs text-gray-500">Send for approval</p>
                </div>
            </div>
            <button onclick="closeBulkSubmitModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Submit <span id="bulkSubmitCount" class="font-semibold text-green-700">0</span> timesheet(s) for approval? You won't be able to edit them until they're reviewed.</p>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="closeBulkSubmitModal()" class="flex-1 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="confirmBulkSubmit()" class="flex-1 px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700 transition-all">Submit</button>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Delete (Single) -->
<div id="confirmDeleteModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Delete Timesheet</h3>
                    <p class="text-xs text-gray-500">This action cannot be undone</p>
                </div>
            </div>
            <button onclick="closeConfirmDelete()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Are you sure you want to delete this timesheet entry? This will permanently remove all logged hours.</p>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="closeConfirmDelete()" class="flex-1 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="confirmDelete()" class="flex-1 px-4 py-2 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Delete</button>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Submit (Single) -->
<div id="confirmSubmitModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full shadow-xl overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Submit Timesheet</h3>
                    <p class="text-xs text-gray-500">Send for approval</p>
                </div>
            </div>
            <button onclick="closeSubmitModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all text-sm">✕</button>
        </div>
        <div class="px-6 py-5">
            <p class="text-sm text-gray-600">Submit this timesheet for approval? Once submitted, you won't be able to edit it until it's reviewed.</p>
        </div>
        <input type="hidden" id="submitTimesheetId">
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100 bg-gray-50/50">
            <button onclick="closeSubmitModal()" class="flex-1 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="confirmSubmit()" class="flex-1 px-4 py-2 bg-green-600 text-white text-sm font-semibold rounded-lg hover:bg-green-700 transition-all">Submit</button>
        </div>
    </div>
</div>



<style>
/* ── Stat card active state ── */
[id^="card"].border-2.border-red-600 {
    background: #fff8f8 !important;
    box-shadow: 0 2px 8px rgba(220,38,38,0.08) !important;
}
/* ── Table rows ── */
#timesheetsTableBody tr { cursor: default; transition: background 0.1s; }
#timesheetsTableBody tr:hover { background: #f8fafc; }
/* Type of timesheet: one small pill per kind. */
.ts-type { display: inline-flex; align-items: center; gap: .3rem; padding: .1rem .55rem; border-radius: 999px; font-size: .72rem; font-weight: 600; line-height: 1.25rem; white-space: nowrap; }
.ts-type::before { content: ''; width: .4rem; height: .4rem; border-radius: 50%; background: currentColor; }
.ts-type.project { background: #eff6ff; color: #1d4ed8; }
.ts-type.nonproject { background: #f0fdfa; color: #0f766e; }
.ts-type.support { background: #faf5ff; color: #7e22ce; }
.ts-type.office { background: #f3f4f6; color: #4b5563; }
#timesheetsTableBody td { padding-top: .7rem; padding-bottom: .7rem; vertical-align: middle; }
/* Description takes the spare width and wraps to two lines, so the other columns stay compact. */
#timesheetsTableBody td.ts-c-desc { width: 28%; min-width: 240px; }
.ts-desc { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; font-size: .875rem; line-height: 1.25rem; color: #111827; word-break: break-word; }
/* Activity: the On Site / Remote badge and the place name share one line; the address is one line (full text on hover). */
/* Project/Ticket: main line over a smaller line, one line each. */
.ts-pt { max-width: 240px; }
.ts-pt-main { font-size: .875rem; font-weight: 500; color: #111827; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ts-pt-sub { margin-top: .1rem; font-size: .75rem; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ts-col-opt.is-on { background: #fef2f2; color: #b91c1c; font-weight: 600; }
.ts-act { display: flex; flex-wrap: wrap; align-items: center; gap: .15rem .5rem; }
.ts-loc { font-size: .75rem; color: #4b5563; }
.ts-clamp1 { display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word; }
/* ── #emptyState hanya dipakai saat load gagal (showEmptyState()); hasil filter
      kosong dirender sebagai baris di dalam tabel supaya header/filter tetap ada ── */
.ts-card:has(#emptyState:not(.hidden)) .ts-toolbar,
.ts-card:has(#emptyState:not(.hidden)) .ts-table-wrap { display: none !important; }
</style>

<script>
    // Pass PHP variables to JavaScript
    // Placed inline (not via push directive) to guarantee execution before DOMContentLoaded
    window.isApprovalMode  = {{ $isApprovalMode ? 'true' : 'false' }};
    window.isAdminMode     = {{ $isAdminMode ? 'true' : 'false' }};
    window.userRoleId      = {{ $roleId ?? 'null' }};
    window.tsInputLimits   = {!! json_encode($inputLimits) !!};
    window.lockedType      = {!! $lockedType ? "'{$lockedType}'" : 'null' !!};
    window.allowedTypes    = {!! json_encode($allowedTypes ?? ['project','support','office']) !!};
    window.isHoSMode       = {{ $isHoSMode ? 'true' : 'false' }};
    window.canCreateTimesheet = {{ ($can('timesheet.create') && !$noLogTypes) ? 'true' : 'false' }};
</script>
<script src="/js/custom-dropdown.js?v={{ filemtime(public_path('js/custom-dropdown.js')) }}"></script>
<script src="/js/calendar-timesheets.js?v={{ filemtime(public_path('js/calendar-timesheets.js')) }}"></script>

{{-- ── Late Access Request Modal (Employee) ──────────────────────────────── --}}
@if(!isset($isHead) || !$isHead)
<div id="lateAccessModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
            <h3 class="text-base font-bold text-gray-900"><i class="fas fa-user-clock text-yellow-500 mr-1.5"></i>Request Late Access</h3>
            <button onclick="closeLateAccessModal()" class="w-7 h-7 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <i class="fas fa-times text-xs"></i>
            </button>
        </div>

        {{-- Tabs --}}
        <div class="flex border-b border-gray-200 flex-shrink-0">
            <button onclick="lateAccessTab('request')" id="laTabRequest"
                class="flex-1 py-2.5 text-xs font-semibold text-red-700 border-b-2 border-red-700 transition-all">
                Submit Request
            </button>
            <button onclick="lateAccessTab('history')" id="laTabHistory"
                class="flex-1 py-2.5 text-xs font-semibold text-gray-500 border-b-2 border-transparent hover:text-gray-700 transition-all">
                My History
            </button>
        </div>

        {{-- Tab: Submit Request --}}
        <div id="laPanelRequest" class="p-5 space-y-4 overflow-y-auto">
            <div class="flex flex-col">
                <span class="text-xs font-semibold text-gray-600 mb-1.5">Request Type <span class="text-red-600">*</span></span>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" id="laTypeClosed" onclick="laSetType('closed')" class="py-2 rounded-lg border-2 text-sm font-semibold">Closed Period</button>
                    <button type="button" id="laTypeBack" onclick="laSetType('back')" class="py-2 rounded-lg border-2 text-sm font-semibold">Back Date</button>
                </div>
            </div>

            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-700">
                <i class="fas fa-info-circle mr-1"></i><span id="laTypeInfo"></span>
            </div>

            <div id="laClosedFields" class="space-y-4">
                {{-- Hanya tampil bila pemohon punya lebih dari satu pilihan (misalnya tim Support yang juga anggota project). --}}
                <div id="laDomainField" class="hidden flex flex-col">
                    <span class="text-xs font-semibold text-gray-600 mb-1.5">For Timesheet <span class="text-red-600">*</span></span>
                    <div id="laDomainOptions" class="grid grid-cols-2 gap-2"></div>
                    <p class="mt-1 text-xs text-gray-400">Project requests go to the Project Head, Support requests go to the Support Head.</p>
                </div>
                <div class="flex flex-col">
                    <label class="text-xs font-semibold text-gray-600 mb-1.5">Select Period <span class="text-red-600">*</span></label>
                    <select id="laPeriodSelect" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                        <option value="">- Loading periods... -</option>
                    </select>
                </div>
            </div>

            <div id="laBackFields" class="hidden space-y-4">
                <div class="flex flex-col">
                    <label class="text-xs font-semibold text-gray-600 mb-1.5" for="laDateInput">Date <span class="text-red-600">*</span></label>
                    <input type="date" id="laDateInput" onchange="laAddDate(this.value)"
                        class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                    <p class="mt-1 text-xs text-gray-400">Only past dates in the open period. Max 5 dates per request.</p>
                    <div id="laDateChips" class="flex flex-wrap gap-1.5 mt-2"></div>
                    <div id="laDateNotice" role="alert" class="hidden mt-2 bg-amber-50 border border-amber-300 rounded-lg p-3 text-xs text-amber-800">
                        <p><i class="fas fa-triangle-exclamation mr-1"></i><span id="laDateNoticeText"></span></p>
                        <button type="button" id="laDateNoticeAction" onclick="laGoToClosedPeriod()"
                            class="hidden mt-2 px-3 py-1.5 bg-white border border-amber-400 rounded-md font-semibold hover:bg-amber-100">Request Closed Period</button>
                    </div>
                </div>
                <div class="flex flex-col">
                    <label class="text-xs font-semibold text-gray-600 mb-1.5" for="laProjectSelect">Project <span class="text-red-600">*</span></label>
                    <select id="laProjectSelect" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                        <option value="">- Loading projects... -</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-400">Active projects you are a member of.</p>
                </div>
            </div>

            @php $laReason = \App\Support\LateAccessSettings::get()['reason']; @endphp
            <div class="flex flex-col {{ $laReason === 'off' ? 'hidden' : '' }}">
                <label class="text-xs font-semibold text-gray-600 mb-1.5" for="laRequestNotes">Reason / Notes @if($laReason === 'required')<span class="text-red-600">*</span>@else<span class="font-normal text-gray-400">(optional)</span>@endif</label>
                <textarea id="laRequestNotes" rows="3" maxlength="1000" @required($laReason === 'required')
                    placeholder="Explain why you need late access..."
                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 resize-none"></textarea>
            </div>
        </div>

        {{-- Tab: History --}}
        <div id="laPanelHistory" class="hidden p-5 overflow-y-auto flex-1">
            <!-- Valid period info banner -->
            <div id="laValidPeriodsInfo" class="mb-4 bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-700 hidden">
                <p class="font-semibold mb-1"><i class="fas fa-calendar-check mr-1"></i>Periods you can submit to:</p>
                <div id="laValidPeriodsList"></div>
            </div>
            <div id="laHistoryList"><p class="text-xs text-gray-400 text-center py-6">Loading...</p></div>
        </div>

        <div id="laRequestFooter" class="flex justify-end gap-3 px-6 py-4 border-t border-gray-200 bg-gray-50 flex-shrink-0">
            <button onclick="closeLateAccessModal()" class="px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="submitLateAccessRequest()" class="px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">
                Submit Request
            </button>
        </div>
        <div id="laHistoryFooter" class="hidden flex justify-end gap-3 px-6 py-4 border-t border-gray-200 bg-gray-50 flex-shrink-0">
            <button onclick="closeLateAccessModal()" class="px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Close</button>
        </div>
    </div>
</div>

@push('scripts')
<script>
const _laCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const _laHdr  = () => ({ 'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':_laCsrf() });

const _laOffline = 'Unable to reach the server. Please check your internet connection and try again.';
// Balasan server yang bukan JSON (sesi habis, kesalahan server) tetap menghasilkan pesan yang jelas.
async function _laRead(res) {
    const data = await res.json().catch(() => null);
    if (data && res.status < 500) return data;
    const message = [401, 419].includes(res.status)
        ? 'Your session has expired. Please refresh the page and sign in again.'
        : `The server could not process the request (error ${res.status}). Please try again, or contact your administrator if the problem continues.`;
    return { success: false, message };
}

// ── Request Type: Closed Period / Back Date ───────────────────────────────
const _LA_MAX_DATES = 5;
let _laType = 'closed';
let _laDates = [];            // [{ date, label }]
let _laNoticePeriodId = null; // period to preselect when jumping to Closed Period
let _laDomains = [];          // pilihan "For Timesheet" dari server
let _laDomain  = null;

function laRenderDomains() {
    const field = document.getElementById('laDomainField');
    field.classList.toggle('hidden', _laDomains.length < 2);
    document.getElementById('laDomainOptions').innerHTML = _laDomains.map(d => {
        const on = d === _laDomain;
        return `<button type="button" onclick="laSetDomain('${d}')" aria-pressed="${on}"
            class="py-2 rounded-lg border-2 text-sm font-semibold ${on ? 'primary-border bg-gray-50 text-gray-900' : 'border-gray-200 text-gray-600'}">${d === 'project' ? 'Project' : 'Support'}</button>`;
    }).join('');
}

function laSetDomain(domain) {
    if (!_laDomains.includes(domain)) return;
    _laDomain = domain;
    laRenderDomains();
}
const _laEsc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));

function laSetType(type) {
    _laType = type;
    const back = type === 'back';
    document.getElementById('laClosedFields').classList.toggle('hidden', back);
    document.getElementById('laBackFields').classList.toggle('hidden', !back);
    [['laTypeClosed', !back], ['laTypeBack', back]].forEach(([id, on]) => {
        const el = document.getElementById(id);
        el.setAttribute('aria-pressed', on ? 'true' : 'false');
        el.classList.toggle('primary-border', on);
        el.classList.toggle('bg-gray-50', on);
        el.classList.toggle('text-gray-900', on);
        el.classList.toggle('border-gray-200', !on);
        el.classList.toggle('text-gray-600', !on);
    });
    document.getElementById('laTypeInfo').textContent = back
        ? 'Select the date you forgot to fill, within the open period. Your request will be reviewed by your Head and RPMO. Access is valid {{ \App\Support\LateAccessSettings::durationLabel() }}, or until the related Closed Period access ends if that is earlier.'
        : 'Select a closed period you still need to submit timesheets for. Your request will be reviewed by your Head and RPMO.';
}

async function laLoadBackDateOptions() {
    const sel = document.getElementById('laProjectSelect');
    try {
        const res  = await fetch('/api/timesheets/backdate/options', { headers: _laHdr(), credentials: 'same-origin' });
        const json = await _laRead(res);
        if (!json.success) {
            sel.innerHTML = '<option value="">Not available</option>';
            laShowNotice(json.message || 'Back Date is not available for your account.');
            return;
        }
        document.getElementById('laDateInput').max = json.data.max_date;
        sel.innerHTML = json.data.projects.length
            ? '<option value="">- Select project -</option>' + json.data.projects.map(p => `<option value="${p.id}">${_laEsc(p.name)}</option>`).join('')
            : '<option value="">No active project you are a member of</option>';
    } catch (e) {
        sel.innerHTML = '<option value="">Projects could not be loaded</option>';
        laShowNotice(_laOffline);
    }
}

function laShowNotice(message, periodId = null) {
    _laNoticePeriodId = periodId;
    document.getElementById('laDateNotice').classList.toggle('hidden', !message);
    document.getElementById('laDateNoticeText').textContent = message;
    document.getElementById('laDateNoticeAction').classList.toggle('hidden', !periodId);
}

async function laAddDate(value) {
    const input = document.getElementById('laDateInput');
    // Browsers fire change for every typed year digit (0002, 0020, ...): wait for a full year.
    if (!value || value < '2000-01-01') return;
    laShowNotice('');
    if (_laDates.some(d => d.date === value)) { input.value = ''; return; }
    if (_laDates.length >= _LA_MAX_DATES) {
        input.value = '';
        laShowNotice(`A request can hold at most ${_LA_MAX_DATES} dates.`);
        return;
    }
    try {
        const res  = await fetch(`/api/timesheets/backdate/check?date=${encodeURIComponent(value)}`, { headers: _laHdr(), credentials: 'same-origin' });
        const json = await _laRead(res);
        input.value = '';
        if (!json.success) { laShowNotice(json.message || 'This date cannot be used.'); return; }
        const d = json.data;
        if (!d.allowed) {
            const needsClosed = d.code === 'needs_closed_period';
            laShowNotice(d.message, needsClosed ? d.period_id : null);
            if (needsClosed && window.showNotification) showNotification(d.message, 'error');
            return;
        }
        if (!_laDates.some(x => x.date === d.date) && _laDates.length < _LA_MAX_DATES) {
            _laDates.push({ date: d.date, label: d.date_label });
            _laDates.sort((a, b) => a.date.localeCompare(b.date));
            laRenderChips();
        }
    } catch (e) {
        laShowNotice(_laOffline);
    }
}

function laRemoveDate(date) {
    _laDates = _laDates.filter(d => d.date !== date);
    laRenderChips();
}

function laRenderChips() {
    document.getElementById('laDateChips').innerHTML = _laDates.map(d => `
        <span class="inline-flex items-center gap-1.5 pl-2.5 pr-1.5 py-1 rounded-md border border-gray-300 bg-gray-50 text-xs text-gray-700">
            ${_laEsc(d.label)}
            <button type="button" aria-label="Remove ${_laEsc(d.label)}" onclick="laRemoveDate('${_laEsc(d.date)}')" class="text-gray-400 hover:text-red-700"><i class="fas fa-times"></i></button>
        </span>`).join('');
}

async function laGoToClosedPeriod() {
    const periodId = _laNoticePeriodId;
    laSetType('closed');
    laSetDomain('project'); // datang dari Back Date: Closed Period untuk timesheet Project
    const sel = document.getElementById('laPeriodSelect');
    if (periodId && sel.querySelector(`option[value="${periodId}"]`)) {
        sel.value = String(periodId);
        sel.dispatchEvent(new Event('change', { bubbles: true })); // refresh the visible dropdown label
    }
}

async function openLateAccessModal() {
    document.getElementById('lateAccessModal').classList.remove('hidden');
    lateAccessTab('request');
    _laDates = [];
    _laNoticePeriodId = null;
    laRenderChips();
    laShowNotice('');
    laSetType('closed');
    laLoadBackDateOptions();
    // Load closed periods for the dropdown
    try {
        const res  = await fetch('/api/periods/closed', { headers: _laHdr(), credentials: 'same-origin' });
        const data = await _laRead(res);
        const sel  = document.getElementById('laPeriodSelect');
        _laDomains = data.domains || [];
        _laDomain  = _laDomains.length === 1 ? _laDomains[0] : null;
        laRenderDomains();
        if (!data.success && window.showNotification) showNotification(data.message || 'The periods could not be loaded.', 'error');
        if (data.success && data.data.length) {
            sel.innerHTML = '<option value="">- Select period -</option>'
                + data.data.map(p => `<option value="${p.id}">${p.label} (${p.start_date} - ${p.end_date})</option>`).join('');
        } else {
            sel.innerHTML = `<option value="">${data.success ? 'No closed periods available' : 'Periods could not be loaded'}</option>`;
        }
    } catch (e) {
        document.getElementById('laPeriodSelect').innerHTML = '<option value="">Failed to load periods</option>';
    }
}

function closeLateAccessModal() {
    document.getElementById('lateAccessModal').classList.add('hidden');
}

function lateAccessTab(tab) {
    const isReq = tab === 'request';
    document.getElementById('laPanelRequest').classList.toggle('hidden', !isReq);
    document.getElementById('laPanelHistory').classList.toggle('hidden', isReq);
    document.getElementById('laRequestFooter').classList.toggle('hidden', !isReq);
    document.getElementById('laHistoryFooter').classList.toggle('hidden', isReq);
    document.getElementById('laTabRequest').className = `flex-1 py-2.5 text-xs font-semibold transition-all ${isReq ? 'text-red-700 border-b-2 border-red-700' : 'text-gray-500 border-b-2 border-transparent hover:text-gray-700'}`;
    document.getElementById('laTabHistory').className = `flex-1 py-2.5 text-xs font-semibold transition-all ${!isReq ? 'text-red-700 border-b-2 border-red-700' : 'text-gray-500 border-b-2 border-transparent hover:text-gray-700'}`;
    if (!isReq) loadLateAccessHistory();
}

function _laRemainingTime(expiresAtIso) {
    if (!expiresAtIso) return null;
    const diff = new Date(expiresAtIso) - new Date();
    if (diff <= 0) return null;
    const h = Math.floor(diff / 3600000);
    const d = Math.floor(h / 24);
    if (d > 0) return `${d}d ${h % 24}h remaining`;
    if (h > 0) return `${h}h remaining`;
    const m = Math.floor(diff / 60000);
    return `${m}m remaining`;
}

async function loadLateAccessHistory() {
    document.getElementById('laHistoryList').innerHTML = '<p class="text-xs text-gray-400 text-center py-6">Loading...</p>';
    document.getElementById('laValidPeriodsInfo').classList.add('hidden');

    try {
        // Back Date history (a failure here must not hide the Closed Period history)
        const backPromise = fetch('/api/timesheets/backdate/mine', { headers: _laHdr(), credentials: 'same-origin' })
            .then(r => r.json()).then(j => (j.success ? j.data : [])).catch(() => []);

        // Load request history + valid periods in parallel
        const [histRes, vpRes] = await Promise.all([
            fetch('/api/periods/my-exception-requests', { headers: _laHdr(), credentials: 'same-origin' }),
            fetch('/api/timesheets/valid-periods',       { headers: _laHdr(), credentials: 'same-origin' }),
        ]);
        const histData = await histRes.json();
        const vpData   = await vpRes.json();
        if (!histData.success) throw new Error('history');

        // ── Valid period info banner ──────────────────────────────────────────
        if (vpData.success) {
            const vp  = vpData.data;
            const all = [...(vp.active_window || []), ...(vp.late_exceptions || [])];
            if (all.length) {
                const lines = all.map(p => {
                    if (p.type === 'late_exception') {
                        const rem = _laRemainingTime(p.expires_at_iso);
                        return `<span class="inline-flex items-center gap-1 mr-2 mb-1 px-2 py-0.5 bg-yellow-100 text-yellow-800 rounded-full font-semibold">
                            <i class="fas fa-clock text-[9px]"></i>${p.label}
                            ${rem ? `<span class="font-normal opacity-75">(${rem})</span>` : '<span class="font-normal opacity-75">(expired)</span>'}
                        </span>`;
                    }
                    const ok = p.global_status === 'open' && p.domain_status === 'open';
                    return `<span class="inline-flex items-center gap-1 mr-2 mb-1 px-2 py-0.5 ${ok ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500'} rounded-full font-semibold">
                        ${p.label} <span class="font-normal opacity-75">(${p.type === 'current' ? 'current period' : 'previous period'}${ok ? '' : ' - not open'})</span>
                    </span>`;
                }).join('');
                document.getElementById('laValidPeriodsList').innerHTML = `<div class="flex flex-wrap mt-1">${lines}</div>`;
                document.getElementById('laValidPeriodsInfo').classList.remove('hidden');
            }
        }

        // ── Request history ───────────────────────────────────────────────────
        const backRows = await backPromise;
        const requests = [...(histData.data || []), ...backRows]
            .sort((a, b) => String(b.sort_at ?? '').localeCompare(String(a.sort_at ?? '')));
        if (!requests.length) {
            document.getElementById('laHistoryList').innerHTML = '<p class="text-xs text-gray-400 text-center py-6">No requests yet.</p>';
            return;
        }

        document.getElementById('laHistoryList').innerHTML = requests.map(r => {
            const rem = r.is_access_active ? _laRemainingTime(r.expires_at_iso) : null;
            const expiredBadge = r.is_expired
                ? `<p class="text-xs text-gray-400 mt-1.5 flex items-center gap-1"><i class="fas fa-clock-rotate-left text-[10px]"></i>Access expired ${r.expires_at}</p>`
                : '';
            const activeBadge = r.is_access_active
                ? `<p class="text-xs text-green-600 mt-1.5 font-medium flex items-center gap-1">
                    <i class="fas fa-check-circle"></i>Access active until ${r.expires_at}
                    ${rem ? `<span class="text-green-500 font-normal">(${rem})</span>` : ''}
                   </p>`
                : '';

            return `
            <div class="border border-gray-200 rounded-lg p-3 mb-3 ${r.is_access_active ? 'border-green-200 bg-green-50/40' : ''}">
                <div class="flex items-start justify-between gap-2 mb-1">
                    <div>
                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-semibold ${r.type === 'back_date' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600'}">${r.type === 'back_date' ? 'Back Date' : 'Closed Period'}</span>
                        <p class="text-sm font-semibold text-gray-900 mt-1">${_laEsc(r.type === 'back_date' ? r.dates_label : r.period_label)}</p>
                        ${r.type === 'back_date' ? `<p class="text-xs text-gray-500">${_laEsc(r.project_name)}</p>` : (r.domain ? `<p class="text-xs text-gray-500">For ${r.domain === 'project' ? 'Project' : 'Support'} timesheets</p>` : '')}
                    </div>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold shrink-0 ${r.status_color}">${r.status_label}</span>
                </div>
                ${r.notes ? `<p class="text-xs text-gray-600 mt-1.5 bg-gray-50 rounded px-2 py-1">${_laEsc(r.notes)}</p>` : ''}
                ${r.status === 'pending_head' ? `<p class="text-xs text-yellow-600 mt-1.5"><i class="fas fa-hourglass-half mr-1"></i>Waiting for Head approval.</p>` : ''}
                ${r.status === 'pending_rpmo' ? `<p class="text-xs text-blue-600 mt-1.5"><i class="fas fa-hourglass-half mr-1"></i>Approved by Head. Waiting for RPMO.</p>` : ''}
                ${activeBadge}${expiredBadge}
                ${r.status === 'rejected' ? `<p class="text-xs text-red-500 mt-1.5"><i class="fas fa-times-circle mr-1"></i>Rejected: ${_laEsc(r.rejection_notes ?? '-')}</p>` : ''}
                <p class="text-xs text-gray-300 mt-2">Submitted: ${r.created_at}</p>
            </div>`;
        }).join('');

    } catch (e) {
        document.getElementById('laHistoryList').innerHTML = '<p class="text-xs text-red-400 text-center py-6">Your request history could not be loaded. Please close this window and try again.</p>';
    }
}

async function submitBackDateRequest() {
    const projectId = document.getElementById('laProjectSelect').value;
    const notes     = document.getElementById('laRequestNotes').value.trim();
    const fail = msg => { if (window.showNotification) showNotification(msg, 'error'); };
    if (!_laDates.length) return fail('Please choose at least one date.');
    if (!projectId) return fail('Please select a project.');
    if (!notes && document.getElementById('laRequestNotes').required) { document.getElementById('laRequestNotes').focus(); return fail('Please provide a reason for your request.'); }
    try {
        const res  = await fetch('/api/timesheets/backdate', {
            method: 'POST',
            headers: _laHdr(),
            credentials: 'same-origin',
            body: JSON.stringify({ dates: _laDates.map(d => d.date), delivery_projects_id: parseInt(projectId), notes }),
        });
        const data = await _laRead(res);
        if (data.success) {
            if (window.showNotification) showNotification(data.message, 'success');
            document.getElementById('laRequestNotes').value = '';
            _laDates = [];
            laRenderChips();
            lateAccessTab('history');
        } else {
            if (data.code === 'needs_closed_period') laShowNotice(data.message, data.period_id);
            fail(data.message || 'Your request could not be submitted. Please try again.');
        }
    } catch (e) {
        fail(_laOffline);
    }
}

async function submitLateAccessRequest() {
    if (_laType === 'back') return submitBackDateRequest();
    const periodId = document.getElementById('laPeriodSelect').value;
    const notes    = document.getElementById('laRequestNotes').value.trim();
    if (_laDomains.length > 1 && !_laDomain) {
        if (window.showNotification) showNotification('Please choose Project or Support first.', 'error');
        return;
    }
    if (!periodId) {
        if (window.showNotification) showNotification('Please select a period first.', 'error');
        return;
    }
    if (!notes && document.getElementById('laRequestNotes').required) {
        if (window.showNotification) showNotification('Please provide a reason for your request.', 'error');
        document.getElementById('laRequestNotes').focus();
        return;
    }
    try {
        const res  = await fetch('/api/periods/exception-requests', {
            method: 'POST',
            headers: _laHdr(),
            credentials: 'same-origin',
            body: JSON.stringify({ period_id: parseInt(periodId), notes: notes || null, domain: _laDomain }),
        });
        const data = await _laRead(res);
        if (data.success) {
            if (window.showNotification) showNotification(data.message, 'success');
            document.getElementById('laRequestNotes').value = '';
            lateAccessTab('history'); // switch to history to show the new request
        } else {
            if (window.showNotification) showNotification(data.message || 'Your request could not be submitted. Please try again.', 'error');
        }
    } catch (e) {
        if (window.showNotification) showNotification(_laOffline, 'error');
    }
}
</script>
@endpush
@endif

{{-- ── Timesheet Export (Head & above) ──────────────────────────────────── --}}
{{-- No modal/filter form - exports exactly what's currently on screen: whichever
     type tab (All/Project/Support/Office) is active decides the column layout,
     and every active filter (search, status, date range, sort) is the same one the
     table sends to the server (_tsListParams), so the export can't drift out of sync with the table. --}}
@if($isHead || $isAdminMode)
@if(!empty($exportOptions))
    @include('calendar.partials.timesheet-export-dialog')
@endif
@push('scripts')
<script>
function runTsExportNow(range, chosenType) {
    if (!range && (!filteredTimesheets || filteredTimesheets.length === 0)) {
        if (window.showNotification) showNotification('No timesheets to export for the current filters.', 'error');
        return;
    }

    // Pilih field/template dulu (daftar field mengikuti tipe yang dipilih).
    const typeFilter = range ? chosenType : (currentFilters.type_filter || window.lockedType || '');
    const typeLabels = { '': 'All', support: 'Support', project: 'Project', non_project: 'Non Project', office: 'Office' };
    ExportPicker.open({
        type: 'timesheet_' + (typeFilter || 'all'),
        title: 'Export Timesheet (' + (typeLabels[typeFilter] || typeFilter) + ')',
        onConfirm: (cols) => doTsExport(typeFilter, cols, range),
    });
}

async function doTsExport(typeFilter, cols, range) {
    const btn = document.getElementById('btnTsExportNow');
    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Menyiapkan...';
    }

    // The own-timesheet table is paged, so the screen's filters go to the server (which exports every
    // matching row, in the order shown); the approval views still send the ids they hold.
    const scope = range ? { range } : (_tsServerMode() ? { list: _tsListParams() } : { ids: filteredTimesheets.map(t => t.id) });

    try {
        const res = await fetch('/api/timesheets/export', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            credentials: 'same-origin',
            body: JSON.stringify({ ...scope, type_filter: typeFilter, cols: cols || [] }),
        });
        if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || 'Export gagal.');
        const blob = await res.blob();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'TIMESHEET_' + new Date().toLocaleDateString('id-ID').replace(/\//g, '') + '.xlsx';
        a.click();
        URL.revokeObjectURL(a.href);
        if (window.showNotification) showNotification('Export berhasil diunduh.', 'success');
    } catch (e) {
        if (window.showNotification) showNotification(e.message || 'Export gagal.', 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}
</script>
@endpush
@endif

@if(($lateApproval ?? false) || ($lateView ?? false))
<script>
// Head: hanya tahap Head, angka = menunggu Head. Pemantau: semua tahap, angka = semua yang masih menunggu.
const _lateHead = {{ ($lateApproval ?? false) ? 'true' : 'false' }};
let lateWaiting = null;
window.lateAccessScope = {
    only: 'project',
    headOnly: _lateHead,
    onLoaded: rows => {
        const waiting = rows.filter(r => _lateHead ? r.status === 'pending_head' : String(r.status).startsWith('pending')).length;
        lateWaiting = waiting;
        renderLateReviewLabel();
    },
};
</script>
@include('partials.late-access-queue')
<script>
let lateOpen = false;

function renderLateReviewLabel() {
    document.getElementById('lateReviewLabel').textContent = lateOpen
        ? 'Back to Timesheets'
        : 'Review Late Access' + (lateWaiting === null ? '' : ` (${lateWaiting})`);
}

function showLateAccess(on) {
    lateOpen = on;
    renderLateReviewLabel();
    document.getElementById('lateAccessPanel').classList.toggle('hidden', !on);
    document.querySelector('.ts-card').classList.toggle('hidden', on);
}

function toggleLateAccess() {
    showLateAccess(!lateOpen);
}

// Dipanggil filterByType(): berpindah tab kembali ke daftar timesheet.
function syncLateAccessSwitch() {
    showLateAccess(false);
}

document.addEventListener('DOMContentLoaded', () => {
    showLateAccess(false);
    loadExRequests();
    // Dibuka dari notifikasi.
    if (new URLSearchParams(location.search).has('late_access')) {
        if (!window.lockedType && document.getElementById('typeTabProject')) filterByType('project');
        showLateAccess(true);
    }
});
</script>
@endif

{{-- Right-click > Detail on a Project row opens this side panel. --}}
@include('calendar.partials.timesheet-detail-panel')

@endsection