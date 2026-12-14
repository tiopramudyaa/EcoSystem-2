@extends('dashboard')
@section('title', 'Timesheet Review')
@section('page-title', 'Timesheet Review')
@section('page-subtitle', 'See who filled in project timesheets, then review, correct and export')

@section('content')
<style>.tsr-preset:has(:checked) { border-color: #3b82f6; background: #eff6ff; }</style>
<div class="space-y-5" id="tsr" data-url="{{ url('/calendar/timesheet-review') }}">

{{-- ===================== DAFTAR (halaman utama) ===================== --}}
<div id="tsrList" class="space-y-3">
    <div class="bg-white rounded-xl border border-gray-200">
        <div class="flex items-center justify-between flex-wrap gap-2 px-4 py-2.5 border-b border-gray-100">
            <span class="text-xs text-gray-400" aria-live="polite">
                <span id="fCount">Loading...</span>
            </span>
            <div class="flex items-center gap-2 flex-wrap">
                <div id="fChips" class="flex items-center gap-1 flex-wrap"></div>
                <button type="button" id="fReset" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs text-gray-500 border border-gray-200 rounded-lg hover:bg-gray-50"><i class="fas fa-times text-[10px]"></i> Reset Filter</button>
                <label class="text-xs text-gray-400" for="fPer">Rows</label>
                <select id="fPer" class="border border-gray-200 rounded-lg px-2 py-1 text-xs text-gray-600"><option>10</option><option selected>25</option><option>50</option></select>
                <button type="button" id="btnPrev" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-500 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" disabled><i class="fas fa-chevron-left text-[9px]"></i> Prev</button>
                <button type="button" id="btnNext" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-500 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" disabled>Next <i class="fas fa-chevron-right text-[9px]"></i></button>
                @if($canSettings)
                    <button type="button" id="tsrSettingsBtn" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50"><i class="fas fa-sliders-h"></i> Settings</button>
                @endif
            </div>
        </div>
        <div class="overflow-auto" style="max-height: calc(100vh - 290px); min-height: 220px;">
            <table class="w-full text-sm border-collapse" id="listTable" style="min-width:980px">
                <thead class="sticky top-0 z-10 bg-gray-50">
                    <tr>
                        {{-- Employee: panel pencarian + sort --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:190px; position:relative;">
                            <button type="button" id="thEmp" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100">
                                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Employee</span>
                                <i class="fas fa-chevron-down text-[9px] text-gray-500"></i>
                                <i class="fas fa-filter text-[10px] text-gray-300" id="icoEmp"></i>
                                <span class="sortIco text-[10px] text-gray-300 font-bold ml-auto hover:text-red-500" data-sort="name" title="Sort by name">⇅</span>
                            </button>
                            <div id="panelEmp" class="hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:240px;">
                                <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1" for="fQ">Search employee</label>
                                <input type="text" id="fQ" placeholder="ECI or name" autocomplete="off" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                                <div class="flex justify-end gap-2 mt-2"><button type="button" id="fQClear" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button></div>
                            </div>
                        </th>
                        {{-- Project --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:230px;">
                            <div class="custom-dd relative w-full" id="ddProject" data-fixed="true" data-searchable="true" data-onchange="tsrFilterChanged">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Project</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    <i class="fas fa-filter text-[10px] text-gray-300" id="icoProject"></i>
                                    <span class="sortIco text-[10px] text-gray-300 font-bold ml-auto hover:text-red-500" data-sort="project" title="Sort by project">⇅</span>
                                </button>
                                <input type="hidden" id="fProject" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:300px;min-width:280px;" id="ddProjectPanel">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All projects</button>
                                </div>
                            </div>
                        </th>
                        {{-- Period --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:120px;">
                            <div class="custom-dd relative w-full" id="ddPeriod" data-fixed="true" data-onchange="tsrFilterChanged">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Period</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    <i class="fas fa-filter text-[10px] text-gray-300" id="icoPeriod"></i>
                                    <span class="sortIco text-[10px] text-gray-300 font-bold ml-auto hover:text-red-500" data-sort="period" title="Sort by period">⇅</span>
                                </button>
                                <input type="hidden" id="fPeriod" value="all">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:300px;min-width:170px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="all">All periods</button>
                                    @foreach($periods as $p)
                                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="{{ $p['year'] }}-{{ sprintf('%02d', $p['month']) }}">{{ $p['label'] }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </th>
                        <th class="p-0 text-right border-b border-gray-200 bg-gray-50" style="min-width:70px;"><button type="button" class="sortIco w-full text-right px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100" data-sort="days">Days <span class="text-[10px] text-gray-300">⇅</span></button></th>
                        <th class="p-0 text-right border-b border-gray-200 bg-gray-50" style="min-width:70px;"><button type="button" class="sortIco w-full text-right px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100" data-sort="hours">Hours <span class="text-[10px] text-gray-300">⇅</span></button></th>
                        {{-- Status --}}
                        <th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:230px;">
                            <div class="custom-dd relative w-full" id="ddStatus" data-fixed="true" data-onchange="tsrFilterChanged">
                                <button type="button" class="custom-dd-btn w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100">
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Status of entries</span>
                                    <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-500 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                    <i class="fas fa-filter text-[10px] text-gray-300" id="icoStatus"></i>
                                </button>
                                <input type="hidden" id="fStatus" value="">
                                <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:170px;">
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="draft">Draft</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="submitted">Submitted</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="approved">Approved</button>
                                    <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="rejected">Rejected</button>
                                </div>
                            </div>
                        </th>
                        <th class="p-0 text-left border-b border-gray-200 bg-gray-50" style="min-width:140px;"><button type="button" class="sortIco w-full text-left px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100" data-sort="updated">Last updated <span class="text-[10px] text-gray-300">⇅</span></button></th>
                        <th class="border-b border-gray-200 bg-gray-50" style="min-width:90px;"><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="8" class="py-10 text-center text-gray-500">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
{{-- ===================== DETAIL REVIEW ===================== --}}
<div id="tsrBody" class="hidden space-y-5">
    <div class="bg-white rounded-xl border border-gray-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <button type="button" id="tsrBack" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm font-medium text-gray-700"><i class="fas fa-arrow-left mr-1"></i>Back to list</button>
            <div class="min-w-0">
                <div class="font-bold text-gray-900 truncate" id="dTitle"></div>
                <div class="text-xs text-gray-500 truncate" id="dSub"></div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <label class="text-xs font-semibold text-gray-600" for="dPeriod">Period</label>
            <select id="dPeriod" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                @foreach($periods as $p)
                    <option value="{{ $p['year'] }}-{{ $p['month'] }}">{{ $p['label'] }}</option>
                @endforeach
            </select>
            @if($canExport)
                <button type="button" id="tsrXlsx" class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-sm font-medium"><i class="fas fa-file-excel mr-1"></i>Excel</button>
                <button type="button" id="tsrPdf" class="px-3 py-1.5 rounded-lg bg-red-600 text-white text-sm font-medium"><i class="fas fa-file-pdf mr-1"></i>PDF</button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap gap-2 items-center text-sm" id="tsrMeta"></div>

    <div class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <h2 class="text-sm font-bold text-gray-800 mb-3">Preview (same content as the export, one A4 page)</h2>
        <div id="tsrPreview" style="min-width:820px;max-width:980px;margin:0 auto"></div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold text-gray-800">Entries</h2>
            @if($canCreate)<button type="button" id="tsrAdd" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium"><i class="fas fa-plus mr-1"></i>Add entry</button>@endif
        </div>
        <div id="tsrBulkBar" class="hidden sticky top-0 z-20 mb-3 flex items-center justify-between gap-3 flex-wrap rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
            <span class="text-sm text-amber-900"><i class="fas fa-pen mr-1"></i><b id="tsrBulkCount">0</b> <span id="tsrBulkWord">unsaved changes</span>. Save them together, or use Save on a single row.</span>
            <span class="flex gap-2">
                <button type="button" id="tsrDiscardAll" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700">Discard all</button>
                <button type="button" id="tsrSaveAll" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold">Save all changes</button>
            </span>
        </div>
        <p class="text-xs text-gray-500 mb-3">Text longer than the limit (Activity <span id="limAct"></span>, Location <span id="limLoc"></span> characters) is printed in smaller letters so it still fits on one page. Shorten it here to keep the form easy to read.</p>
        <table class="w-full text-sm" id="tsrEntries">
            <thead><tr class="text-left text-xs text-gray-600 border-b">
                <th class="py-2 pr-2">Date</th><th class="pr-2">From</th><th class="pr-2">To</th><th class="pr-2">Hours</th><th class="pr-2">Presence</th><th class="pr-2">Location</th><th class="pr-2">Activity Description</th><th class="pr-2">Status</th><th></th>
            </tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
</div>

<div id="tsrToast" class="hidden fixed bottom-6 right-6 z-[70] px-4 py-2.5 rounded-lg bg-gray-900 text-white text-sm shadow-lg max-w-md" role="status" aria-live="polite"></div>

{{-- Konfirmasi umum (hapus, export, tinggalkan perubahan) --}}
<div id="tsrConfirmModal" class="hidden fixed inset-0 z-[65] bg-black/40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="tsrConfirmTitle">
    <div class="bg-white rounded-xl p-5 w-full max-w-md space-y-3">
        <h3 class="font-bold text-gray-900" id="tsrConfirmTitle"></h3>
        <div class="text-sm text-gray-700" id="tsrConfirmBody"></div>
        <div class="flex justify-end gap-2">
            <button type="button" id="tsrConfirmNo" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="tsrConfirmYes" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Confirm</button>
        </div>
    </div>
</div>

{{-- Alasan koreksi --}}
<div id="tsrReasonModal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl p-5 w-full max-w-md space-y-3">
        <h3 class="font-bold text-gray-900" id="tsrReasonTitle">Reason for correction</h3>
        <div id="tsrDiff" class="hidden rounded-lg bg-gray-50 border border-gray-200 p-2 text-xs text-gray-700 space-y-0.5"></div>
        <div class="flex flex-wrap gap-1" id="tsrPresets" aria-label="Quick reasons">
            <button type="button" class="preset px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">Typo</button>
            <button type="button" class="preset px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">Wrong time</button>
            <button type="button" class="preset px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">Missing entry</button>
            <button type="button" class="preset px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">Duplicate entry</button>
            <button type="button" class="preset px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">Requested by employee</button>
        </div>
        <textarea id="tsrReason" rows="3" maxlength="500" class="w-full border border-gray-300 rounded-lg p-2 text-sm" placeholder="Why is this data corrected? (at least 3 characters)"></textarea>
        <div id="tsrModeWrap" class="hidden">
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="tsrMode">This entry is already approved</label>
            <select id="tsrMode" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="reapprove">Send for approval again (status becomes Submitted)</option>
                <option value="keep">Keep it Approved</option>
            </select>
        </div>
        <p id="tsrReasonErr" class="text-xs text-red-600 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="tsrReasonCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="tsrReasonOk" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Confirm</button>
        </div>
    </div>
</div>

@if($canSettings)
<div id="tsrSettingsModal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl p-5 w-full max-w-lg max-h-[90vh] overflow-y-auto space-y-3">
        <h3 class="font-bold text-gray-900">Timesheet Review settings</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="border border-gray-200 rounded-lg p-3 space-y-2">
                <p class="text-sm font-bold text-gray-900">Activity Detail</p>
                <fieldset class="space-y-1">
                    <legend class="text-xs font-semibold text-gray-600 mb-1">Quick choice</legend>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetAct" value="one:60" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>One line: 60 characters</b><br><span class="text-[11px] text-gray-500">Short and neat, normal letters.</span></span>
                    </label>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetAct" value="two:130" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>Two lines: 130 characters</b><br><span class="text-[11px] text-gray-500">Room for a longer sentence.</span></span>
                    </label>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetAct" value="auto:130" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>Show everything: 130 characters</b><br><span class="text-[11px] text-gray-500">Default. Lines and letters adjust.</span></span>
                    </label>
                </fieldset>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1" for="setLayAct">Layout on the export</label>
                    <select id="setLayAct" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="auto">Show everything (default)</option>
                        <option value="one">One line</option>
                        <option value="two">Up to two lines</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1" for="setAct">Or type your own limit (20 to 130)</label>
                    <input id="setAct" type="number" min="20" max="130" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setEnfAct" type="checkbox" class="mt-0.5"><span>Apply the limit when employees fill in a timesheet</span></label>
            </div>
            <div class="border border-gray-200 rounded-lg p-3 space-y-2">
                <p class="text-sm font-bold text-gray-900">Location</p>
                <fieldset class="space-y-1">
                    <legend class="text-xs font-semibold text-gray-600 mb-1">Quick choice</legend>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetLoc" value="one:28" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>One line: 28 characters</b><br><span class="text-[11px] text-gray-500">Longest place name on one line.</span></span>
                    </label>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetLoc" value="one:20" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>One line: 20 characters</b><br><span class="text-[11px] text-gray-500">Short names, larger letters.</span></span>
                    </label>
                    <label class="flex items-start gap-2 border border-gray-200 rounded-lg px-2 py-1.5 cursor-pointer tsr-preset">
                        <input type="radio" name="presetLoc" value="auto:28" class="mt-0.5">
                        <span class="text-xs text-gray-800"><b>Show everything: 28 characters</b><br><span class="text-[11px] text-gray-500">Default. Lines and letters adjust.</span></span>
                    </label>
                </fieldset>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1" for="setLayLoc">Layout on the export</label>
                    <select id="setLayLoc" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="auto">Show everything (default)</option>
                        <option value="one">One line</option>
                        <option value="two">Up to two lines</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1" for="setLoc">Or type your own limit (8 to 28)</label>
                    <input id="setLoc" type="number" min="8" max="28" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setEnfLoc" type="checkbox" class="mt-0.5"><span>Apply the limit when employees fill in a timesheet</span></label>
            </div>
        </div>
        <p class="text-[11px] text-gray-500">The limit always applies to corrections made in Timesheet Review. With <b>One line</b>, about 70 characters of Activity Detail fit at normal size and about 95 in the smallest letters; longer text ends with "...".</p>
        <div class="flex items-start gap-2">
            <input id="setClosed" type="checkbox" class="mt-1">
            <label for="setClosed" class="text-sm text-gray-800"><b>Allow corrections in closed periods</b><br><span class="text-[11px] text-gray-500">When off, entries can only be added, changed or deleted while RPMO has the period open for projects.</span></label>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setMode">Editing an approved entry</label>
            <select id="setMode" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="reapprove">Send for approval again (default)</option>
                <option value="keep">Keep it Approved</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setFbSearch">Fallback approver</label>
            <p class="text-[11px] text-gray-500 mb-1">Approved By on the form uses the project's Project Manager, then Co Project Manager, then Lead. This person is used only when the project has none of them.</p>
            <input id="setFbSearch" type="text" list="setFbList" placeholder="Type ECI or name" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" value="{{ $fallbackName }}" autocomplete="off">
            <datalist id="setFbList"></datalist>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setFbTitle">Fallback approver role</label>
            <p class="text-[11px] text-gray-500 mb-1">Printed under the name in Approved By. Search a position or type your own. Empty uses Project Lead.</p>
            <input id="setFbTitle" type="text" list="setRoleList" maxlength="40" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" autocomplete="off">
            <datalist id="setRoleList"><option value="Project Lead"></option>@foreach($roleOptions as $role)<option value="{{ $role }}"></option>@endforeach</datalist>
        </div>
        <p id="setErr" class="text-xs text-red-600 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="setCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="setSave" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Save settings</button>
        </div>
    </div>
</div>
@endif

<script src="/js/custom-dropdown.js?v={{ filemtime(public_path('js/custom-dropdown.js')) }}"></script>
<script>
(function () {
    const root = document.getElementById('tsr');
    const base = root.dataset.url;
    const CAN_EDIT = @json($canEdit);
    const CAN_CREATE = @json($canCreate);
    const CAN_DELETE = @json($canDelete);
    let SETTINGS = @json($settings);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let fbId = SETTINGS.approver_fallback_employee_id || null;
    let fbMap = {};
    let state = null;
    let current = null;
    let page = 1;

    async function get(path, params) {
        const q = params ? '?' + new URLSearchParams(params) : '';
        const r = await fetch(base + path + q, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        return r.json();
    }
    async function post(path, body) {
        const r = await fetch(base + path, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { const er = new Error(j.message || Object.values(j.errors || {}).flat()[0] || 'Request failed (' + r.status + ')'); er.row = j.row; throw er; }
        return j;
    }

    /* ===================== DAFTAR ===================== */
    let timer, lastMeta = null;
    let sortKey = '', sortDir = 'asc';
    const chip = (n, label, cls) => n ? `<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${cls}">${n} ${label}</span>` : '';
    const COLS = 8;

    async function loadList() {
        $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-gray-500">Loading...</td></tr>`;
        const p = {page, per_page: $('fPer').value, period: $('fPeriod').value};
        if ($('fQ').value.trim()) p.q = $('fQ').value.trim();
        if ($('fProject').value) p.project_id = $('fProject').value;
        if ($('fStatus').value) p.status = $('fStatus').value;
        if (sortKey) { p.sort = sortKey; p.dir = sortDir; }
        let j;
        try { j = await get('/summary', p); } catch (e) { j = {success: false}; }
        if (!j.success) { $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-red-600">Could not load the list. Try again.</td></tr>`; return; }
        const m = lastMeta = j.meta;
        $('fCount').innerHTML = m.total ? `Showing <b class="text-gray-600">${m.from}-${m.to}</b> of <b class="text-gray-700">${m.total}</b> timesheets` : 'No timesheets';
        $('btnPrev').disabled = m.page <= 1;
        $('btnNext').disabled = m.page >= m.last_page;
        if (!j.data.length) {
            $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-gray-500">No project timesheets match these filters. Use Reset Filter to see everything.</td></tr>`;
        } else {
            $('listBody').innerHTML = j.data.map((r, i) => `
              <tr class="border-b hover:bg-blue-50 cursor-pointer" data-i="${i}" tabindex="0">
                <td class="py-2.5 px-3"><div class="font-medium text-gray-900">${esc(r.name)}</div><div class="text-xs text-gray-500">${esc(r.eci)}</div></td>
                <td class="px-3" style="max-width:320px"><div class="truncate" title="${esc(r.project)}">${esc(r.project)}</div></td>
                <td class="px-3 whitespace-nowrap">${esc(r.period_label)}</td>
                <td class="px-3 text-right tabular-nums">${r.days}</td>
                <td class="px-3 text-right tabular-nums">${r.hours}</td>
                <td class="px-3 space-x-1 whitespace-nowrap">${chip(r.submitted, 'submitted', 'bg-amber-100 text-amber-800')}${chip(r.approved, 'approved', 'bg-green-100 text-green-800')}${chip(r.draft, 'draft', 'bg-gray-100 text-gray-700')}${chip(r.rejected, 'rejected', 'bg-red-100 text-red-700')}</td>
                <td class="px-3 text-xs text-gray-500 whitespace-nowrap">${esc(r.last_updated)}</td>
                <td class="px-3 text-right"><button type="button" class="px-3 py-1 rounded-lg bg-blue-600 text-white text-xs font-medium">Review</button></td>
              </tr>`).join('');
            $('listBody').querySelectorAll('tr[data-i]').forEach(tr => {
                const open = () => openDetail(j.data[+tr.dataset.i]);
                tr.addEventListener('click', open);
                tr.addEventListener('keydown', ev => { if (ev.code === 'Enter') open(); });
            });
        }
        paintFilters();
    }

    // Penanda filter aktif: ikon corong merah di header dan chip ringkas di toolbar.
    function paintFilters() {
        const act = {
            Emp: $('fQ').value.trim(),
            Project: $('fProject').value,
            Period: $('fPeriod').value !== 'all' ? $('fPeriod').value : '',
            Status: $('fStatus').value,
        };
        Object.entries(act).forEach(([k, v]) => { const el = $('ico' + k); if (el) el.className = 'fas fa-filter text-[10px] ' + (v ? 'text-red-600' : 'text-gray-300'); });
        const label = {Emp: () => 'Employee: ' + act.Emp, Project: () => 'Project: ' + ($('ddProjectPanel').querySelector(`[data-value="${CSS.escape(act.Project)}"]`)?.textContent.trim() || ''),
            Period: () => 'Period: ' + ($('ddPeriod').querySelector(`[data-value="${CSS.escape(act.Period)}"]`)?.textContent.trim() || act.Period), Status: () => 'Status: ' + act.Status};
        $('fChips').innerHTML = Object.keys(act).filter(k => act[k]).map(k => `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-50 text-red-700 text-[11px] max-w-[220px]"><span class="truncate">${esc(label[k]())}</span><button type="button" data-clear="${k}" aria-label="Remove filter" class="hover:text-red-900">&times;</button></span>`).join('');
        $('fChips').querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => clearOne(b.dataset.clear)));
        document.querySelectorAll('.sortIco').forEach(el => {
            const on = sortKey && el.dataset.sort === sortKey;
            const arrow = on ? (sortDir === 'asc' ? '↑' : '↓') : '⇅';
            const t = el.tagName === 'SPAN' ? el : (el.querySelector('span') || el);
            t.textContent = arrow;
            t.classList.toggle('text-red-600', !!on);
        });
    }
    function clearOne(k) {
        if (k === 'Emp') $('fQ').value = '';
        if (k === 'Project') setCustomDropdownValue('fProject', '');
        if (k === 'Period') setCustomDropdownValue('fPeriod', 'all');
        if (k === 'Status') setCustomDropdownValue('fStatus', '');
        refilter();
    }

    const refilter = () => { page = 1; loadList(); };
    window.tsrFilterChanged = refilter;  // dipanggil custom-dd setelah memilih opsi
    $('fQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refilter, 300); });
    $('fQ').addEventListener('keydown', ev => { if (ev.code === 'Enter') { clearTimeout(timer); refilter(); $('panelEmp').classList.add('hidden'); } if (ev.code === 'Escape') $('panelEmp').classList.add('hidden'); });
    $('fQClear').addEventListener('click', () => { $('fQ').value = ''; refilter(); });
    $('thEmp').addEventListener('click', (ev) => {
        if (ev.target.closest('.sortIco')) return;
        ev.stopPropagation();
        if (typeof _closeAllDropdowns === 'function') _closeAllDropdowns();
        const pn = $('panelEmp'), was = pn.classList.contains('hidden');
        pn.classList.toggle('hidden', !was);
        if (was) setTimeout(() => $('fQ').focus(), 30);
    });
    $('panelEmp').addEventListener('click', ev => ev.stopPropagation());
    document.addEventListener('click', () => $('panelEmp').classList.add('hidden'));
    $('fPer').addEventListener('change', refilter);
    $('btnPrev').addEventListener('click', () => { if (page > 1) { page--; loadList(); } });
    $('btnNext').addEventListener('click', () => { if (lastMeta && page < lastMeta.last_page) { page++; loadList(); } });
    $('fReset').addEventListener('click', () => {
        $('fQ').value = ''; sortKey = ''; sortDir = 'asc';
        setCustomDropdownValue('fProject', ''); setCustomDropdownValue('fPeriod', 'all'); setCustomDropdownValue('fStatus', '');
        refilter();
    });
    // Sort: klik pertama naik, kedua turun, ketiga kembali ke urutan bawaan.
    document.querySelectorAll('.sortIco').forEach(el => el.addEventListener('click', (ev) => {
        ev.stopPropagation();
        const k = el.dataset.sort;
        if (sortKey !== k) { sortKey = k; sortDir = 'asc'; } else if (sortDir === 'asc') { sortDir = 'desc'; } else { sortKey = ''; sortDir = 'asc'; }
        refilter();
    }));

    async function loadProjects() {
        const j = await get('/projects');
        $('ddProjectPanel').insertAdjacentHTML('beforeend', (j.data || []).map(p =>
            `<button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="${p.id}">${esc((p.id_delivery_list ? p.id_delivery_list + ' & ' : '') + p.name)}${p.is_closed ? ' (closed)' : ''}</button>`).join(''));
        if (typeof initCustomDropdowns === 'function') initCustomDropdowns();
    }
    /* ===================== DETAIL ===================== */
    const scope = () => ({employee_id: current.employee_id, project_id: current.project_id, year: current.year, month: current.month});

    // Detail dicatat di riwayat browser supaya tombol Back kembali ke daftar, bukan pindah halaman.
    function openDetail(r, push = true) {
        if (push) history.pushState({tsr: r}, '');
        current = {employee_id: r.employee_id, project_id: r.project_id, year: r.year, month: r.month};
        $('dTitle').textContent = r.name + ' (' + r.eci + ')';
        $('dSub').textContent = r.project;
        $('dPeriod').value = r.year + '-' + r.month;
        $('tsrList').classList.add('hidden');
        $('tsrBody').classList.remove('hidden');
        window.scrollTo({top: 0});
        loadDetail();
    }
    function closeDetail() {
        $('tsrBody').classList.add('hidden');
        $('tsrList').classList.remove('hidden');
        loadList();
    }
    async function loadDetail() {
        const j = await get('/data', scope());
        if (!j.success) { alert(j.message || 'Could not load data.'); return; }
        state = j;
        SETTINGS = j.settings;
        render();
        updateBulkBar();
    }

    const SRC = {project_manager: 'Project Manager', co_project_manager: 'Co Project Manager', lead: 'Project Lead', fallback: 'fallback approver'};
    function render() {
        const f = state.form, h = f.header;
        $('limAct').textContent = f.limits.activity;
        $('limLoc').textContent = f.limits.location;
        const stat = f.statuses.length ? f.statuses.map(x => `<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700 text-xs">${esc(x)}</span>`).join(' ') : '<span class="text-xs text-gray-500">No entries in this period</span>';
        const ap = f.approver ? `Approved By: <b>${esc(f.approver.name)}</b> <span class="text-xs text-gray-500">(${SRC[f.approver.source] || ''})</span>` : '<span class="text-amber-700">No approver found. Set a fallback approver in Settings.</span>';
        $('tsrMeta').innerHTML = `<span>${f.total_days} days, ${f.total_hours} hours</span><span class="text-gray-300">|</span>${stat}<span class="text-gray-300">|</span><span>${ap}</span><span class="text-gray-300">|</span>${['prepared', 'approved'].map(k => `<span class="text-xs ${f.signatures[k].signed ? 'text-green-700' : 'text-amber-700'}">${k === 'prepared' ? 'Prepared' : 'Approved'} signature: ${f.signatures[k].signed ? 'signed' : esc(f.signatures[k].reason_text)}</span>`).join(' ')}`;

        // Pratinjau: proporsi kolom sama dengan export (194 mm), lebar tetap lewat colgroup.
        const cell = 'border:1px solid #8a96ad;padding:3px 8px;';
        const lbl = 'font-size:10px;color:#555;display:block;line-height:1.3';
        const val = 'font-size:14px;display:block;line-height:1.5;min-height:21px';
        const cg = '<colgroup><col style="width:8.2%"><col style="width:5.7%"><col style="width:5.7%"><col style="width:5.7%"><col style="width:8.8%"><col style="width:19.6%"><col style="width:46.3%"></colgroup>';
        const box = (span, l, v, extra = '') => `<td colspan="${span}" style="${cell}"><span style="${lbl}">${l}</span><span style="${val}${extra}">${esc(v)}</span></td>`;
        let t = `<div style="display:flex;align-items:stretch;margin-bottom:10px;font-family:Arial,Helvetica,sans-serif">
            <div style="display:flex;align-items:center;justify-content:center;background:#ececec;padding:8px 16px;width:25.3%"><img src="/images/eclectic_logo_kop.png" alt="Eclectic Consulting" style="width:72%;max-width:200px"></div>
            <div style="display:flex;align-items:center;flex:1;background:#ececec;padding:0 14px;font-size:24px;font-weight:700">Timesheet Project - Internal EC</div></div>
          <table style="border-collapse:collapse;width:100%;table-layout:fixed;font-family:Arial,Helvetica,sans-serif;font-size:12px">${cg}
          <tr><td colspan="6" style="${cell}background:#c3d3fb;font-weight:700;text-align:center;font-size:13px">PERSONAL DATA</td><td style="${cell}background:#c3d3fb;font-weight:700;text-align:center;font-size:13px">PROJECT DATA</td></tr>
          <tr>${box(4, 'ECLECTIC ID', h.eci)}${box(2, 'PERSONAL NAME', h.name)}${box(1, 'PROJECT ID &amp; DESCRIPTION', h.project, ';text-wrap:balance')}</tr>
          <tr>${box(4, 'SAP MODULE', h.module)}${box(2, 'SAP PROJECT ROLE', h.role)}${box(1, 'CUSTOMER', h.customer)}</tr>
          <tr>${box(4, 'TIMESHEET PERIOD', h.period)}${box(2, 'IO NUMBER', h.io)}${box(1, 'SAP PROJECT MANAGER / COORDINATOR', h.pm)}</tr>
          <tr><td colspan="7" style="height:10px;border:0"></td></tr>
          <tr style="background:#c3d3fb;font-weight:700;text-align:center"><td rowspan="2" style="${cell}">Date</td><td colspan="3" style="${cell}">Time</td><td colspan="2" style="${cell}">Work Presence</td><td rowspan="2" style="${cell}">Activity Description<br><span style="font-weight:600;font-size:11px">(Define Activity / RICEF ID / Deliverable)</span></td></tr>
          <tr style="background:#c3d3fb;font-weight:700;text-align:center"><td style="${cell}">From</td><td style="${cell}">To</td><td style="${cell}">Total</td><td style="${cell}">Onsite/<br>Remote</td><td style="${cell}">Location</td></tr>`;
        f.rows.forEach(r => {
            const bg = r.off ? 'background:#f7dede;' : '';
            const warnA = r.over_activity ? 'outline:2px solid #d97706;outline-offset:-2px;' : '';
            const warnL = r.over_location ? 'outline:2px solid #d97706;outline-offset:-2px;' : '';
            const c = cell;
            const one = k => f.layout?.[k] === 'one' ? 'white-space:nowrap;overflow:hidden;text-overflow:ellipsis;' : '';
            t += `<tr style="${bg}"><td style="${c}${r.off ? 'color:#9b1c4a;' : ''}">${r.label}</td><td style="${c}text-align:center">${r.from}</td><td style="${c}text-align:center">${r.to}</td><td style="${c}text-align:center">${r.total}</td><td style="${c}text-align:center">${esc(r.presence)}</td><td style="${c}${one('location')}${warnL}">${esc(r.location)}</td><td style="${cell}${warnA}"><div style="line-height:1.3;${one('activity')}">${esc(r.activity)}</div></td></tr>`;
        });
        t += `<tr style="font-weight:700"><td colspan="4" style="${cell}">Total Days &amp; Hours</td><td colspan="3" style="${cell}">${f.total_days} Days / ${f.total_hours} Hours</td></tr></table>
          <div style="display:flex;justify-content:space-between;margin-top:18px;font-size:13px"><div>Prepared By<br><br><br><b><u>${esc(f.prepared_by)}</u></b><br><span style="font-size:12px">${esc(f.prepared_title)}</span></div><div style="min-width:46%">Approved By<br><br><br><b><u>${esc(f.approved_by)}</u></b><br><span style="font-size:12px">${esc(f.approved_title)}</span></div></div>`;
        const mark = ['DATA', 'CONFIDENTIAL', 'TIMESHEET', 'From', 'ECLECTIC', 'CONSULTING'].map(w => `<div>${w}</div>`).join('');
        $('tsrPreview').innerHTML = `<div style="position:relative">${t}<div aria-hidden="true" style="position:absolute;inset:0;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:3vw;font-family:Arial,Helvetica,sans-serif;font-size:clamp(28px,6vw,92px);line-height:1;color:#000;opacity:.07;pointer-events:none;overflow:hidden">${mark}</div></div>`;

        const tb = $('tsrEntries').querySelector('tbody');
        tb.innerHTML = '';
        state.entries.forEach(e => tb.appendChild(entryRow(e)));
        if (!state.entries.length) tb.innerHTML = '<tr><td colspan="8" class="py-4 text-center text-gray-500 text-sm">No entries yet.</td></tr>';
    }

    function counter(input, limit, out) {
        const upd = () => { out.textContent = input.value.length + '/' + limit; out.className = 'text-[10px] ' + (input.value.length > limit ? 'text-amber-600 font-semibold' : 'text-gray-400'); };
        input.addEventListener('input', upd); upd();
    }

    const FIELDS = ['date', 'start_time', 'end_time', 'presence', 'location', 'description'];
    const FIELD_LABEL = {date: 'Date', start_time: 'From', end_time: 'To', presence: 'Presence', location: 'Location', description: 'Activity'};
    const STATUS_CLS = {approved: 'bg-green-100 text-green-800', submitted: 'bg-amber-100 text-amber-800', draft: 'bg-gray-100 text-gray-700', rejected: 'bg-red-100 text-red-700', new: 'bg-blue-100 text-blue-800'};
    const rowVal = (tr, k) => tr.querySelector(`[data-k=${k}]`).value;
    const rowDirty = (tr) => !tr.dataset.id || FIELDS.some(k => rowVal(tr, k) !== (tr._orig[k] ?? ''));
    const entryRows = () => [...$('tsrEntries').querySelectorAll('tbody tr')].filter(tr => tr._orig);
    const dirtyRows = () => entryRows().filter(rowDirty);
    const anyDirty = () => entryRows().some(tr => tr.dataset.id && rowDirty(tr));
    const mins = (a, b) => { if (!a || !b) return null; const [h1, m1] = a.split(':').map(Number), [h2, m2] = b.split(':').map(Number); const d = (h2 * 60 + m2) - (h1 * 60 + m1); return d > 0 ? d : null; };

    // Notifikasi singkat: hijau untuk berhasil, merah untuk gagal.
    function toast(msg, type) {
        const t = $('tsrToast');
        t.textContent = msg;
        t.className = 'fixed bottom-6 right-6 z-[70] px-4 py-2.5 rounded-lg text-white text-sm shadow-lg max-w-md ' + (type === 'error' ? 'bg-red-700' : 'bg-green-700');
        clearTimeout(toast.h);
        toast.h = setTimeout(() => t.classList.add('hidden'), type === 'error' ? 6000 : 3500);
    }
    // Dialog konfirmasi (pengganti window.confirm): mengembalikan Promise<boolean>.
    function askConfirm({title, html, okText = 'Confirm', danger = false}) {
        return new Promise(resolve => {
            const m = $('tsrConfirmModal'), yes = $('tsrConfirmYes'), no = $('tsrConfirmNo');
            $('tsrConfirmTitle').textContent = title;
            $('tsrConfirmBody').innerHTML = html;
            yes.textContent = okText;
            yes.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (danger ? 'bg-red-600' : 'bg-blue-600');
            m.classList.remove('hidden');
            yes.focus();
            const done = (v) => { m.classList.add('hidden'); yes.removeEventListener('click', onYes); no.removeEventListener('click', onNo); document.removeEventListener('keydown', onKey); resolve(v); };
            const onYes = () => done(true), onNo = () => done(false);
            const onKey = (ev) => { if (ev.code === 'Escape') done(false); };
            yes.addEventListener('click', onYes); no.addEventListener('click', onNo); document.addEventListener('keydown', onKey);
        });
    }

    function updateBulkBar() {
        const n = dirtyRows().length;
        $('tsrBulkBar').classList.toggle('hidden', n === 0 || !(CAN_EDIT || CAN_CREATE));
        $('tsrBulkCount').textContent = n;
        $('tsrBulkWord').textContent = n === 1 ? 'unsaved change' : 'unsaved changes';
    }

    // Titik GPS perangkat: alamat (atau koordinat) yang membuka Google Maps, plus jarak dari lokasi project.
    function gpsHtml(e) {
        if (e.gps_latitude == null || e.gps_longitude == null) return '';
        const lat = Number(e.gps_latitude), lng = Number(e.gps_longitude);
        const text = e.gps_address || `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
        const acc = e.gps_accuracy != null ? ` (±${Math.round(e.gps_accuracy)} m)` : '';
        let dist = '';
        if (e.project_latitude != null && e.project_longitude != null) {
            const rad = d => d * Math.PI / 180, pLat = Number(e.project_latitude), pLng = Number(e.project_longitude);
            const a = Math.sin(rad(pLat - lat) / 2) ** 2 + Math.cos(rad(lat)) * Math.cos(rad(pLat)) * Math.sin(rad(pLng - lng) / 2) ** 2;
            const m = 12742000 * Math.asin(Math.sqrt(a));
            dist = `<div class="text-[11px] text-gray-500">${m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(1) + ' km'} from project location</div>`;
        }
        return `<a href="https://www.google.com/maps?q=${lat},${lng}" target="_blank" rel="noopener noreferrer" class="mt-1 flex items-start gap-1 text-xs text-blue-600 hover:underline" style="max-width:220px" title="${esc(text + acc)}"><i class="fas fa-map-marker-alt mt-0.5"></i><span>${esc(text)}</span></a>${dist}`;
    }

    function entryRow(e) {
        const f = state.form;
        const tr = document.createElement('tr');
        const isNew = !e.id;
        const canSave = isNew ? CAN_CREATE : CAN_EDIT;
        const dis = canSave ? '' : 'disabled';
        const inCls = 'border border-gray-300 rounded px-1.5 py-1 text-xs w-full disabled:bg-gray-50 disabled:text-gray-500';
        tr.className = 'border-b align-top';
        tr._orig = {date: e.date || '', start_time: e.start_time || '', end_time: e.end_time || '', presence: e.presence || '', location: e.location || '', description: e.description || ''};
        tr.innerHTML = `
          <td class="py-2 pr-2" style="min-width:128px"><input type="date" class="${inCls}" data-k="date" value="${e.date || ''}" min="${f.range.start}" max="${f.range.end}" ${dis}></td>
          <td class="pr-2" style="min-width:88px"><input type="time" class="${inCls}" data-k="start_time" value="${e.start_time || ''}" ${dis}></td>
          <td class="pr-2" style="min-width:88px"><input type="time" class="${inCls}" data-k="end_time" value="${e.end_time || ''}" ${dis}></td>
          <td class="pr-2 pt-3 text-xs text-gray-600 tabular-nums whitespace-nowrap"><span class="dur"></span></td>
          <td class="pr-2" style="min-width:90px"><select class="${inCls}" data-k="presence" ${dis}>${['onsite', 'remote', 'hybrid'].map(p => `<option value="${p}" ${e.presence === p ? 'selected' : ''}>${p[0].toUpperCase() + p.slice(1)}</option>`).join('')}</select></td>
          <td class="pr-2" style="min-width:150px"><input type="text" class="${inCls}" data-k="location" value="${esc(e.location)}" ${dis}><span class="cL"></span>${gpsHtml(e)}</td>
          <td class="pr-2" style="min-width:280px"><textarea rows="2" class="${inCls}" data-k="description" ${dis}>${esc(e.description)}</textarea><span class="cA"></span></td>
          <td class="pr-2 pt-2"><span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${STATUS_CLS[e.status || 'new'] || STATUS_CLS.draft}">${esc(e.status || 'new')}</span><div class="dirtyTag text-[10px] text-amber-600 mt-1 hidden">Unsaved</div><div class="rowErr text-[10px] text-red-600 mt-1 hidden"></div></td>
          <td class="whitespace-nowrap pt-2">${canSave ? '<button type="button" class="bSave text-xs px-2 py-1 rounded bg-blue-600 text-white disabled:opacity-40 disabled:cursor-not-allowed" title="Save only this row">Save</button> ' : ''}${isNew ? '' : '<button type="button" class="bUndo text-xs px-2 py-1 rounded border border-gray-300 text-gray-600 hidden">Undo</button> '}${(CAN_DELETE || isNew) ? '<button type="button" class="bDel text-xs px-2 py-1 rounded border border-red-300 text-red-600">' + (isNew ? 'Remove' : 'Delete') + '</button>' : ''}</td>`;
        counter(tr.querySelector('[data-k=location]'), f.limits.location, tr.querySelector('.cL'));
        counter(tr.querySelector('[data-k=description]'), f.limits.activity, tr.querySelector('.cA'));
        tr.dataset.id = e.id || '';
        tr.dataset.status = e.status || '';
        const sync = () => {
            const d = rowDirty(tr);
            tr.classList.toggle('bg-amber-50', d);
            tr.querySelector('.dirtyTag').classList.toggle('hidden', !(d && !isNew));
            tr.querySelector('.rowErr').classList.add('hidden');
            const sv = tr.querySelector('.bSave'); if (sv) sv.disabled = !d;
            tr.querySelector('.bUndo')?.classList.toggle('hidden', !(d && !isNew));
            const m = mins(rowVal(tr, 'start_time'), rowVal(tr, 'end_time'));
            tr.querySelector('.dur').textContent = m ? (Math.round(m / 6) / 10) + ' h' : (rowVal(tr, 'start_time') && rowVal(tr, 'end_time') ? 'check time' : '');
            tr.querySelector('.dur').className = 'dur' + (!m && rowVal(tr, 'start_time') && rowVal(tr, 'end_time') ? ' text-red-600' : '');
            updateBulkBar();
        };
        tr._sync = sync;
        tr.querySelectorAll('[data-k]').forEach(el => { el.addEventListener('input', sync); el.addEventListener('change', sync); });
        tr.querySelector('.bSave')?.addEventListener('click', () => askReason([tr], 'save'));
        tr.querySelector('.bUndo')?.addEventListener('click', () => { FIELDS.forEach(k => { tr.querySelector(`[data-k=${k}]`).value = tr._orig[k]; }); tr.querySelectorAll('[data-k]').forEach(el => el.dispatchEvent(new Event('input'))); });
        tr.querySelector('.bDel')?.addEventListener('click', () => { if (!e.id) { tr.remove(); updateBulkBar(); return; } askReason([tr], 'delete'); });
        return tr;
    }

    // Satu jendela konfirmasi untuk simpan satuan, simpan massal, dan hapus: memuat ringkasan perubahan dan alasan.
    let pending = null;
    const rowSummary = (tr) => {
        if (!tr.dataset.id) return `<div><span class="font-semibold text-blue-700">New:</span> ${esc(rowVal(tr, 'date'))} ${esc(rowVal(tr, 'start_time'))}-${esc(rowVal(tr, 'end_time'))} ${esc(rowVal(tr, 'description').slice(0, 70))}</div>`;
        const ch = FIELDS.filter(k => rowVal(tr, k) !== (tr._orig[k] ?? ''));
        return `<div class="mb-0.5"><span class="font-semibold">${esc(tr._orig.date)}</span> ${ch.map(k => `${FIELD_LABEL[k]}: <span class="text-gray-500 line-through">${esc((tr._orig[k] || '(empty)').toString().slice(0, 50))}</span> &rarr; ${esc((rowVal(tr, k) || '(empty)').slice(0, 50))}`).join('; ')}</div>`;
    };
    function askReason(rows, kind) {
        pending = {rows, kind};
        const n = rows.length;
        $('tsrReason').value = '';
        $('tsrReasonErr').classList.add('hidden');
        const isNewOne = kind === 'save' && !rows[0].dataset.id;
        $('tsrReasonTitle').textContent = kind === 'delete' ? 'Confirm delete' : kind === 'bulk' ? `Confirm save of ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Confirm new entry' : 'Confirm save';
        const ok = $('tsrReasonOk');
        ok.textContent = kind === 'delete' ? 'Delete entry' : kind === 'bulk' ? `Save ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Add entry' : 'Save entry';
        ok.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (kind === 'delete' ? 'bg-red-600' : 'bg-blue-600');
        const approved = kind !== 'delete' && rows.some(tr => tr.dataset.id && tr.dataset.status === 'approved');
        $('tsrModeWrap').classList.toggle('hidden', !approved);
        $('tsrMode').value = SETTINGS.approved_edit;
        const diff = $('tsrDiff');
        if (kind === 'delete') {
            const o = rows[0]._orig;
            diff.innerHTML = `<div><span class="font-semibold text-red-700">This entry will be deleted:</span> ${esc(o.date)} ${esc(o.start_time)}-${esc(o.end_time)} ${esc((o.description || '').slice(0, 80))}</div>`;
        } else {
            diff.innerHTML = rows.map(rowSummary).join('');
        }
        diff.classList.remove('hidden');
        diff.style.maxHeight = '180px'; diff.style.overflowY = 'auto';
        $('tsrReasonModal').classList.remove('hidden');
        $('tsrReason').focus();
    }
    async function confirmReason() {
        const reason = $('tsrReason').value.trim();
        if (reason.length < 3) { showErr('Please write a reason (at least 3 characters).'); return; }
        const {rows, kind} = pending;
        const ok = $('tsrReasonOk'); ok.disabled = true;
        const mode = $('tsrMode').value;
        const item = (tr) => ({id: tr.dataset.id || null, date: rowVal(tr, 'date'), start_time: rowVal(tr, 'start_time'), end_time: rowVal(tr, 'end_time'), presence: rowVal(tr, 'presence'), location: rowVal(tr, 'location'), description: rowVal(tr, 'description'),
            approved_edit: tr.dataset.status === 'approved' ? mode : undefined});
        try {
            if (kind === 'delete') {
                await post('/entry/' + rows[0].dataset.id + '/delete', {reason, employee_id: current.employee_id, project_id: current.project_id});
                $('tsrReasonModal').classList.add('hidden');
                await loadDetail();
                toast('Entry deleted');
            } else if (kind === 'bulk') {
                const j = await post('/entries/bulk', Object.assign({reason, items: rows.map(item)}, scope()));
                $('tsrReasonModal').classList.add('hidden');
                await loadDetail();
                toast(`${j.count} ${j.count === 1 ? 'entry' : 'entries'} saved`);
            } else {
                const wasNew = !rows[0].dataset.id;
                await post('/entry', Object.assign(item(rows[0]), scope(), {reason}));
                $('tsrReasonModal').classList.add('hidden');
                await loadDetail();
                toast(wasNew ? 'Entry added' : 'Entry saved');
            }
        } catch (err) {
            showErr(err.message);
            if (err.row !== undefined && err.row !== null && rows[err.row]) {
                const tr = rows[err.row]; const el = tr.querySelector('.rowErr');
                el.textContent = err.message.replace(/^Row \d+: /, '').replace(/ Nothing was saved\.$/, ''); el.classList.remove('hidden');
                tr.classList.add('bg-red-50');
            }
        } finally { ok.disabled = false; }
    }
    const showErr = (m) => { const el = $('tsrReasonErr'); el.textContent = m; el.classList.remove('hidden'); };

    // Pindah halaman atau periode dengan perubahan belum tersimpan: minta konfirmasi dulu.
    const confirmLeave = async () => !anyDirty() || askConfirm({title: 'Leave without saving?', html: 'You have unsaved changes on this timesheet. They will be lost if you leave.', okText: 'Leave', danger: true});

    document.querySelectorAll('#tsrPresets .preset').forEach(b => b.addEventListener('click', () => { $('tsrReason').value = b.textContent; $('tsrReason').focus(); }));
    $('tsrReason').addEventListener('keydown', ev => { if (ev.code === 'Enter' && (ev.ctrlKey || ev.metaKey)) confirmReason(); });
    document.addEventListener('keydown', ev => { if (ev.code === 'Escape' && !$('tsrReasonModal').classList.contains('hidden') && $('tsrConfirmModal').classList.contains('hidden')) $('tsrReasonModal').classList.add('hidden'); });
    window.addEventListener('beforeunload', ev => { if (!$('tsrBody').classList.contains('hidden') && anyDirty()) { ev.preventDefault(); ev.returnValue = ''; } });
    $('tsrBack').addEventListener('click', async () => {
        if (history.state?.tsr) { history.back(); return; }
        if (await confirmLeave()) closeDetail();
    });
    window.addEventListener('popstate', async (ev) => {
        if (ev.state?.tsr) { openDetail(ev.state.tsr, false); return; }
        if ($('tsrBody').classList.contains('hidden')) return;
        $('tsrReasonModal').classList.add('hidden');
        const row = {...current, name: $('dTitle').textContent.replace(/ \([^()]*\)$/, ''), eci: ($('dTitle').textContent.match(/\(([^()]*)\)$/) || [])[1] || '', project: $('dSub').textContent};
        if (!(await confirmLeave())) { history.pushState({tsr: row}, ''); return; }
        closeDetail();
    });
    $('dPeriod').addEventListener('change', async () => { if (!(await confirmLeave())) { $('dPeriod').value = current.year + '-' + current.month; return; } const [y, m] = $('dPeriod').value.split('-'); current.year = +y; current.month = +m; if (history.state?.tsr) history.replaceState({tsr: {...history.state.tsr, year: +y, month: +m}}, ''); loadDetail(); });
    $('tsrReasonCancel').addEventListener('click', () => $('tsrReasonModal').classList.add('hidden'));
    $('tsrReasonOk').addEventListener('click', confirmReason);
    $('tsrSaveAll').addEventListener('click', () => { const rows = dirtyRows(); if (rows.length) askReason(rows, 'bulk'); });
    $('tsrDiscardAll').addEventListener('click', async () => {
        if (await askConfirm({title: 'Discard all changes?', html: `${dirtyRows().length} unsaved change(s) will be dropped and the rows return to their saved values.`, okText: 'Discard', danger: true})) { await loadDetail(); toast('Changes discarded'); }
    });
    $('tsrAdd')?.addEventListener('click', () => {
        const tb = $('tsrEntries').querySelector('tbody');
        if (tb.querySelector('td[colspan]')) tb.innerHTML = '';
        const tr = entryRow({id: null, date: state.form.range.start, start_time: '08:00', end_time: '17:00', presence: 'remote', location: '', description: '', status: ''});
        tb.appendChild(tr); tr._sync(); tr.querySelector('[data-k=description]').focus();
    });

    // Export: konfirmasi dulu, unduh lewat fetch supaya keberhasilan atau kegagalannya bisa diberitahukan.
    async function doExport(type) {
        const label = type === 'excel' ? 'Excel' : 'PDF';
        const f = state.form, st = f.statuses.length ? f.statuses.join(', ') : 'no entries';
        if (anyDirty() && !(await askConfirm({title: 'Unsaved changes are not exported', html: 'The file contains saved data only. Save your changes first, or export anyway.', okText: 'Export anyway'}))) return;
        const missing = [['prepared', 'Prepared By', f.prepared_by], ['approved', 'Approved By', f.approved_by]].filter(([k]) => !f.signatures[k].signed);
        const warn = missing.length ? `<div class="mb-2 rounded-lg border border-amber-200 bg-amber-50 p-2 text-amber-900">This timesheet has not been signed by:<ul class="list-disc ml-5">${missing.map(([k, l, n]) => `<li><b>${l}</b>: ${esc(n || 'no approver')} (${esc(f.signatures[k].reason_text)})</li>`).join('')}</ul>The corresponding signature box will be left blank. Are you sure you want to proceed with the export?</div>` : '';
        const ok = await askConfirm({title: missing.length ? 'Signature not yet available' : `Export ${label}?`, okText: missing.length ? 'Proceed with export' : `Export ${label}`,
            html: warn + `<div><b>${esc($('dTitle').textContent)}</b></div><div class="text-gray-500 text-xs">${esc($('dSub').textContent)}</div><div class="mt-2 text-xs">Period ${esc(f.header.period)}. ${f.total_days} days, ${f.total_hours} hours.</div><div class="mt-1 text-xs text-gray-500">Entries of every status are included (${esc(st)}).</div>`});
        if (!ok) return;
        const btn = $(type === 'excel' ? 'tsrXlsx' : 'tsrPdf'); btn.disabled = true;
        try {
            const r = await fetch(base + '/export/' + type + '?' + new URLSearchParams(scope()), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            const ct = r.headers.get('content-type') || '';
            if (!r.ok || ct.includes('json') || ct.includes('html')) {
                let msg = 'Export failed (' + r.status + ').';
                try { msg = (await r.json()).message || msg; } catch (e) { /* bukan JSON */ }
                throw new Error(msg);
            }
            const name = (/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(r.headers.get('content-disposition') || '') || [])[1] || ('timesheet.' + (type === 'excel' ? 'xlsx' : 'pdf'));
            const url = URL.createObjectURL(await r.blob());
            const a = document.createElement('a'); a.href = url; a.download = decodeURIComponent(name); document.body.appendChild(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
            toast(`${label} exported: ${decodeURIComponent(name)}`);
        } catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
    }
    $('tsrXlsx')?.addEventListener('click', () => doExport('excel'));
    $('tsrPdf')?.addEventListener('click', () => doExport('pdf'));
    /* ===================== PENGATURAN ===================== */
    const sm = $('tsrSettingsModal');
    if (sm) {
        $('tsrSettingsBtn').addEventListener('click', () => {
            $('setAct').value = SETTINGS.limit_activity; $('setLoc').value = SETTINGS.limit_location; $('setMode').value = SETTINGS.approved_edit; $('setClosed').checked = !!SETTINGS.allow_closed_period; $('setFbTitle').value = SETTINGS.approver_fallback_title || '';
            $('setLayAct').value = SETTINGS.layout_activity; $('setLayLoc').value = SETTINGS.layout_location; $('setEnfAct').checked = !!SETTINGS.enforce_activity; $('setEnfLoc').checked = !!SETTINGS.enforce_location;
            syncPreset('Act'); syncPreset('Loc');
            $('setErr').classList.add('hidden'); sm.classList.remove('hidden');
        });
        $('setCancel').addEventListener('click', () => sm.classList.add('hidden'));
        // Pilihan cepat mengisi tata letak dan batas; isian sendiri yang tidak cocok melepas semua pilihan.
        function syncPreset(k) {
            const now = $('setLay' + k).value + ':' + $('set' + k).value;
            sm.querySelectorAll(`input[name="preset${k}"]`).forEach(r => { r.checked = r.value === now; });
        }
        ['Act', 'Loc'].forEach(k => {
            sm.querySelectorAll(`input[name="preset${k}"]`).forEach(r => r.addEventListener('change', () => {
                [$('setLay' + k).value, $('set' + k).value] = r.value.split(':');
            }));
            $('set' + k).addEventListener('input', () => syncPreset(k));
            $('setLay' + k).addEventListener('change', () => syncPreset(k));
        });
        let t;
        $('setFbSearch').addEventListener('input', () => {
            clearTimeout(t);
            t = setTimeout(async () => {
                const j = await get('/employee-search', {q: $('setFbSearch').value});
                fbMap = {};
                $('setFbList').innerHTML = (j.data || []).map(e => { fbMap[e.label] = e.employee_id; return `<option value="${esc(e.label)}"></option>`; }).join('');
            }, 250);
        });
        $('setSave').addEventListener('click', async () => {
            const lbl = $('setFbSearch').value.trim();
            const id = lbl === '' ? '' : (fbMap[lbl] || fbId || '');
            try {
                const j = await post('/settings', {layout_activity: $('setLayAct').value, layout_location: $('setLayLoc').value, enforce_activity: $('setEnfAct').checked, enforce_location: $('setEnfLoc').checked, limit_activity: +$('setAct').value, limit_location: +$('setLoc').value, approved_edit: $('setMode').value, allow_closed_period: $('setClosed').checked, approver_fallback_employee_id: id || null, approver_fallback_title: $('setFbTitle').value.trim()});
                SETTINGS = j.settings; fbId = SETTINGS.approver_fallback_employee_id; sm.classList.add('hidden'); toast('Settings saved');
            } catch (err) { const el = $('setErr'); el.textContent = err.message; el.classList.remove('hidden'); }
        });
    }

    if (typeof initCustomDropdowns === 'function') initCustomDropdowns();
    loadProjects();
    if (history.state?.tsr) openDetail(history.state.tsr, false);  // muat ulang halaman saat di detail
    else loadList();
})();
</script>
@endsection
