@extends('dashboard')

@section('title', 'Master Business Partner')
@section('page-title', 'Business Partner Management')

@section('content')
<script>
// Menu 'Actions (Edit/Delete)' di bawah Master > Business Partner.
// Mirror canEmployeeAction di master/employee/index.blade.php.
const canCustomerAction = {{ $can('master.customer.action') ? 'true' : 'false' }};
</script>
<div class="bg-white rounded-xl p-6 shadow-sm">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6 pb-4 border-b-2 border-gray-100">
        <h2 class="text-2xl font-bold text-gray-900">Business Partner Management</h2>
    </div>

    <!-- Table Section -->
    <div class="mt-6">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-4">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Business Partner List</h3>
                <span id="customerShowingText" class="text-xs text-gray-500"></span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('master.customer.grouping') }}" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 mr-1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                    </svg>
                    View Grouping
                </a>
                @if($can('master.customer.export'))
                <button type="button" onclick="exportCustomers()" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 text-green-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    Export Excel
                </button>
                @endif
                @if($can('master.customer.create'))
                <button onclick="openCreateModal()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                    Create Business Partner
                </button>
                @endif
            </div>
        </div>

        {{-- Wrapper scroll sendiri (overflow-auto + max-height) supaya header kolom, yang berisi
             filter, tetap menempel di atas saat baris di-scroll, sama dengan Employee Management. --}}
        <div id="customerTableWrapper" class="overflow-auto border border-gray-200 rounded-lg" style="max-height:75vh;">
            <table class="w-full" style="border-collapse:separate; border-spacing:0;">
                <thead class="bg-gray-50">
                    <tr>
                        {{-- EMAIL: keyword search filter (panel mengambang, sama dengan ECI / Full Name di Employee Management) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <button type="button" id="emailFilterBtn" onclick="toggleKeywordFilter('email', event)"
                                class="w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Email</span>
                                <svg id="emailFilterIcon" class="w-3.5 h-3.5 text-gray-300 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div id="emailFilterPanel" class="hidden absolute mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search by email</label>
                                <input type="text" id="filterEmail" placeholder="e.g. name@company.com"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400"
                                    oninput="onKeywordFilterInput('email')">
                                <div class="flex justify-end gap-2 mt-3">
                                    <button type="button" onclick="clearKeywordFilter('email')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- COMPANY NAME: keyword search filter (panel mengambang, sama dengan ECI / Full Name di Employee Management) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <button type="button" id="nameFilterBtn" onclick="toggleKeywordFilter('name', event)"
                                class="w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Company Name</span>
                                <svg id="nameFilterIcon" class="w-3.5 h-3.5 text-gray-300 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div id="nameFilterPanel" class="hidden absolute mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Search company name</label>
                                <input type="text" id="filterName" placeholder="e.g. PT Maju..."
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm font-normal text-gray-700 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400"
                                    oninput="onKeywordFilterInput('name')">
                                <div class="flex justify-end gap-2 mt-3">
                                    <button type="button" onclick="clearKeywordFilter('name')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                </div>
                            </div>
                        </th>
                        {{-- TYPE: column filter dropdown (multi-select) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <div class="custom-dd relative w-full" id="ddFilterType" data-multi="true" data-fixed="true" data-onchange="applyFilters">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Type</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" /></svg>
                                </button>
                                <input type="hidden" id="filterType" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] pt-1.5 overflow-y-auto" style="max-height:260px;min-width:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All Type</button>
                                    <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 text-left" data-value="Customer"><span class="custom-dd-item-text">Customer</span><svg class="custom-dd-check w-4 h-4 text-red-800 opacity-0 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg></button>
                                    <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 text-left" data-value="Vendor"><span class="custom-dd-item-text">Vendor</span><svg class="custom-dd-check w-4 h-4 text-red-800 opacity-0 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg></button>
                                    <div class="sticky bottom-0 bg-white border-t border-gray-100 px-3 py-2 flex justify-end">
                                        <button type="button" onclick="clearCustomDropdownMulti('filterType'); applyFilters();" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </th>
                        {{-- CUSTOMER GROUP: column filter dropdown (multi-select) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <div class="custom-dd relative w-full" id="ddFilterCustomerGroup" data-multi="true" data-fixed="true" data-searchable="true" data-search-placeholder="Search group..." data-onchange="applyFilters">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Customer Group</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" /></svg>
                                </button>
                                <input type="hidden" id="filterCustomerGroup" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] pt-1.5 overflow-y-auto" style="max-height:260px;min-width:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All Customer Group</button>
                                    @foreach(($groupOptions ?? []) as $opt)
                                    <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 text-left" data-value="{{ $opt }}"><span class="custom-dd-item-text">{{ $opt }}</span><svg class="custom-dd-check w-4 h-4 text-red-800 opacity-0 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg></button>
                                    @endforeach
                                    <div class="sticky bottom-0 bg-white border-t border-gray-100 px-3 py-2 flex justify-end">
                                        <button type="button" onclick="clearCustomDropdownMulti('filterCustomerGroup'); applyFilters();" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </th>
                        {{-- CUSTOMER CATEGORY: column filter dropdown (multi-select) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <div class="custom-dd relative w-full" id="ddFilterCategory" data-multi="true" data-fixed="true" data-onchange="applyFilters">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Customer Category</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" /></svg>
                                </button>
                                <input type="hidden" id="filterCategory" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] pt-1.5 overflow-y-auto" style="max-height:260px;min-width:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All Customer Category</button>
                                    @foreach(($categoryOptions ?? []) as $opt)
                                    <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 text-left" data-value="{{ $opt }}"><span class="custom-dd-item-text">{{ $opt }}</span><svg class="custom-dd-check w-4 h-4 text-red-800 opacity-0 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg></button>
                                    @endforeach
                                    <div class="sticky bottom-0 bg-white border-t border-gray-100 px-3 py-2 flex justify-end">
                                        <button type="button" onclick="clearCustomDropdownMulti('filterCategory'); applyFilters();" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </th>
                        @if(!empty($industryOptions))
                        {{-- INDUSTRY SECTOR: column filter dropdown (multi-select) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <div class="custom-dd relative w-full" id="ddFilterIndustry" data-multi="true" data-fixed="true" data-searchable="true" data-search-placeholder="Search industry..." data-onchange="applyFilters">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Industry Sector</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" /></svg>
                                </button>
                                <input type="hidden" id="filterIndustry" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] pt-1.5 overflow-y-auto" style="max-height:260px;min-width:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All Industry Sector</button>
                                    @foreach(($industryOptions ?? []) as $opt)
                                    <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 text-left" data-value="{{ $opt }}"><span class="custom-dd-item-text">{{ $opt }}</span><svg class="custom-dd-check w-4 h-4 text-red-800 opacity-0 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg></button>
                                    @endforeach
                                    <div class="sticky bottom-0 bg-white border-t border-gray-100 px-3 py-2 flex justify-end">
                                        <button type="button" onclick="clearCustomDropdownMulti('filterIndustry'); applyFilters();" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </th>
                        @else
                        <th class="text-center px-3 py-2 text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap border-b border-gray-200 sticky top-0 bg-gray-50 z-10">Industry Sector</th>
                        @endif
                        {{-- STATUS: column filter dropdown (single-select, sama dengan Employee Management) --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50 sticky top-0 z-10">
                            <div class="custom-dd relative w-full" id="ddFilterStatus" data-fixed="true" data-onchange="applyFilters">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2 cursor-pointer hover:bg-gray-100 transition-colors">
                                    <span class="flex-1 text-center text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap">Status</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-colors ml-auto shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd" /></svg>
                                </button>
                                <input type="hidden" id="filterStatus" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] pt-1.5 overflow-y-auto" style="max-height:220px;min-width:170px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All Status</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="active">Active</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="blocked">Blocked</button>
                                    <div class="flex justify-end gap-2 px-3 py-2 border-t border-gray-100">
                                        <button type="button" onclick="setCustomDropdownValue('filterStatus', ''); applyFilters();" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
                                    </div>
                                </div>
                            </div>
                        </th>
                        {{-- ACTIONS: no filter --}}
                        <th class="text-center px-3 py-2 text-xs font-semibold text-gray-700 uppercase tracking-wider whitespace-nowrap border-b border-gray-200 sticky top-0 bg-gray-50 z-10">Actions</th>
                    </tr>
                </thead>
                <tbody id="customerTableBody" class="bg-white divide-y divide-gray-100">
                    <!-- Dynamic rows will be inserted here by JavaScript -->
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div id="customerPagination" class="flex items-center justify-end mt-4 px-1 min-h-[36px]"></div>
    </div>
</div>

<!-- SIMPLIFIED Modal Create Business Partner - Only Essential Fields -->
<div id="customerModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-6xl w-full max-h-[90vh] overflow-y-auto shadow-2xl">
        <!-- Modal Header -->
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200">
            <h3 id="modalTitle" class="text-xl font-bold text-gray-900">Create Business Partner</h3>
            <button onclick="closeModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Modal Body - 3 Columns Layout -->
        <div class="p-6">
            <form id="customerForm">
                <input type="hidden" id="customerId">
                <meta name="csrf-token" content="{{ csrf_token() }}">
                
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- SECTION 1: GENERAL DATA -->
                    <div class="space-y-4">
                        <h4 class="text-base font-bold text-gray-900 mb-4 pb-2 border-b-2 border-gray-200">General Data</h4>

                        <div class="flex items-start gap-2 p-3 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-700">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 flex-shrink-0 mt-0.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                            </svg>
                            <span>Login access is managed per <strong>Contact Person</strong> - go to the Contact tab after saving to grant Jarvies access.</span>
                        </div>

                        {{-- Type Business Partner. Wajib: menentukan data ini muncul
                             sebagai Customer (klien) atau Vendor di modul lain. --}}
                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Type <span class="text-red-600">*</span></label>
                            <div class="custom-dd relative" id="ddPartnerType" data-fixed="true" data-onchange="onPartnerTypeChange">
                                <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded text-sm hover:border-gray-400 transition-all text-left">
                                    <span class="custom-dd-label text-gray-600">Customer</span>
                                    <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="partnerType" value="Customer" required>
                                <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50" data-value="Customer">Customer</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50" data-value="Vendor">Vendor</button>
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 mt-1">Vendors are selectable as the Vendor of a delivery support; customers as the client.</span>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Customer Code <span class="text-red-600">*</span></label>
                            <input type="text" id="customerCode" required maxlength="50" placeholder="e.g. ACME"
                                oninput="this.value=this.value.toUpperCase().replace(/[^A-Z0-9]/g,'')"
                                class="px-3 py-2 border border-gray-300 rounded text-sm font-mono tracking-widest focus:outline-none focus:ring-2 focus:ring-red-800 uppercase">
                            <span class="text-xs text-gray-400 mt-1">Max 4 characters, letters and numbers only.</span>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Company Email</label>
                            <input type="email" id="email" placeholder="info@company.com (optional)" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Email Domain</label>
                            <input type="text" id="customerDomain" placeholder="@company.com (optional)"
                                   class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                            <span class="text-xs text-gray-400 mt-1">Inbox emails whose sender ends with this domain will be routed to this customer's staging tickets.</span>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Title</label>
                            <input type="text" id="title" placeholder="e.g., PT, CV, UD" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Company Name <span class="text-red-600">*</span></label>
                            <input type="text" id="companyName" required placeholder="Enter company name" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Search Term</label>
                            <input type="text" id="searchTerm" placeholder="Auto-generated from company name" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Contact Name</label>
                            <input type="text" id="contactName" placeholder="Contact person name" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Contact Phone</label>
                            <input type="text" id="contactPhone" placeholder="Contact phone number" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">AE (Account Executive)</label>
                            <div class="custom-dd relative" id="ddAccountExecutive" data-searchable="true" data-fixed="true">
                                <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded text-sm hover:border-gray-400 transition-all text-left">
                                    <span class="custom-dd-label text-gray-400">- Select Employee -</span>
                                    <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="ecAccountExecutive" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50" data-value="">- Select Employee -</button>
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 mt-1">Only employees with a Sales role are listed.</span>
                        </div>
                    </div>

                    <!-- SECTION 2: STANDARD ADDRESS -->
                    <div class="space-y-4">
                        <h4 class="text-base font-bold text-gray-900 mb-4 pb-2 border-b-2 border-gray-200">Standard Address</h4>
                        
                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Street</label>
                            <input type="text" id="street" placeholder="Street address" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Building Name</label>
                            <input type="text" id="buildingName" placeholder="Nama gedung / tempat" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Full Address</label>
                            <textarea id="fullAddress" rows="2" placeholder="Alamat lengkap" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800"></textarea>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Postal Code</label>
                            <input type="text" id="postalCode" placeholder="Postal code" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        {{-- Alamat cascading (Country → Region → City → District → Village)
                             via tabel `wilayah` (API /api/regions/children). Nilai yang
                             disimpan tetap NAMA. Mirror modal Create/Edit Employee. --}}
                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Country</label>
                            <select id="country" class="addr-select px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                                <option value="Indonesia" selected>Indonesia</option>
                            </select>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Region/Province</label>
                            <select id="region" onchange="addrOnRegionChange()" data-searchable="true" data-search-placeholder="Search region..." class="addr-select px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                                <option value="">-- Select Region --</option>
                            </select>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">City</label>
                            <select id="city" onchange="addrOnCityChange()" data-searchable="true" data-search-placeholder="Search city..." class="addr-select px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                                <option value="">-- Select City --</option>
                            </select>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">District</label>
                            <select id="district" onchange="addrOnDistrictChange()" data-searchable="true" data-search-placeholder="Search district..." class="addr-select px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                                <option value="">-- Select District --</option>
                            </select>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Rural / Urban Villages</label>
                            <select id="village" data-searchable="true" data-search-placeholder="Search village..." class="addr-select px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                                <option value="">-- Select Village --</option>
                            </select>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Language</label>
                            <select id="language" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                                <option value="">Select Language</option>
                                <option value="English">English</option>
                                <option value="Indonesian" selected>Indonesian</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <!-- SECTION 3: ORGANIZATIONAL DATA -->
                    <div class="space-y-4">
                        <h4 class="text-base font-bold text-gray-900 mb-4 pb-2 border-b-2 border-gray-200">Organizational Data</h4>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Parent Customer</label>
                            <div class="custom-dd relative" id="ddParentCustomer" data-searchable="true" data-fixed="true">
                                <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded text-sm hover:border-gray-400 transition-all text-left">
                                    <span class="custom-dd-label text-gray-400">None (Top-level customer)</span>
                                    <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="parentCustomerId" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50" data-value="">None (Top-level customer)</button>
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 mt-1">Leave empty if this is a top-level customer (e.g., Sinergi).</span>
                        </div>

                        <div class="flex flex-col">
                            <div class="flex items-center justify-between mb-1">
                                <label class="text-xs font-semibold text-gray-600">Customer Group</label>
                                <button type="button" onclick="createGroupInline('parentCustomerGroupId')" class="text-xs font-semibold text-red-700 hover:text-red-900">+ New group</button>
                            </div>
                            <div class="custom-dd relative" id="ddCustomerGroup" data-searchable="true" data-fixed="true">
                                <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-3 py-2 bg-white border border-gray-300 rounded text-sm hover:border-gray-400 transition-all text-left">
                                    <span class="custom-dd-label text-gray-400">None (No group)</span>
                                    <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <input type="hidden" id="parentCustomerGroupId" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:200px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50" data-value="">None (No group)</button>
                                </div>
                            </div>
                            <span class="text-xs text-gray-400 mt-1">Customers in the same group are shown together in Customer Grouping.</span>
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Customer Category</label>
                            <input type="text" id="customerCategory" placeholder="Customer category" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="flex flex-col">
                            <label class="text-xs font-semibold text-gray-600 mb-1">Credit Limit Type</label>
                            <input type="text" id="creditLimitType" placeholder="Credit limit type" class="px-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                        </div>

                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mt-6">
                            <div class="flex gap-3">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-blue-600 flex-shrink-0 mt-0.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                                </svg>
                                <div>
                                    <p class="text-sm font-semibold text-blue-900 mb-1">Additional Fields</p>
                                    <p class="text-xs text-blue-700">More detailed information can be added later in the customer detail page (Basic Data tab)</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Modal Footer -->
        <div class="flex justify-end gap-3 px-6 py-4 border-t border-gray-200 bg-gray-50">
            <button onclick="closeModal()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Cancel</button>
            <button onclick="saveCustomer()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Save
            </button>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Delete -->
<div id="confirmDeleteModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full shadow-2xl">
        <div class="p-6">
            <div class="flex items-center justify-center w-12 h-12 mx-auto mb-4 bg-red-100 rounded-full">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6 text-red-600">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-900 text-center mb-2">Delete Business Partner</h3>
            <p class="text-sm text-gray-600 text-center mb-6">Are you sure you want to delete this business partner? This action cannot be undone.</p>
            <div class="flex gap-3">
                <button onclick="closeConfirmDelete()" class="flex-1 px-4 py-2.5 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
                <button onclick="confirmDelete()" class="flex-1 px-4 py-2.5 bg-red-600 text-white text-sm font-semibold rounded-lg hover:bg-red-700 transition-all">Delete</button>
            </div>
        </div>
    </div>
</div>

{{-- New customer group modal --}}
<div id="newGroupModal" class="hidden fixed inset-0 bg-black/50 z-[60] items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full shadow-2xl">
        <div class="p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-1">New Customer Group</h3>
            <p class="text-sm text-gray-600 mb-4">Enter a name for the new customer group.</p>
            <input type="text" id="newGroupName" placeholder="Customer group name"
                   class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 focus:border-transparent"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();confirmNewGroup();}">
            <div class="flex gap-3 mt-6">
                <button type="button" onclick="closeNewGroupModal()" class="flex-1 px-4 py-2.5 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">Cancel</button>
                <button type="button" onclick="confirmNewGroup()" class="flex-1 px-4 py-2.5 bg-red-800 text-white text-sm font-semibold rounded-lg hover:bg-red-900 transition-all">Create</button>
            </div>
        </div>
    </div>
</div>

{{-- Floating action menu (fixed position to avoid table stacking context) --}}
@if($can('master.customer.action'))
<div id="floatingCustMenu" class="hidden fixed z-[9999] w-40 bg-white border border-gray-200 rounded-lg shadow-xl py-1" onclick="event.stopPropagation()">
    <button onclick="custMenuDelete()" class="w-full flex items-center gap-2 px-3 py-2 text-xs text-red-600 hover:bg-red-50 transition-all">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3.5 h-3.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
        </svg>
        Delete
    </button>
</div>
@endif

@endsection

<style>
    /* Chevron kustom untuk dropdown alamat cascading (Country → … → Village)
       di modal Create Customer. Mirror sections/address.blade.php. */
    .addr-select {
        -webkit-appearance: none; -moz-appearance: none; appearance: none;
        background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%239ca3af' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 0.625rem center; background-size: 1rem;
        padding-right: 2rem;
    }

    /* Hover effect untuk baris tabel yang bisa diklik */
    .customer-row {
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .customer-row:hover {
        background-color: #fef2f2 !important;
        transform: scale(1.002);
    }
    
    /* Mencegah text selection saat double click */
    .customer-row {
        user-select: none;
        -webkit-user-select: none;
        -moz-user-select: none;
        -ms-user-select: none;
    }
</style>

@push('scripts')
<script>
    let customers = [];
    let deleteCustomerId = null;
    let currentPage = 1;
    let paginationMeta = null;
    const PER_PAGE = 200;

    // Toggle password visibility
    function togglePassword(fieldId) {
        const field = document.getElementById(fieldId);
        const icon = document.getElementById('eyeIcon' + fieldId.charAt(0).toUpperCase() + fieldId.slice(1));
        
        if (field.type === 'password') {
            field.type = 'text';
            icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />`;
        } else {
            field.type = 'password';
            icon.innerHTML = `<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />`;
        }
    }

    async function fetchCustomers(filters = {}, page = currentPage) {
        try {
            const params = new URLSearchParams({ ...filters, page, per_page: PER_PAGE });
            const response = await fetch(`/api/customers?${params}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                credentials: 'same-origin'
            });

            const data = await response.json();

            if (data.success) {
                customers = data.data;
                paginationMeta = data.pagination;
                renderTable(customers);
                renderPagination();
            } else {
                console.error('Failed to fetch customers:', data.message);
                showNotification('Failed to fetch customers','error');
            }
        } catch (error) {
            console.error('Error fetching customers:', error);
            showNotification('An error occurred while fetching customers', 'error');
        }
    }

    function renderPagination() {
        const el = document.getElementById('customerPagination');
        const showingEl = document.getElementById('customerShowingText');
        if (!el || !paginationMeta) return;

        const { total, per_page, current_page, last_page, from, to } = paginationMeta;

        // Teks "Showing ..." ada di bawah judul list, sama dengan Employee Management.
        if (showingEl) {
            showingEl.textContent = last_page <= 1
                ? `Showing ${total} business partner${total !== 1 ? 's' : ''}`
                : `Showing ${from}-${to} of ${total} business partners`;
        }

        if (last_page <= 1) {
            el.innerHTML = '';
            return;
        }

        // Build page buttons (max 5 around current)
        const pages = [];
        const delta = 2;
        for (let i = Math.max(1, current_page - delta); i <= Math.min(last_page, current_page + delta); i++) {
            pages.push(i);
        }
        if (pages[0] > 1) {
            pages.unshift('...');
            pages.unshift(1);
        }
        if (pages[pages.length - 1] < last_page) {
            pages.push('...');
            pages.push(last_page);
        }

        const btn = (label, page, disabled = false, active = false) => {
            const base = 'inline-flex items-center justify-center w-8 h-8 text-xs font-medium rounded-lg border transition-all';
            const cls = active
                ? `${base} primary-gradient text-white border-transparent`
                : disabled
                    ? `${base} bg-gray-50 text-gray-300 border-gray-200 cursor-not-allowed`
                    : `${base} bg-white text-gray-600 border-gray-300 hover:bg-gray-50`;
            const click = (!disabled && !active) ? `onclick="goToPage(${page})"` : '';
            return `<button type="button" ${click} class="${cls}" ${disabled ? 'disabled' : ''}>${label}</button>`;
        };

        const pageButtons = pages.map(p =>
            p === '...'
                ? `<span class="text-xs text-gray-400 px-1">…</span>`
                : btn(p, p, false, p === current_page)
        ).join('');

        el.innerHTML = `
            <div class="flex items-center gap-1">
                ${btn('&lsaquo;', current_page - 1, current_page === 1)}
                ${pageButtons}
                ${btn('&rsaquo;', current_page + 1, current_page === last_page)}
            </div>
        `;
    }

    function goToPage(page) {
        currentPage = page;
        fetchCustomers(getCurrentFilters());
    }

    // Fungsi untuk navigasi ke halaman detail saat baris diklik
    function navigateToDetail(customerId, event) {
        // Cek apakah yang diklik adalah tombol action
        if (event.target.closest('.action-buttons')) {
            return; // Jangan navigate jika klik tombol action
        }

        // Simpan filter + halaman aktif: dipulihkan lagi kalau user balik dari halaman detail
        // (lihat DOMContentLoaded handler di bawah). Sama dengan Employee Management.
        saveCustomerFilterState();
        
        // Navigate ke halaman detail
        window.location.href = `/master/customer/${customerId}`;
    }

    function renderTable(data = customers) {
        const tbody = document.getElementById('customerTableBody');
        
        if (data.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="px-4 py-16 text-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-16 h-16 mx-auto mb-4 text-gray-300">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                        </svg>
                        <p class="text-base font-medium text-gray-900 mb-2">No business partners found</p>
                        <small class="text-sm text-gray-500">Click "Create Business Partner" to add a new customer or vendor</small>
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = data.map(cust => {
            const statusInfo = getStatusInfo(cust);
            const typeInfo   = getTypeInfo(cust);
            const parentTag = cust.parent_name
                ? `<span class="block text-xs text-gray-400 mt-0.5">&#8627; ${cust.parent_name}</span>`
                : '';

            return `
            <tr class="customer-row" onclick="navigateToDetail(${cust.id}, event)">
                <td class="px-4 py-3.5 text-sm"><strong class="font-semibold text-gray-900">${cust.email || '-'}</strong></td>
                <td class="px-4 py-3.5 text-sm text-gray-600">${cust.name_1 || '-'}${parentTag}</td>
                <td class="px-4 py-3.5 text-sm">
                    <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full ${typeInfo.class}">
                        ${typeInfo.label}
                    </span>
                </td>
                <td class="px-4 py-3.5 text-sm text-gray-600">${cust.customer_group || '-'}</td>
                <td class="px-4 py-3.5 text-sm text-gray-600">${cust.customer_category || '-'}</td>
                <td class="px-4 py-3.5 text-sm text-gray-600">${cust.industry_sector || '-'}</td>
                <td class="px-4 py-3.5 text-sm">
                    <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full ${statusInfo.class}">
                        ${statusInfo.label}
                    </span>
                </td>
                <td class="px-4 py-3.5 text-sm">
                    ${canCustomerAction ? `<div class="action-buttons" onclick="event.stopPropagation()">
                        <button onclick="openCustMenu(event, ${cust.id})" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-600 hover:bg-gray-100 transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                            </svg>
                        </button>
                    </div>` : ''}
                </td>
            </tr>
        `;
        }).join('');
    }

    // Badge Type (Business Partner): Customer = biru, Vendor = ungu.
    function getTypeInfo(cust) {
        return cust.type === 'Vendor'
            ? { label: 'Vendor',   class: 'bg-purple-100 text-purple-800' }
            : { label: 'Customer', class: 'bg-blue-100 text-blue-800' };
    }

    function getStatusInfo(cust) {
        const status = cust.status?.toLowerCase() || 'active';
        const statusMap = {
            'active': { label: 'Active', class: 'bg-green-100 text-green-800' },
            'blocked': { label: 'Blocked', class: 'bg-yellow-100 text-yellow-800' },
            'deleted': { label: 'Flagged for Deletion', class: 'bg-red-100 text-red-800' }
        };
        return statusMap[status] || statusMap['active'];
    }

    /* ─────────────────────────────────────────────────────────────────────
       CASCADING DROPDOWN WILAYAH (Create Customer modal)
       Country → Region → City → District → Rural/Urban Village.
       Sumber: /api/regions/children (tabel `wilayah`). Nilai yang DISIMPAN
       tetap NAMA (kolom region/city/district/rural_urban_village). Kode wilayah
       dibawa di data-code tiap <option> untuk menautkan ke level di bawahnya.
       Port dari modal Create/Edit Employee (master/employee/index.blade.php).
       ───────────────────────────────────────────────────────────────────── */
    const addrRegionSel   = () => document.getElementById('region');
    const addrCitySel     = () => document.getElementById('city');
    const addrDistrictSel = () => document.getElementById('district');
    const addrVillageSel  = () => document.getElementById('village');

    function addrSelectedCode(sel) {
        const o = sel && sel.options[sel.selectedIndex];
        return o ? (o.dataset.code || '') : '';
    }

    async function addrFetchWilayah(parentCode) {
        try {
            const res = await fetch(`/api/regions/children?parent=${encodeURIComponent(parentCode)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const data = await res.json();
            return data.success ? data.data : [];
        } catch (e) {
            console.error('Error loading wilayah:', e);
            return [];
        }
    }

    // Isi <select> dengan daftar wilayah. selectedName = nama yang ingin dipilih
    // ulang (data lama free-text tetap ditambahkan sbg opsi agar tak hilang).
    // Dispatch 'change' agar select-enhance menyegarkan label tampilannya.
    function addrFillWilayah(sel, items, placeholder, selectedName = '') {
        sel.innerHTML = `<option value="">${placeholder}</option>`;
        let matched = false;
        items.forEach(it => {
            const opt = document.createElement('option');
            opt.value = it.name;
            opt.dataset.code = it.code;
            opt.textContent = it.name;
            if (selectedName && selectedName === it.name) { opt.selected = true; matched = true; }
            sel.appendChild(opt);
        });
        if (selectedName && !matched) {
            const opt = document.createElement('option');
            opt.value = selectedName;
            opt.textContent = selectedName;
            opt.selected = true;
            sel.appendChild(opt);
        }
        sel.dispatchEvent(new Event('change', { bubbles: false }));
    }

    function addrResetWilayah(sel, placeholder) {
        sel.innerHTML = `<option value="">${placeholder}</option>`;
        sel.dispatchEvent(new Event('change', { bubbles: false }));
    }

    let addrRegionsReady = null;
    function addrLoadRegions(selectedName = '') {
        addrRegionsReady = addrFetchWilayah('').then(items => {
            addrFillWilayah(addrRegionSel(), items, '-- Select Region --', selectedName);
        });
        return addrRegionsReady;
    }

    async function addrOnRegionChange() {
        addrResetWilayah(addrCitySel(), '-- Select City --');
        addrResetWilayah(addrDistrictSel(), '-- Select District --');
        addrResetWilayah(addrVillageSel(), '-- Select Village --');
        const code = addrSelectedCode(addrRegionSel());
        if (code) addrFillWilayah(addrCitySel(), await addrFetchWilayah(code), '-- Select City --');
    }
    async function addrOnCityChange() {
        addrResetWilayah(addrDistrictSel(), '-- Select District --');
        addrResetWilayah(addrVillageSel(), '-- Select Village --');
        const code = addrSelectedCode(addrCitySel());
        if (code) addrFillWilayah(addrDistrictSel(), await addrFetchWilayah(code), '-- Select District --');
    }
    async function addrOnDistrictChange() {
        addrResetWilayah(addrVillageSel(), '-- Select Village --');
        const code = addrSelectedCode(addrDistrictSel());
        if (code) addrFillWilayah(addrVillageSel(), await addrFetchWilayah(code), '-- Select Village --');
    }

    // Kosongkan seluruh rantai dropdown ke kondisi awal (mode Create).
    function addrResetLocation() {
        addrLoadRegions();
        addrResetWilayah(addrCitySel(), '-- Select City --');
        addrResetWilayah(addrDistrictSel(), '-- Select District --');
        addrResetWilayah(addrVillageSel(), '-- Select Village --');
    }

    function openCreateModal() {
        document.getElementById('modalTitle').textContent = 'Create Business Partner';
        document.getElementById('customerForm').reset();
        document.getElementById('customerId').value = '';

        // Type default 'Customer' (form.reset() tidak menyentuh hidden input custom-dd)
        if (typeof setCustomDropdownValue === 'function') {
            setCustomDropdownValue('partnerType', 'Customer');
        } else {
            document.getElementById('partnerType').value = 'Customer';
        }

        // Set default values + reset rantai dropdown wilayah (kosong).
        document.getElementById('country').value = 'Indonesia';
        document.getElementById('language').value = 'Indonesian';
        addrResetLocation();

        // Reset parent customer, group & AE dropdowns
        if (typeof setCustomDropdownValue === 'function') {
            setCustomDropdownValue('parentCustomerId', '');
            setCustomDropdownValue('parentCustomerGroupId', '');
            setCustomDropdownValue('ecAccountExecutive', '');
        } else {
            document.getElementById('parentCustomerId').value = '';
            document.getElementById('parentCustomerGroupId').value = '';
            document.getElementById('ecAccountExecutive').value = '';
        }

        // Auto-generate search term when company name changes
        document.getElementById('companyName').addEventListener('input', function() {
            document.getElementById('searchTerm').value = this.value.toUpperCase();
        });

        loadTopLevelCustomers();
        loadCustomerGroups();
        loadSalesEmployees();

        document.getElementById('customerModal').classList.remove('hidden');
        document.getElementById('customerModal').classList.add('flex');
    }

    // Type diganti di modal Create → kosongkan pilihan parent lama & muat ulang
    // kandidat parent sesuai tipe yang baru.
    function onPartnerTypeChange() {
        if (typeof setCustomDropdownValue === 'function') {
            setCustomDropdownValue('parentCustomerId', '');
        } else {
            document.getElementById('parentCustomerId').value = '';
        }
        loadTopLevelCustomers();
    }

    // Parent hanya boleh business partner bertipe SAMA, jadi daftar ini dimuat
    // ulang setiap Type diganti (lihat onPartnerTypeChange).
    async function loadTopLevelCustomers(type) {
        const partnerType = type || document.getElementById('partnerType')?.value || 'Customer';
        try {
            const res = await fetch(`/api/customers/top-level?type=${encodeURIComponent(partnerType)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (!data.success) return;

            const dd = document.getElementById('ddParentCustomer');
            if (!dd) return;
            const panel = dd._ddPanel || dd.querySelector('.custom-dd-panel');
            if (!panel) return;

            // Remove old dynamic items, keep search wrap + empty state
            panel.querySelectorAll('.custom-dd-item').forEach(el => el.remove());

            // Build items: "None" first, then top-level customers
            const none = document.createElement('button');
            none.type = 'button';
            none.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
            none.dataset.value = '';
            none.textContent = 'None (Top-level customer)';

            const insertBefore = panel._ddEmpty || null;
            panel.insertBefore(none, insertBefore);

            data.data.forEach(c => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
                btn.dataset.value = c.id;
                btn.textContent = c.name;
                panel.insertBefore(btn, insertBefore);
            });
        } catch (e) {
            console.error('Failed to load top-level customers', e);
        }
    }

    // Employee ber-role Sales untuk dropdown AE. Value = ECI, sama dengan
    // kolom `ec_account_executive` yang dipakai tab Basic Data di halaman detail.
    async function loadSalesEmployees() {
        try {
            const res = await fetch('/api/customers/sales-employees', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (!data.success) return;

            const dd = document.getElementById('ddAccountExecutive');
            if (!dd) return;
            const panel = dd._ddPanel || dd.querySelector('.custom-dd-panel');
            if (!panel) return;

            panel.querySelectorAll('.custom-dd-item').forEach(el => el.remove());

            const insertBefore = panel._ddEmpty || null;

            const none = document.createElement('button');
            none.type = 'button';
            none.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
            none.dataset.value = '';
            none.textContent = '- Select Employee -';
            panel.insertBefore(none, insertBefore);

            data.data.forEach(emp => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
                btn.dataset.value = emp.eci;
                btn.textContent = `${emp.name} (${emp.eci})`;
                panel.insertBefore(btn, insertBefore);
            });
        } catch (e) {
            console.error('Failed to load sales employees', e);
        }
    }

    async function loadCustomerGroups(selectedId = '') {
        try {
            const res = await fetch('/api/customer-groups?active_only=1', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (!data.success) return;

            const dd = document.getElementById('ddCustomerGroup');
            if (!dd) return;
            const panel = dd._ddPanel || dd.querySelector('.custom-dd-panel');
            if (!panel) return;

            panel.querySelectorAll('.custom-dd-item').forEach(el => el.remove());

            const insertBefore = panel._ddEmpty || null;

            const none = document.createElement('button');
            none.type = 'button';
            none.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
            none.dataset.value = '';
            none.textContent = 'None (No group)';
            panel.insertBefore(none, insertBefore);

            data.data.forEach(g => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'custom-dd-item w-full text-left px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50';
                btn.dataset.value = g.id;
                btn.textContent = g.name + (g.customers_count ? ` (${g.customers_count})` : '');
                panel.insertBefore(btn, insertBefore);
            });

            if (selectedId !== '' && typeof setCustomDropdownValue === 'function') {
                setCustomDropdownValue('parentCustomerGroupId', String(selectedId));
            }
        } catch (e) {
            console.error('Failed to load customer groups', e);
        }
    }

    let _newGroupResolver = null;

    function openNewGroupModal() {
        const modal = document.getElementById('newGroupModal');
        const input = document.getElementById('newGroupName');
        input.value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => input.focus(), 50);
        return new Promise((resolve) => { _newGroupResolver = resolve; });
    }

    function closeNewGroupModal() {
        const modal = document.getElementById('newGroupModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (_newGroupResolver) { _newGroupResolver(null); _newGroupResolver = null; }
    }

    function confirmNewGroup() {
        const name = (document.getElementById('newGroupName').value || '').trim();
        const modal = document.getElementById('newGroupModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (_newGroupResolver) { _newGroupResolver(name); _newGroupResolver = null; }
    }

    async function createGroupInline(hiddenId) {
        const name = (await openNewGroupModal() || '').trim();
        if (!name) return;
        try {
            const res = await fetch('/api/customer-groups', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ name })
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Customer group created.', 'success');
                await loadCustomerGroups(data.data.id);
            } else {
                showNotification(data.message || 'Failed to create group', 'error');
            }
        } catch (e) {
            console.error('Failed to create group', e);
            showNotification('An error occurred while creating group', 'error');
        }
    }

    function closeModal() {
        document.getElementById('customerModal').classList.add('hidden');
        document.getElementById('customerModal').classList.remove('flex');
    }

    async function saveCustomer() {
        const form = document.getElementById('customerForm');

        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const customerData = {
            customer_code: document.getElementById('customerCode').value.toUpperCase(),
            type: document.getElementById('partnerType').value || 'Customer',
            email: document.getElementById('email').value || null,
            domain: document.getElementById('customerDomain').value || null,
            title: document.getElementById('title').value,
            name_1: document.getElementById('companyName').value,
            search_term_1: document.getElementById('searchTerm').value || document.getElementById('companyName').value.toUpperCase(),
            street: document.getElementById('street').value,
            building_name: document.getElementById('buildingName').value,
            full_address: document.getElementById('fullAddress').value,
            postal_code: document.getElementById('postalCode').value,
            country: document.getElementById('country').value,
            region: document.getElementById('region').value,
            city: document.getElementById('city').value,
            district: document.getElementById('district').value,
            rural_urban_village: document.getElementById('village').value,
            language: document.getElementById('language').value,
            customer_group_id: document.getElementById('parentCustomerGroupId').value || null,
            customer_category: document.getElementById('customerCategory').value,
            credit_limit_type: document.getElementById('creditLimitType').value,
            contact_name: document.getElementById('contactName').value,
            contact_phone: document.getElementById('contactPhone').value,
            parent_customer_id: document.getElementById('parentCustomerId').value || null,
            ec_account_executive: document.getElementById('ecAccountExecutive').value || null,
            role: 3 // Default customer role
        };

        try {
            const response = await fetch('/api/customers', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                credentials: 'same-origin',
                body: JSON.stringify(customerData)
            });

            const data = await response.json();
            
            if (data.success) {
                showNotification('Business partner created successfully!', 'success');
                closeModal();
                fetchCustomers();
            } else {
                showNotification('Failed to save business partner: ' + (data.message || 'Unknown error'), 'error');
                if (data.errors) {
                    console.error('Validation errors:', data.errors);
                }
            }
        } catch (error) {
            console.error('Error saving customer:', error);
            showNotification('An error occurred while saving customer', 'error');
        }
    }

    function deleteCustomer(id) {
        deleteCustomerId = id;
        document.getElementById('confirmDeleteModal').classList.remove('hidden');
        document.getElementById('confirmDeleteModal').classList.add('flex');
    }

    function closeConfirmDelete() {
        document.getElementById('confirmDeleteModal').classList.add('hidden');
        document.getElementById('confirmDeleteModal').classList.remove('flex');
        deleteCustomerId = null;
    }

    async function confirmDelete() {
        if (!deleteCustomerId) return;

        try {
            const response = await fetch(`/api/customers/${deleteCustomerId}/delete`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                credentials: 'same-origin'
            });

            const data = await response.json();
            
            if (data.success) {
                showNotification('Business partner deleted successfully!', 'success');
                closeConfirmDelete();
                fetchCustomers();
            } else {
                showNotification('Failed to delete business partner: ' + (data.message || 'Unknown error'), 'error');
            }
        } catch (error) {
            console.error('Error deleting customer:', error);
            showNotification('An error occurred while deleting customer', 'error');
        }
    }

    // Key = nama parameter di /api/customers, value = id hidden input masing-masing filter kolom.
    // Dropdown multi-select mengirim nilai dipisah koma (sama dengan Employee Management).
    const FILTER_INPUTS = {
        status: 'filterStatus',
        email: 'filterEmail',
        name: 'filterName',
        type: 'filterType',
        customer_group: 'filterCustomerGroup',
        customer_category: 'filterCategory',
        industry_sector: 'filterIndustry',
    };
    const MULTI_FILTER_INPUTS = ['filterType', 'filterCustomerGroup', 'filterCategory', 'filterIndustry'];

    function getCurrentFilters() {
        const filters = {};
        Object.entries(FILTER_INPUTS).forEach(([param, id]) => {
            // filterIndustry tidak dirender bila belum ada opsi industry sector sama sekali.
            filters[param] = document.getElementById(id)?.value || '';
        });
        return filters;
    }

    // Export Excel: filter yang dikirim sama dengan getCurrentFilters() milik tabel.
    function exportCustomers() {
        const params = new URLSearchParams();
        Object.entries(getCurrentFilters()).forEach(([key, value]) => {
            if (value) params.set(key, value);
        });
        ExportPicker.open({
            type: 'business_partner',
            title: 'Export Business Partner',
            onConfirm: (cols) => {
                ExportPicker.appendTo(params, cols);
                const qs = params.toString();
                window.location.href = '{{ route("master.customer.export") }}' + (qs ? '?' + qs : '');
            },
        });
    }

    function applyFilters() {
        currentPage = 1;
        fetchCustomers(getCurrentFilters());
    }

    const CUST_FILTER_STORAGE_KEY = 'customerManagementFilters';

    function saveCustomerFilterState() {
        sessionStorage.setItem(CUST_FILTER_STORAGE_KEY, JSON.stringify({
            ...getCurrentFilters(),
            page: currentPage,
        }));
    }

    // ── Column Header Filters: Email & Company Name (keyword, debounced) ───────
    // Pola yang sama dengan ECI / Full Name di Employee Management: tombol di <th>
    // yang membuka panel mengambang berisi satu input keyword.
    const KEYWORD_FILTERS = {
        email: { btn: 'emailFilterBtn', panel: 'emailFilterPanel', input: 'filterEmail', icon: 'emailFilterIcon' },
        name:  { btn: 'nameFilterBtn',  panel: 'nameFilterPanel',  input: 'filterName',  icon: 'nameFilterIcon' },
    };
    const _keywordTimers = {};

    function closeKeywordFilters(exceptKey = null) {
        Object.entries(KEYWORD_FILTERS).forEach(([key, cfg]) => {
            if (key !== exceptKey) document.getElementById(cfg.panel)?.classList.add('hidden');
        });
    }

    function toggleKeywordFilter(key, ev) {
        ev?.stopPropagation();
        const cfg = KEYWORD_FILTERS[key];
        const panel = document.getElementById(cfg.panel);
        const btn = document.getElementById(cfg.btn);
        const open = !panel.classList.contains('hidden');
        closeKeywordFilters(key);
        // Tutup juga dropdown filter kolom yang sedang terbuka (sistem `.custom-dd` terpisah).
        if (typeof _closeAllDropdowns === 'function') _closeAllDropdowns();
        if (open) {
            panel.classList.add('hidden');
            return;
        }
        // Pindah ke body supaya lolos dari stacking context <th> sticky dan klik tetap jalan.
        if (panel.parentElement !== document.body) document.body.appendChild(panel);
        positionPanelUnder(btn, panel);
        panel.classList.remove('hidden');
        document.getElementById(cfg.input)?.focus();
    }

    function onKeywordFilterInput(key) {
        updateKeywordFilterIndicator(key);
        clearTimeout(_keywordTimers[key]);
        _keywordTimers[key] = setTimeout(applyFilters, 400);
    }

    function clearKeywordFilter(key) {
        const input = document.getElementById(KEYWORD_FILTERS[key].input);
        if (input) input.value = '';
        updateKeywordFilterIndicator(key);
        applyFilters();
    }

    function updateKeywordFilterIndicator(key) {
        const cfg = KEYWORD_FILTERS[key];
        const kw = (document.getElementById(cfg.input)?.value || '').trim();
        const icon = document.getElementById(cfg.icon);
        if (icon) {
            icon.classList.toggle('text-red-500', kw !== '');
            icon.classList.toggle('text-gray-300', kw === '');
        }
    }

    // Panel mengambang tepat di bawah tombol header (wrapper tabel punya overflow:auto).
    function positionPanelUnder(btn, panel) {
        const rect = btn.getBoundingClientRect();
        panel.style.position = 'fixed';
        panel.style.top = (rect.bottom + 4) + 'px';
        panel.style.left = rect.left + 'px';
    }

    // Tutup panel keyword saat klik di luar / Escape / tabel di-scroll, dan saat dropdown kolom dibuka.
    document.addEventListener('click', (e) => {
        Object.values(KEYWORD_FILTERS).forEach(cfg => {
            const panel = document.getElementById(cfg.panel);
            const btn = document.getElementById(cfg.btn);
            if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !btn.contains(e.target)) {
                panel.classList.add('hidden');
            }
        });
        if (e.target.closest('.custom-dd-btn')) closeKeywordFilters();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeKeywordFilters();
    });
    document.getElementById('customerTableWrapper')?.addEventListener('scroll', () => closeKeywordFilters());

    // Close modal on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (!document.getElementById('customerModal').classList.contains('hidden')) {
                closeModal();
            }
            if (!document.getElementById('confirmDeleteModal').classList.contains('hidden')) {
                closeConfirmDelete();
            }
        }
    });

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        // Filter + halaman dipulihkan HANYA kalau user datang dari halaman detail BP
        // (tombol back); selain itu mulai bersih. Sama dengan Employee Management.
        const cameFromDetail = /\/master\/customer\/\d+(?:[/?].*)?$/.test(document.referrer);
        let restored = null;
        if (cameFromDetail) {
            try { restored = JSON.parse(sessionStorage.getItem(CUST_FILTER_STORAGE_KEY) || 'null'); } catch (e) { restored = null; }
        } else {
            sessionStorage.removeItem(CUST_FILTER_STORAGE_KEY);
        }

        // Isi hidden input SEBELUM initCustomDropdowns() supaya dropdown multi-select
        // langsung ke-sync label dan centangnya saat init.
        if (restored) {
            Object.entries(FILTER_INPUTS).forEach(([param, id]) => {
                const el = document.getElementById(id);
                if (el && restored[param]) el.value = restored[param];
            });
            if (restored.page) currentPage = restored.page;
        }
        Object.keys(KEYWORD_FILTERS).forEach(updateKeywordFilterIndicator);

        if (typeof initCustomDropdowns === 'function') {
            initCustomDropdowns();
        }

        // Status single-select: label perlu di-set eksplisit (tidak auto-sync saat init).
        if (restored && restored.status && typeof setCustomDropdownValue === 'function') {
            setCustomDropdownValue('filterStatus', restored.status);
        }

        fetchCustomers(getCurrentFilters(), currentPage);
    });

    let _custMenuId = null;

    function openCustMenu(event, id) {
        event.stopPropagation();
        _custMenuId = id;
        const menu = document.getElementById('floatingCustMenu');
        // Menu tidak dirender bila role tidak punya master.customer.action.
        if (!menu) return;
        const btn  = event.currentTarget;
        const rect = btn.getBoundingClientRect();
        menu.classList.remove('hidden');
        const mw = menu.offsetWidth;
        menu.style.top  = (rect.bottom + 4) + 'px';
        menu.style.left = (rect.right - mw) + 'px';
    }

    function closeCustMenu() {
        // Dipanggil pada setiap klik dokumen - elemennya bisa saja tidak ada.
        document.getElementById('floatingCustMenu')?.classList.add('hidden');
    }

    function custMenuDelete() {
        closeCustMenu();
        deleteCustomer(_custMenuId);
    }

    document.addEventListener('click', closeCustMenu);
</script>
{{-- Load custom-dd component (sama dengan Employee Management). filemtime
     cache buster supaya production auto-invalidate begitu file di-update. --}}
@php
    $customDdPath = public_path('js/custom-dropdown.js');
    $customDdVer  = file_exists($customDdPath) ? filemtime($customDdPath) : time();
@endphp
<script src="/js/custom-dropdown.js?v={{ $customDdVer }}"></script>
@endpush