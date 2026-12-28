@extends('dashboard')
@section('title', 'Timesheet Review')
@section('page-title', 'Timesheet Review')
@section('page-subtitle', 'See who filled in project timesheets, then review, correct and export')

@section('content')
<style>.tsr-preset:has(:checked) { border-color: #3b82f6; background: #eff6ff; }
.tsrTab { border: 1px solid #d1d5db; background: #fff; color: #374151; }
.tsrTab:hover { background: #f9fafb; }
.tsrTab[aria-selected="true"] { background: var(--primary-color); border-color: var(--primary-color); color: #fff; }
#tsr .tsrView { color:#4b5563; background:transparent; }
#tsr .tsrView[aria-selected="true"] { background: var(--primary-color); color:#fff; }
#tsr .tsrOff:not(.bg-amber-50):not(.bg-red-50) { background:#fdf1f1; }
#tsr .tsGrid { table-layout:fixed; border-collapse:separate; border-spacing:0; }
#tsr .tsGrid th { position:sticky; top:0; z-index:5; background:#f9fafb; text-align:left; font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; padding:10px 8px; border-bottom:1px solid #e5e7eb; }
#tsr .tsGrid td { vertical-align:top; padding:10px 8px; border-bottom:1px solid #dde3ea; }
#tsr .tsGrid tbody td:first-child { padding-left:12px; }
#tsr .tsGrid tbody tr[data-empty] td { padding-top:4px; padding-bottom:4px; }
#tsr .tsGrid tbody tr[data-empty]:not(.tsrOff) td { background:#f7f8fa; }
#tsr .tsGrid input, #tsr .tsGrid .se-btn { height:36px !important; min-height:36px; box-sizing:border-box; }
#tsr .tsGrid textarea { height:52px; min-height:36px; box-sizing:border-box; resize:vertical; }
#tsr .tsGrid .cellText { display:block; line-height:36px; }
#tsr .tsGrid .rowBtn { height:32px; margin-top:2px; }
#tsr .tsGrid .addCell { text-align:center; padding-left:0; padding-right:0; }
#tsr .tsScroll { overflow:auto; max-height:calc(100vh - 190px); border:1px solid #e5e7eb; border-radius:10px; }
#tsr .tsrAddDay { width:32px; height:32px; margin-top:2px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; background:#fff; border:1px solid #d1d5db; color: var(--primary-color); }
#tsr .tsrAddDay:hover { background: var(--primary-color); border-color: var(--primary-color); color:#fff; }</style>
@if($canProject && $canSupport)
<div class="flex gap-2 mb-4" role="tablist" aria-label="Timesheet Review type">
    <button type="button" role="tab" id="tsrTabProject" data-tab="project" aria-selected="true" class="tsrTab px-4 py-2 rounded-lg text-sm font-medium">Project</button>
    <button type="button" role="tab" id="tsrTabSupport" data-tab="support" aria-selected="false" class="tsrTab px-4 py-2 rounded-lg text-sm font-medium">Support</button>
</div>
@endif
<script>
    // Print memakai PDF yang sama dengan export, dibuka di bingkai tersembunyi lalu langsung ke dialog cetak.
    window.tsPrintPdf = (blob) => {
        document.getElementById('tsPrintFrame')?.remove();
        const frame = document.createElement('iframe'), url = URL.createObjectURL(blob);
        frame.id = 'tsPrintFrame';
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
        frame.onload = () => { frame.contentWindow.focus(); frame.contentWindow.print(); };
        frame.src = url;
        document.body.appendChild(frame);
        // Alamat sementara baru dilepas setelah dialog cetak pasti sudah membaca berkasnya.
        setTimeout(() => URL.revokeObjectURL(url), 600000);
    };
</script>
@if($canProject)
<div id="tsrPaneProject">
<div class="space-y-5" id="tsr" data-url="{{ url('/calendar/timesheet-review') }}">

{{-- ===================== DAFTAR (halaman utama) ===================== --}}
<div id="tsrList">
    <div class="bg-white rounded-xl border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-100 space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1" style="min-width:240px">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                    <input type="search" id="fQ" placeholder="Search employee, ECI, or project" aria-label="Search timesheets" autocomplete="off" class="w-full pl-9 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                </div>
                <div class="custom-dd relative" id="ddProject" data-fixed="true" data-searchable="true" data-search-placeholder="Search project" data-onchange="tsrFilterChanged" style="width:260px">
                    <button type="button" class="custom-dd-btn w-full flex items-center justify-between gap-2 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-gray-400"><span class="custom-dd-label text-gray-700 truncate">All projects</span><svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></button>
                    <input type="hidden" id="fProject" value="">
                    <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:300px;min-width:360px" id="ddProjectPanel">
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">All projects</button>
                    </div>
                </div>
                <div class="custom-dd relative" id="ddPeriod" data-fixed="true" data-onchange="tsrFilterChanged" style="width:160px">
                    <button type="button" class="custom-dd-btn w-full flex items-center justify-between gap-2 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white hover:border-gray-400"><span class="custom-dd-label text-gray-700 truncate">All periods</span><svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></button>
                    <input type="hidden" id="fPeriod" value="all">
                    <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:300px;min-width:170px">
                        <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="all">All periods</button>
                        @foreach($periods as $p)
                            <button type="button" class="custom-dd-item w-full text-left px-4 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="{{ $p['year'] }}-{{ sprintf('%02d', $p['month']) }}">{{ $p['label'] }}</button>
                        @endforeach
                    </div>
                </div>
                @if($canSettings)
                    <button type="button" id="tsrSettingsBtn" class="inline-flex items-center gap-2 px-3 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-sliders-h"></i> Settings</button>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-gray-500">Status</span>
                <div class="flex flex-wrap gap-1" id="fStatusBar" role="group" aria-label="Filter by status of entries">
                    @foreach(['' => 'All', 'draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                        <button type="button" data-status="{{ $value }}" aria-pressed="{{ $value === '' ? 'true' : 'false' }}" class="px-3 py-1 rounded-full border border-gray-200 text-xs text-gray-600 hover:bg-gray-50">{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" id="fReset" class="hidden ml-auto inline-flex items-center gap-1 px-2.5 py-1 text-xs text-red-700 hover:underline"><i class="fas fa-times text-[10px]"></i> Reset filters</button>
            </div>
        </div>
        <div class="overflow-auto" style="max-height: calc(100vh - 340px); min-height: 220px;">
            <table class="w-full text-sm border-collapse" id="listTable" style="min-width:980px">
                <thead class="sticky top-0 z-10 bg-gray-50">
                    <tr>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:190px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-left" data-sort="name">Employee <span class="text-gray-300">⇅</span></button></th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:230px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-left" data-sort="project">Project <span class="text-gray-300">⇅</span></button></th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:100px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-left" data-sort="period">Period <span class="text-gray-300">⇅</span></button></th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:70px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-right" data-sort="days">Days <span class="text-gray-300">⇅</span></button></th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:70px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-right" data-sort="hours">Hours <span class="text-gray-300">⇅</span></button></th>
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest border-b border-gray-200 bg-gray-50 whitespace-nowrap" style="min-width:230px">Status of entries</th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50" style="min-width:140px"><button type="button" class="sortIco w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest hover:bg-gray-100 whitespace-nowrap text-left" data-sort="updated">Last updated <span class="text-gray-300">⇅</span></button></th>
                        <th class="border-b border-gray-200 bg-gray-50" style="min-width:90px;"><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="8" class="py-10 text-center text-gray-500">Loading...</td></tr></tbody>
            </table>
        </div>
        <div class="flex items-center justify-between flex-wrap gap-2 px-4 py-2.5 border-t border-gray-100">
            <span class="text-xs text-gray-500" aria-live="polite" id="fCount">Loading...</span>
            <div class="flex items-center gap-2">
                <label class="text-xs text-gray-500" for="fPer">Rows</label>
                <select id="fPer" class="border border-gray-200 rounded-lg px-2 py-1 text-xs text-gray-600"><option>10</option><option selected>25</option><option>50</option></select>
                <button type="button" id="btnPrev" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-600 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" disabled><i class="fas fa-chevron-left text-[9px]"></i> Prev</button>
                <span class="text-xs text-gray-500" id="fPage"></span>
                <button type="button" id="btnNext" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-600 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" disabled>Next <i class="fas fa-chevron-right text-[9px]"></i></button>
            </div>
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
        <div class="flex flex-wrap items-center gap-2">
            <label class="text-xs font-semibold text-gray-600" for="dPeriod">Period</label>
            <select id="dPeriod" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                @foreach($periods as $p)
                    <option value="{{ $p['year'] }}-{{ $p['month'] }}">{{ $p['label'] }}</option>
                @endforeach
            </select>
            @if($canSign)
                <button type="button" id="tsrSign" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm font-medium"><i class="fas fa-signature mr-1"></i>Generate signature</button>
                <button type="button" id="tsrUnsign" class="px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium">Remove signature</button>
            @endif
            @if($canExport)
                <button type="button" id="tsrXlsx" class="px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#16a34a;color:#15803d;background:#fff"><i class="fas fa-file-excel mr-1" style="color:#16a34a"></i>Excel</button>
                <button type="button" id="tsrPdf" class="px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#dc2626;color:#b91c1c;background:#fff"><i class="fas fa-file-pdf mr-1" style="color:#dc2626"></i>PDF</button>
                <button type="button" id="tsrPrint" class="px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#4b5563;color:#374151;background:#fff"><i class="fas fa-print mr-1" style="color:#4b5563"></i>Print</button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap gap-2 items-center text-sm" id="tsrMeta"></div>

    <div class="inline-flex rounded-lg border border-gray-300 bg-white p-0.5" role="tablist" aria-label="Detail view">
        <button type="button" role="tab" data-view="daily" aria-selected="true" class="tsrView px-4 py-1.5 rounded-md text-sm font-medium"><i class="fas fa-calendar-day mr-1.5"></i>Daily review</button>
        <button type="button" role="tab" data-view="form" aria-selected="false" class="tsrView px-4 py-1.5 rounded-md text-sm font-medium"><i class="fas fa-file-alt mr-1.5"></i>Form preview</button>
    </div>

    <div id="tsrPreviewView" class="hidden bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <h2 class="text-sm font-bold text-gray-800 mb-3">Preview (same content as the export, one A4 page)</h2>
        <div id="tsrPreview" style="min-width:820px;max-width:980px;margin:0 auto"></div>
    </div>

    <div id="tsrDailyView" class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold text-gray-800">Daily review</h2>
            <span class="flex gap-2">
                @if($canEdit)<button type="button" id="tsrGpsAll" class="hidden px-3 py-1.5 rounded-lg border border-red-300 text-red-600 text-xs font-medium"><i class="fas fa-map-marker-alt mr-1"></i>Remove all GPS</button>
                <button type="button" id="tsrGpsRestoreAll" class="hidden px-3 py-1.5 rounded-lg border border-blue-300 text-blue-700 text-xs font-medium"><i class="fas fa-undo mr-1"></i>Restore all GPS</button>@endif
                @if($canCreate)<button type="button" id="tsrAdd" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium"><i class="fas fa-plus mr-1"></i>Add entry</button>@endif
            </span>
        </div>
        <div id="tsrBulkBar" class="hidden sticky top-0 z-20 mb-3 flex items-center justify-between gap-3 flex-wrap rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
            <span class="text-sm text-amber-900"><i class="fas fa-pen mr-1"></i><b id="tsrBulkCount">0</b> <span id="tsrBulkWord">unsaved changes</span>. Save them together, or use Save on a single row.</span>
            <span class="flex gap-2">
                <button type="button" id="tsrDiscardAll" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700">Discard all</button>
                <button type="button" id="tsrSaveAll" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold">Save all changes</button>
            </span>
        </div>
        <p class="text-xs text-gray-500 mb-3">Text longer than the limit (Activity <span id="limAct"></span>, Location <span id="limLoc"></span> characters) is printed in smaller letters so it still fits on one page. Shorten it here to keep the form easy to read.</p>
        <div class="tsScroll">
        <table class="tsGrid w-full text-sm" id="tsrEntries" style="min-width:1240px">
            <colgroup><col style="width:142px"><col style="width:96px"><col style="width:96px"><col style="width:52px"><col style="width:130px"><col style="width:188px"><col><col style="width:92px"><col style="width:166px"><col style="width:46px"></colgroup>
            <thead><tr>
                <th>Date</th><th>From</th><th>To</th><th>Hours</th><th>Presence</th><th>Location</th><th>Activity Description</th><th>Status</th><th>Action</th><th><span class="sr-only">Add</span></th>
            </tr></thead>
            <tbody></tbody>
        </table>
        </div>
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
    <div class="bg-white rounded-xl p-6 w-full max-w-3xl max-h-[90vh] overflow-y-auto space-y-4">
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
        <div class="border border-gray-200 rounded-lg p-3 space-y-2">
            <p class="text-sm font-bold text-gray-900">City name from GPS</p>
            <p class="text-[11px] text-gray-500">Choose where the city of the employee's GPS point is shown. The GPS point stays saved.</p>
            <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setGpsDaily" type="checkbox" class="mt-0.5"><span><b>Daily review</b>: the GPS address under Location. When off, only <b>View on map</b> is shown.</span></label>
            <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setGpsPreview" type="checkbox" class="mt-0.5"><span><b>Form preview</b>: the city after the location, for example Rumah, Bekasi</span></label>
            <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setGpsExport" type="checkbox" class="mt-0.5"><span><b>Export</b>: the city after the location in Excel and PDF</span></label>
        </div>
        <div class="border border-gray-200 rounded-lg p-3 space-y-2">
            <p class="text-sm font-bold text-gray-900">Corrections per entry</p>
            <p class="text-[11px] text-gray-500">Applies to Save, Add entry, Delete and Remove GPS on a single entry. <b>Save all changes</b> and <b>Remove all GPS</b> always need a reason.</p>
            <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setReqReason" type="checkbox" class="mt-0.5"><span><b>Require a reason</b>: the reviewer must write why the entry is changed. The reason is kept in the Audit Log.</span></label>
            <label class="flex items-start gap-2 text-xs text-gray-800"><input id="setReqConfirm" type="checkbox" class="mt-0.5"><span><b>Ask for confirmation</b>: show a confirmation window before the change is saved. When a reason is required, the window always appears. An entry that is already approved always shows it too, to choose whether it is sent for approval again.</span></label>
        </div>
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
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setSource">Approved By (PM) comes from</label>
            <select id="setSource" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mb-2">
                <option value="owner">Project Owner of the project (default)</option>
                <option value="person">Always the default PM below</option>
                <option value="team">Project team: Project Manager, Co PM, Lead</option>
            </select>
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setFbSearch">Default PM</label>
            <p class="text-[11px] text-gray-500 mb-1">Used when the choice above finds nobody. Generate signature takes this person's signature from the employee master data.</p>
            <div class="relative">
                <input id="setFbSearch" type="text" value="{{ $fallbackName }}" placeholder="Search ECI or name" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="setFbSearchList" class="w-full border border-gray-300 rounded-lg pl-3 pr-9 py-2 text-sm">
                <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-400 pointer-events-none"></i>
                <div id="setFbSearchList" role="listbox" class="hidden absolute left-0 right-0 top-full mt-1 z-10 max-h-56 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-xl py-1"></div>
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="setFbTitle">Role printed under Approved By</label>
            <p class="text-[11px] text-gray-500 mb-1">Used for the Project Owner and the default PM. Search a position or type your own. Empty uses Project Manager.</p>
            <div class="relative">
                <input id="setFbTitle" type="text" maxlength="40" placeholder="Search a position or type your own" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="setFbTitleList" class="w-full border border-gray-300 rounded-lg pl-3 pr-9 py-2 text-sm">
                <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-xs text-gray-400 pointer-events-none"></i>
                <div id="setFbTitleList" role="listbox" class="hidden absolute left-0 right-0 top-full mt-1 z-10 max-h-56 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-xl py-1"></div>
            </div>
        </div>
        <p id="setErr" class="text-xs text-red-600 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="setCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="setSave" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Save settings</button>
        </div>
    </div>
</div>
@endif

</div>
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
    // label select-enhance hanya ikut berubah bila atribut atau opsinya berubah, bukan .value saja
    const setSelect = (id, v) => { $(id).value = v; $(id).setAttribute('value', v); };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let fbId = SETTINGS.approver_fallback_employee_id || null;
    let fbMap = {};
    let savedPm = @json($canSettings ? $fallbackName : '');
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
    let sortKey = '', sortDir = 'asc', statusFilter = '';
    const chip = (n, label, cls) => n ? `<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${cls}">${n} ${label}</span>` : '';
    const COLS = 8;

    async function loadList() {
        $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-gray-500">Loading...</td></tr>`;
        const p = {page, per_page: $('fPer').value, period: $('fPeriod').value};
        if ($('fQ').value.trim()) p.q = $('fQ').value.trim();
        if ($('fProject').value) p.project_id = $('fProject').value;
        if (statusFilter) p.status = statusFilter;
        if (sortKey) { p.sort = sortKey; p.dir = sortDir; }
        let j;
        try { j = await get('/summary', p); } catch (e) { j = {success: false}; }
        if (!j.success) { $('fCount').textContent = ''; $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-red-600">Could not load the list. Try again.</td></tr>`; return; }
        const m = lastMeta = j.meta;
        $('fCount').innerHTML = m.total ? `Showing <b class="text-gray-600">${m.from}-${m.to}</b> of <b class="text-gray-700">${m.total}</b> timesheets` : 'No timesheets';
        $('fPage').textContent = m.total ? `Page ${m.page} of ${m.last_page}` : '';
        $('btnPrev').disabled = m.page <= 1;
        $('btnNext').disabled = m.page >= m.last_page;
        if (!j.data.length) {
            $('listBody').innerHTML = `<tr><td colspan="${COLS}" class="py-10 text-center text-gray-500">No project timesheets match your search. Use Reset filters to see everything.</td></tr>`;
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

    // Status pill, panah urutan, dan tombol Reset mengikuti filter yang aktif.
    function paintFilters() {
        const status = statusFilter;
        document.querySelectorAll('#fStatusBar [data-status]').forEach(b => {
            const on = b.dataset.status === status;
            b.setAttribute('aria-pressed', on);
            b.className = 'px-3 py-1 rounded-full border text-xs ' + (on ? 'border-red-600 bg-red-600 text-white font-semibold' : 'border-gray-200 text-gray-600 hover:bg-gray-50');
        });
        const filtered = $('fQ').value.trim() || $('fProject').value || $('fPeriod').value !== 'all' || status || sortKey;
        $('fReset').classList.toggle('hidden', !filtered);
        document.querySelectorAll('.sortIco').forEach(el => {
            const on = sortKey === el.dataset.sort, t = el.querySelector('span');
            t.textContent = on ? (sortDir === 'asc' ? '↑' : '↓') : '⇅';
            t.className = on ? 'text-red-600' : 'text-gray-300';
        });
    }

    const refilter = () => { page = 1; loadList(); };
    window.tsrFilterChanged = refilter;  // dipanggil custom-dd setelah memilih opsi
    $('fQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(refilter, 300); });
    $('fQ').addEventListener('keydown', ev => { if (ev.code === 'Enter') { clearTimeout(timer); refilter(); } });
    document.querySelectorAll('#fStatusBar [data-status]').forEach(b => b.addEventListener('click', () => { statusFilter = b.dataset.status; refilter(); }));
    $('fPer').addEventListener('change', refilter);
    $('btnPrev').addEventListener('click', () => { if (page > 1) { page--; loadList(); } });
    $('btnNext').addEventListener('click', () => { if (lastMeta && page < lastMeta.last_page) { page++; loadList(); } });
    $('fReset').addEventListener('click', () => {
        $('fQ').value = ''; sortKey = ''; sortDir = 'asc';
        setCustomDropdownValue('fProject', ''); setCustomDropdownValue('fPeriod', 'all'); statusFilter = '';
        refilter();
    });
    // Sort: klik pertama naik, kedua turun, ketiga kembali ke urutan bawaan.
    document.querySelectorAll('.sortIco').forEach(el => el.addEventListener('click', () => {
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
        setSelect('dPeriod', r.year + '-' + r.month);
        setView(r.view || 'daily');
        $('tsrList').classList.add('hidden');
        $('tsrBody').classList.remove('hidden');
        window.scrollTo({top: 0});
        loadDetail();
    }
    function setView(v) {
        document.querySelectorAll('.tsrView').forEach(b => b.setAttribute('aria-selected', b.dataset.view === v));
        $('tsrDailyView').classList.toggle('hidden', v !== 'daily');
        $('tsrPreviewView').classList.toggle('hidden', v !== 'form');
    }
    document.querySelectorAll('.tsrView').forEach(b => b.addEventListener('click', () => {
        setView(b.dataset.view);
        if (history.state?.tsr) history.replaceState({tsr: {...history.state.tsr, view: b.dataset.view}}, '');
    }));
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

    const SRC = {project_owner: 'Project Owner', project_manager: 'Project Manager', co_project_manager: 'Co Project Manager', lead: 'Project Lead', fallback: 'default PM'};
    function render() {
        const f = state.form, h = f.header;
        $('limAct').textContent = f.limits.activity;
        $('limLoc').textContent = f.limits.location;
        const stat = f.statuses.length ? f.statuses.map(x => `<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-700 text-xs">${esc(x)}</span>`).join(' ') : '<span class="text-xs text-gray-500">No entries in this period</span>';
        const ap = f.approver ? `Approved By: <b>${esc(f.approver.name)}</b> <span class="text-xs text-gray-500">(${SRC[f.approver.source] || ''})</span>` : '<span class="text-amber-700">No Project Manager found. Set the default PM in Settings.</span>';
        $('tsrMeta').innerHTML = `<span>${f.total_days} days, ${f.total_hours} hours</span><span class="text-gray-300">|</span>${stat}<span class="text-gray-300">|</span><span>${ap}</span><span class="text-gray-300">|</span>${['prepared', 'approved'].map(k => `<span class="text-xs ${f.signatures[k].signed ? 'text-green-700' : 'text-amber-700'}">${k === 'prepared' ? 'Prepared' : 'Approved'} signature: ${f.signatures[k].signed ? 'signed' : esc(f.signatures[k].reason_text)}</span>`).join(' ')}`;

        // Pratinjau: proporsi kolom sama dengan export (194 mm), lebar tetap lewat colgroup.
        const sig = k => { const i = f.signature_images?.[k]; return i ? `<img src="${i.uri}" alt="" style="height:44px;max-width:220px;object-fit:contain;display:block;margin:20px auto 0">` : '<div style="height:64px"></div>'; };
        const cell = 'border:1px solid #8a96ad;padding:3px 8px;';
        const lbl = 'font-size:10px;color:#555;display:block;line-height:1.3';
        const val = 'font-size:14px;display:block;line-height:1.5;min-height:21px';
        // Lebar Location mengikuti lokasi terpanjang (20 sampai 30 mm dari 169 mm, sama dengan PDF); sisanya untuk Activity.
        const pen = document.createElement('canvas').getContext('2d');
        pen.font = '12px Arial, Helvetica, sans-serif';
        const loc = Math.min(17.8, Math.max(11.8, (Math.max(0, ...f.rows.map(r => pen.measureText(r.location || '').width)) + 20) / 10));
        const cg = '<colgroup><col style="width:8.2%"><col style="width:5.7%"><col style="width:5.7%"><col style="width:5.7%"><col style="width:8.8%"><col style="width:' + loc + '%"><col style="width:' + (19.6 - loc) + '%"><col style="width:46.3%"></colgroup>';
        const box = (span, l, v, extra = '') => `<td colspan="${span}" style="${cell}"><span style="${lbl}">${l}</span><span style="${val}${extra}">${esc(v)}</span></td>`;
        let t = `<div style="display:flex;align-items:stretch;margin-bottom:10px;font-family:Arial,Helvetica,sans-serif">
            <div style="display:flex;align-items:center;justify-content:center;background:#ececec;padding:8px 16px;width:25.3%"><img src="/images/eclectic_logo_kop.png" alt="Eclectic Consulting" style="width:72%;max-width:200px"></div>
            <div style="display:flex;align-items:center;justify-content:center;flex:1;background:#ececec;padding:0 25.3% 0 0;font-size:24px;font-weight:700">TIMESHEET PROJECT</div></div>
          <table style="border-collapse:collapse;width:100%;table-layout:fixed;font-family:Arial,Helvetica,sans-serif;font-size:12px">${cg}
          <tr><td colspan="7" style="${cell}background:#c3d3fb;font-weight:700;text-align:center;font-size:13px">PERSONAL DATA</td><td style="${cell}background:#c3d3fb;font-weight:700;text-align:center;font-size:13px">PROJECT DATA</td></tr>
          <tr>${box(4, 'ECLECTIC ID', h.eci)}${box(3, 'PERSONAL NAME', h.name)}${box(1, 'PROJECT ID', h.project, ';text-wrap:balance')}</tr>
          <tr>${box(4, 'SAP MODULE', h.module)}${box(3, 'SAP PROJECT ROLE', h.role)}${box(1, 'CUSTOMER', h.customer)}</tr>
          <tr>${box(4, 'TIMESHEET PERIOD', h.period)}${box(3, 'IO NUMBER', h.io)}${box(1, 'SAP PROJECT MANAGER / COORDINATOR', h.pm)}</tr>
          <tr><td colspan="8" style="height:10px;border:0"></td></tr>
          <tr style="background:#c3d3fb;font-weight:700;text-align:center"><td rowspan="2" style="${cell}">Date</td><td colspan="3" style="${cell}">Time</td><td colspan="2" style="${cell}">Work Presence</td><td rowspan="2" colspan="2" style="${cell}">Activity Description<br><span style="font-weight:600;font-size:11px">(Define Activity / RICEF ID / Deliverable)</span></td></tr>
          <tr style="background:#c3d3fb;font-weight:700;text-align:center"><td style="${cell}">From</td><td style="${cell}">To</td><td style="${cell}">Total</td><td style="${cell}white-space:nowrap">Presence</td><td style="${cell}">Location</td></tr>`;
        f.rows.forEach(r => {
            const bg = r.off ? 'background:#f7dede;' : '';
            const warnA = r.over_activity ? 'outline:2px solid #d97706;outline-offset:-2px;' : '';
            const warnL = r.over_location ? 'outline:2px solid #d97706;outline-offset:-2px;' : '';
            const c = 'border:1px solid #8a96ad;padding:1px 8px;';
            // One line: kelebihannya turun ke baris yang disembunyikan, jadi teks berhenti di kata utuh.
            const one = k => 'line-height:1.3;' + (f.layout?.[k] === 'one' ? 'max-height:1.3em;overflow:hidden;' : '');
            t += `<tr style="${bg}"><td style="${c}${r.off ? 'color:#9b1c4a;' : ''}">${r.label}</td><td style="${c}text-align:center">${r.from}</td><td style="${c}text-align:center">${r.to}</td><td style="${c}text-align:center">${r.total}</td><td style="${c}text-align:center">${esc(r.presence)}</td><td style="${c}${warnL}"><div style="${one('location')}">${esc(r.location)}</div></td><td colspan="2" style="${c}${warnA}"><div style="${one('activity')}">${esc(r.activity)}</div></td></tr>`;
        });
        t += `<tr style="font-weight:700"><td colspan="4" style="${cell}">Total Days &amp; Hours</td><td colspan="4" style="${cell}">${f.total_days} Days / ${f.total_hours} Hours</td></tr></table>
          <div style="display:flex;justify-content:space-between;margin-top:32px;font-size:13px;text-align:center"><div style="width:47%">Prepared By<br>${sig('prepared')}<b><u>${esc(f.prepared_by)}</u></b><span style="font-size:12px;display:block;margin-top:3px">${esc(f.prepared_title)}</span></div><div style="width:47%">Approved By<br>${sig('approved')}<b><u>${esc(f.approved_by)}</u></b><span style="font-size:12px;display:block;margin-top:3px">${esc(f.approved_title)}</span></div></div>`;
        const mark = ['DATA', 'CONFIDENTIAL', 'TIMESHEET', 'From', 'ECLECTIC', 'CONSULTING'].map(w => `<div>${w}</div>`).join('');
        $('tsrPreview').innerHTML = `<div style="position:relative;min-width:1000px">${t}<div aria-hidden="true" style="position:absolute;inset:0;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:3vw;font-family:Arial,Helvetica,sans-serif;font-size:clamp(28px,6vw,92px);line-height:1;color:#000;opacity:{{ \App\Services\TimesheetFormService::WATERMARK_OPACITY }};pointer-events:none;overflow:hidden">${mark}</div></div>`;

        renderDays();
    }

    const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    const pad = (n) => String(n).padStart(2, '0');
    function periodDays() {
        const [sy, sm, sd] = state.form.range.start.split('-').map(Number), [ey, em, ed] = state.form.range.end.split('-').map(Number);
        const end = new Date(ey, em - 1, ed), days = [];
        for (let d = new Date(sy, sm - 1, sd); d <= end; d.setDate(d.getDate() + 1)) days.push(`${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`);
        return days;
    }
    function dayInfo(key) {
        const [y, m, d] = key.split('-').map(Number), weekday = new Date(y, m - 1, d).getDay();
        const holiday = (state.form.rows.find(r => r.date === key) || {}).holiday || '';
        return {off: weekday === 0 || weekday === 6 || holiday !== '', holiday, weekday: WEEKDAYS[weekday], label: `${pad(d)}/${pad(m)}/${y}`};
    }
    const addDayButton = (key) => CAN_CREATE ? `<button type="button" class="tsrAddDay" data-add="${key}" aria-label="Add entry on ${key}" title="Add entry"><i class="fas fa-plus text-xs"></i></button>` : '';
    // Nama hari tertulis di bawah tanggal, dan tombol + selalu di kolom paling kanan (baris pertama tiap hari).
    function decorate(tr, key, first) {
        const i = dayInfo(key);
        tr.dataset.day = key;
        tr.dataset.first = first ? '1' : '';
        let name = tr.querySelector('.dayName');
        if (!name) { name = document.createElement('div'); tr.cells[0].appendChild(name); }
        name.className = 'dayName text-[11px] mt-1 ' + (i.off ? 'text-red-700' : 'text-gray-500');
        name.textContent = first ? i.weekday + (i.holiday ? ' - ' + i.holiday : '') : '';
        let add = tr.querySelector('.addCell');
        if (!add) { add = document.createElement('td'); add.className = 'addCell'; tr.appendChild(add); }
        add.innerHTML = first ? addDayButton(key) : '';
    }
    function emptyRow(key) {
        const i = dayInfo(key), tr = document.createElement('tr');
        tr.className = i.off ? 'tsrOff' : '';
        tr.dataset.day = key;
        tr.dataset.empty = '1';
        tr.innerHTML = `<td class="whitespace-nowrap"><span class="cellText ${i.off ? 'text-red-800' : 'text-gray-700'}">${i.label} <span class="text-[11px] ${i.off ? 'text-red-700' : 'text-gray-500'}">${i.weekday}</span></span></td><td colspan="8" class="text-xs text-gray-400"><span class="cellText">${i.holiday ? esc(i.holiday) : (i.off ? '' : 'No entry')}</span></td><td class="addCell">${addDayButton(key)}</td>`;
        return tr;
    }
    const dayRows = (key) => [...$('tsrEntries').querySelectorAll('tbody tr')].filter(tr => tr.dataset.day === key);
    function placeRow(e, key, first) {
        const tr = entryRow(e);
        decorate(tr, key, first);
        if (dayInfo(key).off) tr.classList.add('tsrOff');
        return tr;
    }
    function renderDays() {
        const tb = $('tsrEntries').querySelector('tbody');
        tb.innerHTML = '';
        periodDays().forEach(key => {
            const list = state.entries.filter(e => e.date === key);
            if (!list.length) { tb.appendChild(emptyRow(key)); return; }
            list.forEach((e, i) => tb.appendChild(placeRow(e, key, i === 0)));
        });
    }
    // Entri baru disisipkan pada harinya.
    function addRow(key) {
        const tb = $('tsrEntries').querySelector('tbody');
        const rows = dayRows(key), placeholder = rows.find(tr => tr.dataset.empty);
        const tr = placeRow({id: null, date: key, start_time: '08:00', end_time: '17:00', presence: 'remote', location: '', description: '', status: ''}, key, !!placeholder || !rows.length);
        if (placeholder) placeholder.replaceWith(tr);
        else if (rows.length) rows[rows.length - 1].after(tr);
        else tb.appendChild(tr);
        tr._sync();
        tr.scrollIntoView({block: 'nearest'});
        tr.querySelector('[data-k=description]').focus();
    }
    function removeNewRow(tr) {
        const key = tr.dataset.day, first = tr.dataset.first === '1';
        const rest = dayRows(key).filter(x => x !== tr);
        if (!rest.length) tr.replaceWith(emptyRow(key));
        else { if (first) decorate(rest[0], key, true); tr.remove(); }
        updateBulkBar();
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
    // Memakai notifikasi umum aplikasi (kanan atas), sama dengan fitur lain.
    function toast(msg, type) {
        if (typeof window.showToast === 'function') { window.showToast(msg, type === 'error' ? 'error' : 'success', type === 'error' ? 6000 : 3500); return; }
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
        $('tsrGpsAll')?.classList.toggle('hidden', !(state?.entries || []).some(e => e.gps_latitude != null || e.gps_longitude != null || e.gps_address));
        $('tsrGpsRestoreAll')?.classList.toggle('hidden', !(state?.entries || []).some(e => e.gps_removed));
    }

    // Titik GPS perangkat: alamat (atau koordinat) yang membuka Google Maps, plus jarak dari lokasi project.
    function gpsHtml(e) {
        if (e.gps_latitude == null || e.gps_longitude == null) {
            return e.gps_removed ? `<div class="mt-1 text-[11px] text-gray-500">GPS removed${CAN_EDIT && e.id ? ' <button type="button" class="bGpsRestore text-blue-600 hover:underline">Undo (restore GPS)</button>' : ''}</div>` : '';
        }
        const lat = Number(e.gps_latitude), lng = Number(e.gps_longitude);
        const text = !SETTINGS.gps_city_daily ? 'View on map' : e.gps_address || `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
        const acc = e.gps_accuracy != null ? ` (±${Math.round(e.gps_accuracy)} m)` : '';
        let dist = '';
        if (e.project_latitude != null && e.project_longitude != null) {
            const rad = d => d * Math.PI / 180, pLat = Number(e.project_latitude), pLng = Number(e.project_longitude);
            const a = Math.sin(rad(pLat - lat) / 2) ** 2 + Math.cos(rad(lat)) * Math.cos(rad(pLat)) * Math.sin(rad(pLng - lng) / 2) ** 2;
            const m = 12742000 * Math.asin(Math.sqrt(a));
            dist = `<div class="text-[11px] text-gray-500">${m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(1) + ' km'} from project location</div>`;
        }
        return `<a href="https://www.google.com/maps?q=${lat},${lng}" target="_blank" rel="noopener noreferrer" class="mt-1 flex items-start gap-1 text-xs text-blue-600 hover:underline" style="max-width:220px" title="${esc(text + acc)}"><i class="fas fa-map-marker-alt mt-0.5"></i><span>${esc(text)}</span></a>${dist}${CAN_EDIT && e.id ? '<button type="button" class="bGps block text-[11px] text-red-600 hover:underline">Remove GPS</button>' : ''}`;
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
          <td><input type="date" class="${inCls}" data-k="date" value="${e.date || ''}" min="${f.range.start}" max="${f.range.end}" ${dis}></td>
          <td><input type="time" class="${inCls}" data-k="start_time" value="${e.start_time || ''}" ${dis}></td>
          <td><input type="time" class="${inCls}" data-k="end_time" value="${e.end_time || ''}" ${dis}></td>
          <td class="text-xs text-gray-600 tabular-nums whitespace-nowrap"><span class="cellText"><span class="dur"></span></span></td>
          <td><select class="${inCls}" data-k="presence" ${dis}>${['onsite', 'remote'].concat(e.presence === 'hybrid' ? ['hybrid'] : []).map(p => `<option value="${p}" ${e.presence === p ? 'selected' : ''}>${p === 'onsite' ? 'On-site' : p[0].toUpperCase() + p.slice(1)}</option>`).join('')}</select></td>
          <td><input type="text" class="${inCls}" data-k="location" value="${esc(e.location)}" ${dis}><span class="cL"></span>${gpsHtml(e)}</td>
          <td><textarea rows="2" class="${inCls}" data-k="description" ${dis}>${esc(e.description)}</textarea><span class="cA"></span></td>
          <td style="padding-top:16px"><span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${STATUS_CLS[e.status || 'new'] || STATUS_CLS.draft}">${esc(e.status || 'new')}</span><div class="dirtyTag text-[10px] text-amber-600 mt-1 hidden">Unsaved</div><div class="rowErr text-[10px] text-red-600 mt-1 hidden"></div></td>
          <td class="whitespace-nowrap">${canSave ? '<button type="button" class="bSave rowBtn text-xs px-2 rounded bg-blue-600 text-white disabled:opacity-40 disabled:cursor-not-allowed" title="Save only this row">Save</button> ' : ''}${isNew ? '' : '<button type="button" class="bUndo rowBtn text-xs px-2 rounded border border-gray-300 text-gray-600 hidden">Undo</button> '}${(CAN_DELETE || isNew) ? '<button type="button" class="bDel rowBtn text-xs px-2 rounded border border-red-300 text-red-600">' + (isNew ? 'Remove' : 'Delete') + '</button>' : ''}</td>`;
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
        const applyLocation = locationRule(tr, f);
        tr.querySelector('[data-k=presence]').addEventListener('change', () => { applyLocation(); sync(); });
        tr.querySelectorAll('[data-k]').forEach(el => { el.addEventListener('input', sync); el.addEventListener('change', sync); });
        tr.querySelector('.bSave')?.addEventListener('click', () => askReason([tr], 'save'));
        tr.querySelector('.bUndo')?.addEventListener('click', () => { FIELDS.forEach(k => { tr.querySelector(`[data-k=${k}]`).value = tr._orig[k]; }); applyLocation(); tr.querySelectorAll('[data-k]').forEach(el => el.dispatchEvent(new Event('input'))); });
        applyLocation();
        tr.querySelector('.bGps')?.addEventListener('click', async () => { if (await guardUnsaved()) askReason([tr], 'gps'); });
        tr.querySelector('.bGpsRestore')?.addEventListener('click', async () => { if (await guardUnsaved()) askReason([tr], 'restoregps'); });
        tr.querySelector('.bDel')?.addEventListener('click', async () => { if (!e.id) { removeNewRow(tr); return; } if (await guardUnsaved()) askReason([tr], 'delete'); });
        return tr;
    }

    // Location mengikuti Presence, sama dengan form isi timesheet: Remote memilih dari daftar,
    // On-site terisi Location Name project dan boleh diganti reviewer. Nilai tersimpan dipertahankan selama Presence tetap.
    const REMOTE_LOCATIONS = @json(\App\Services\TimesheetFormService::REMOTE_LOCATIONS);
    function locationRule(tr, f) {
        const input = tr.querySelector('[data-k=location]'), presence = tr.querySelector('[data-k=presence]');
        const counterEl = input.nextElementSibling, building = f.project_location || ''; // penghitung karakter
        const select = document.createElement('select');
        select.className = input.className;
        select.disabled = input.disabled;
        select.addEventListener('change', () => { input.value = select.value; input.dispatchEvent(new Event('input')); });
        const useProject = document.createElement('button');
        useProject.type = 'button';
        useProject.className = 'text-[10px] text-blue-600 underline';
        useProject.textContent = 'Use project location';
        useProject.addEventListener('click', () => { input.value = building; input.dispatchEvent(new Event('input')); });
        const toggleUseProject = () => { useProject.hidden = !(presence.value === 'onsite' && building !== '' && !input.disabled && input.value !== building); };
        input.addEventListener('input', toggleUseProject);
        // Dibungkus, karena select-enhance.js membuat tampilan dropdown di samping <select>.
        const holder = document.createElement('div');
        holder.appendChild(select);
        input.after(holder, useProject);

        return () => {
            const mode = presence.value;
            const saved = mode === tr._orig.presence ? tr._orig.location : '';
            const remote = mode === 'remote', onsite = mode === 'onsite' && building !== '';
            if (remote) {
                const list = REMOTE_LOCATIONS.concat(saved && !REMOTE_LOCATIONS.includes(saved) ? [saved] : []);
                const current = list.includes(input.value) ? input.value : saved;
                select.innerHTML = ['', ...list].map(v => `<option value="${esc(v)}">${v ? esc(v) : 'Select...'}</option>`).join('');
                select.value = current;
                input.value = current;
            } else if (onsite) {
                input.value = saved || building;
            } else if (input.hidden) {
                input.value = saved;
            }
            input.hidden = remote;
            holder.hidden = !remote;
            counterEl.hidden = remote;
            input.dispatchEvent(new Event('input'));
        };
    }

    // Hapus dan Remove GPS memuat ulang halaman; perubahan yang belum disimpan ikut hilang, jadi tanya dulu.
    const guardUnsaved = async () => !anyDirty() || askConfirm({title: 'Unsaved changes will be lost', html: 'This action reloads the entries, so your unsaved changes on this page are dropped. Continue?', okText: 'Continue', danger: true});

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
        $('tsrReasonTitle').textContent = kind === 'restoregps' ? 'Restore GPS location' : kind === 'restoregpsall' ? 'Restore all GPS locations' : kind === 'gpsall' ? 'Remove all GPS locations' : kind === 'gps' ? 'Remove GPS location' : kind === 'delete' ? 'Confirm delete' : kind === 'bulk' ? `Confirm save of ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Confirm new entry' : 'Confirm save';
        const ok = $('tsrReasonOk');
        ok.textContent = kind === 'restoregps' ? 'Restore GPS' : kind === 'restoregpsall' ? 'Restore all GPS' : kind === 'gpsall' ? 'Remove all GPS' : kind === 'gps' ? 'Remove GPS' : kind === 'delete' ? 'Delete entry' : kind === 'bulk' ? `Save ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Add entry' : 'Save entry';
        ok.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (kind === 'delete' || kind === 'gps' || kind === 'gpsall' ? 'bg-red-600' : 'bg-blue-600');
        const approved = !['delete', 'gps', 'gpsall', 'restoregps', 'restoregpsall'].includes(kind) && rows.some(tr => tr.dataset.id && tr.dataset.status === 'approved');
        $('tsrModeWrap').classList.toggle('hidden', !approved);
        $('tsrMode').value = SETTINGS.approved_edit;
        const diff = $('tsrDiff');
        if (kind === 'restoregps') {
            diff.innerHTML = `<div>The GPS point of <b>${esc(rows[0]._orig.date)}</b> that was removed will be restored. Signatures of this period are removed too.</div>`;
        } else if (kind === 'restoregpsall') {
            const n = (state.entries || []).filter(x => x.gps_removed).length;
            diff.innerHTML = `<div>The removed GPS point of <b>${n}</b> ${n === 1 ? 'entry' : 'entries'} will be restored. Signatures of this period are removed too.</div>`;
        } else if (kind === 'gpsall') {
            const n = (state.entries || []).filter(x => x.gps_latitude != null || x.gps_longitude != null || x.gps_address).length;
            diff.innerHTML = `<div>The GPS point of <b>${n}</b> ${n === 1 ? 'entry' : 'entries'} in this period will be removed, so no city appears on the form. Signatures of this period are removed too.</div>`;
        } else if (kind === 'gps') {
            diff.innerHTML = `<div>The GPS point of <b>${esc(rows[0]._orig.date)}</b> will be removed, so its city no longer appears on the form. Signatures of this period are removed too.</div>`;
        } else if (kind === 'delete') {
            const o = rows[0]._orig;
            diff.innerHTML = `<div><span class="font-semibold text-red-700">This entry will be deleted:</span> ${esc(o.date)} ${esc(o.start_time)}-${esc(o.end_time)} ${esc((o.description || '').slice(0, 80))}</div>`;
        } else {
            diff.innerHTML = rows.map(rowSummary).join('');
        }
        diff.classList.remove('hidden');
        diff.style.maxHeight = '180px'; diff.style.overflowY = 'auto';
        // Alasan dan dialog bisa dimatikan di Settings untuk koreksi per entri.
        // Simpan massal dan hapus semua GPS selalu wajib alasan; entri approved tetap menampilkan dialog (pilihan approval ulang).
        const needReason = reasonOn(kind);
        $('tsrPresets').classList.toggle('hidden', !needReason);
        $('tsrReason').classList.toggle('hidden', !needReason);
        if (!needReason && !approved && !SETTINGS.require_confirm) { confirmReason(); return; }
        $('tsrReasonModal').classList.remove('hidden');
        if (needReason) $('tsrReason').focus(); else $('tsrReasonOk').focus();
    }
    const reasonOn = (kind) => kind === 'bulk' || kind === 'gpsall' || kind === 'restoregpsall' || !!SETTINGS.require_reason;
    async function confirmReason() {
        const {rows, kind} = pending;
        const reasonRequired = reasonOn(kind);
        const reason = reasonRequired ? $('tsrReason').value.trim() : undefined; // tanpa alasan: tidak dikirim
        if (reasonRequired && reason.length < 3) { showErr('Please write a reason (at least 3 characters).'); return; }
        const ok = $('tsrReasonOk');
        if (ok.disabled) return; // klik ganda tidak mengirim dua kali
        const label = ok.textContent;
        ok.disabled = true;
        ok.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>' + ({delete: 'Deleting...', gps: 'Removing...', gpsall: 'Removing...', restoregps: 'Restoring...', restoregpsall: 'Restoring...'}[kind] || 'Saving...');
        $('tsrReasonCancel').disabled = true;
        const mode = $('tsrMode').value;
        const item = (tr) => ({id: tr.dataset.id || null, date: rowVal(tr, 'date'), start_time: rowVal(tr, 'start_time'), end_time: rowVal(tr, 'end_time'), presence: rowVal(tr, 'presence'), location: rowVal(tr, 'location'), description: rowVal(tr, 'description'),
            approved_edit: tr.dataset.status === 'approved' ? mode : undefined});
        let msg = '';
        try {
            if (kind === 'gpsall') {
                const j = await post('/gps/delete-all', Object.assign({reason}, scope()));
                msg = `GPS location removed from ${j.count} ${j.count === 1 ? 'entry' : 'entries'}`;
            } else if (kind === 'restoregps') {
                await post('/entry/' + rows[0].dataset.id + '/gps/restore', {reason, employee_id: current.employee_id, project_id: current.project_id});
                msg = 'GPS location restored';
            } else if (kind === 'restoregpsall') {
                const j = await post('/gps/restore-all', Object.assign({reason}, scope()));
                msg = `GPS location restored for ${j.count} ${j.count === 1 ? 'entry' : 'entries'}`;
            } else if (kind === 'gps') {
                await post('/entry/' + rows[0].dataset.id + '/gps/delete', {reason, employee_id: current.employee_id, project_id: current.project_id});
                msg = 'GPS location removed';
            } else if (kind === 'delete') {
                await post('/entry/' + rows[0].dataset.id + '/delete', {reason, employee_id: current.employee_id, project_id: current.project_id});
                msg = 'Entry deleted';
            } else if (kind === 'bulk') {
                const j = await post('/entries/bulk', Object.assign({reason, items: rows.map(item)}, scope()));
                msg = `${j.count} ${j.count === 1 ? 'entry' : 'entries'} saved`;
            } else {
                const wasNew = !rows[0].dataset.id;
                await post('/entry', Object.assign(item(rows[0]), scope(), {reason}));
                msg = wasNew ? 'Entry added' : 'Entry saved';
            }
        } catch (err) {
            if ($('tsrReasonModal').classList.contains('hidden')) toast(err.message, 'error'); else showErr(err.message); // tanpa dialog: pesan lewat notifikasi
            if (err.row !== undefined && err.row !== null && rows[err.row]) {
                const tr = rows[err.row]; const el = tr.querySelector('.rowErr');
                el.textContent = err.message.replace(/^Row \d+: /, '').replace(/ Nothing was saved\.$/, ''); el.classList.remove('hidden');
                tr.classList.add('bg-red-50');
            }
            ok.disabled = false; ok.textContent = label; $('tsrReasonCancel').disabled = false;
            return;
        }
        // Berhasil: jendela langsung ditutup dan pesan tampil, baris dimuat ulang di belakang.
        $('tsrReasonModal').classList.add('hidden');
        ok.disabled = false; ok.textContent = label; $('tsrReasonCancel').disabled = false;
        toast(msg);
        rows.forEach(tr => tr.classList.add('opacity-50'));
        await loadDetail();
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
        if ($('tsr').closest('.hidden')) return;
        if (ev.state?.tsr) { openDetail(ev.state.tsr, false); return; }
        if ($('tsrBody').classList.contains('hidden')) return;
        $('tsrReasonModal').classList.add('hidden');
        const row = {...current, name: $('dTitle').textContent.replace(/ \([^()]*\)$/, ''), eci: ($('dTitle').textContent.match(/\(([^()]*)\)$/) || [])[1] || '', project: $('dSub').textContent};
        if (!(await confirmLeave())) { history.pushState({tsr: row}, ''); return; }
        closeDetail();
    });
    $('dPeriod').addEventListener('change', async () => { if (!(await confirmLeave())) { setSelect('dPeriod', current.year + '-' + current.month); return; } const [y, m] = $('dPeriod').value.split('-'); current.year = +y; current.month = +m; if (history.state?.tsr) history.replaceState({tsr: {...history.state.tsr, year: +y, month: +m}}, ''); loadDetail(); });
    $('tsrReasonCancel').addEventListener('click', () => $('tsrReasonModal').classList.add('hidden'));
    $('tsrReasonOk').addEventListener('click', confirmReason);
    $('tsrSaveAll').addEventListener('click', () => { const rows = dirtyRows(); if (rows.length) askReason(rows, 'bulk'); });
    $('tsrDiscardAll').addEventListener('click', async () => {
        if (await askConfirm({title: 'Discard all changes?', html: `${dirtyRows().length} unsaved change(s) will be dropped and the rows return to their saved values.`, okText: 'Discard', danger: true})) { await loadDetail(); toast('Changes discarded'); }
    });
    $('tsrGpsRestoreAll')?.addEventListener('click', async () => { if (await guardUnsaved()) askReason([], 'restoregpsall'); });
    $('tsrGpsAll')?.addEventListener('click', async () => { if (await guardUnsaved()) askReason([], 'gpsall'); });
    $('tsrAdd')?.addEventListener('click', () => addRow(state.form.range.start));
    $('tsrEntries').addEventListener('click', ev => { const b = ev.target.closest('[data-add]'); if (b) addRow(b.dataset.add); });

    // Export: konfirmasi dulu, unduh lewat fetch supaya keberhasilan atau kegagalannya bisa diberitahukan.
    async function doExport(type) {
        const print = type === 'print';
        const label = type === 'excel' ? 'Excel' : 'PDF';
        const f = state.form, st = f.statuses.length ? f.statuses.join(', ') : 'no entries';
        if (anyDirty() && !(await askConfirm({title: print ? 'Unsaved changes are not printed' : 'Unsaved changes are not exported', html: print ? 'The print contains saved data only. Save your changes first, or print anyway.' : 'The file contains saved data only. Save your changes first, or export anyway.', okText: print ? 'Print anyway' : 'Export anyway'}))) return;
        const missing = [['prepared', 'Prepared By', f.prepared_by], ['approved', 'Approved By', f.approved_by]].filter(([k]) => !f.signatures[k].signed);
        const warn = missing.length ? `<div class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900"><p>This timesheet has not been signed by:</p><ul class="list-disc pl-5 my-2 space-y-1">${missing.map(([k, l, n]) => `<li><b>${l}</b>: ${esc(n || 'no approver')} (${esc(f.signatures[k].reason_text)})</li>`).join('')}</ul><p>The corresponding signature box will be left blank. Are you sure you want to proceed with the ${print ? 'print' : 'export'}?</p></div>` : '';
        const ok = await askConfirm({title: missing.length ? 'Signature not yet available' : (print ? 'Print PDF?' : `Export ${label}?`), okText: missing.length ? (print ? 'Proceed with print' : 'Proceed with export') : (print ? 'Print' : `Export ${label}`),
            html: warn + (print ? '' : `<label class="block mb-3 text-xs font-medium text-gray-600" for="tsrFileName">File name<span class="mt-1 flex items-center gap-2"><input id="tsrFileName" type="text" maxlength="150" value="${esc(f.file_name)}" class="w-full min-w-0 rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900"><span class="text-gray-500">.${type === 'excel' ? 'xlsx' : 'pdf'}</span></span></label>`) + `<div><b>${esc($('dTitle').textContent)}</b></div><div class="text-gray-500 text-xs">${esc($('dSub').textContent)}</div><div class="mt-2 text-xs">Period ${esc(f.header.period)}. ${f.total_days} days, ${f.total_hours} hours.</div><div class="mt-1 text-xs text-gray-500">Entries of every status are included (${esc(st)}).</div>`});
        if (!ok) return;
        const btn = $(print ? 'tsrPrint' : (type === 'excel' ? 'tsrXlsx' : 'tsrPdf')); btn.disabled = true;
        try {
            const fileName = print ? '' : $('tsrFileName').value.trim();
            const r = await fetch(base + '/export/' + (print ? 'pdf' : type) + '?' + new URLSearchParams({...scope(), file_name: fileName}), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            const ct = r.headers.get('content-type') || '';
            if (!r.ok || ct.includes('json') || ct.includes('html')) {
                let msg = 'Export failed (' + r.status + ').';
                try { msg = (await r.json()).message || msg; } catch (e) { /* bukan JSON */ }
                throw new Error(msg);
            }
            if (print) { window.tsPrintPdf(await r.blob()); return; }
            const cd = r.headers.get('content-disposition') || '';
            // filename* (UTF-8) didahulukan supaya huruf non-ASCII pada nama pilihan tidak hilang.
            const name = (/filename\*=(?:UTF-8'')?([^;]+)/i.exec(cd) || /filename="?([^";]+)"?/i.exec(cd) || [])[1] || ('timesheet.' + (type === 'excel' ? 'xlsx' : 'pdf'));
            const url = URL.createObjectURL(await r.blob());
            const a = document.createElement('a'); a.href = url; a.download = decodeURIComponent(name); document.body.appendChild(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
            toast(`${label} exported: ${decodeURIComponent(name)}`);
        } catch (err) { toast(err.message, 'error'); } finally { btn.disabled = false; }
    }
    /* ===================== TANDA TANGAN ===================== */
    async function generateSignature() {
        if (anyDirty()) { toast('Save your changes first, then generate the signature.', 'error'); return; }
        const f = state.form;
        const ok = await askConfirm({title: 'Generate signature?', okText: 'Generate', html: `<div>The signatures are taken from the employee master data:</div><ul class="list-disc pl-5 mt-2 space-y-1"><li><b>Prepared By</b>: ${esc($('dTitle').textContent)}</li><li><b>Approved By</b>: ${esc(f.approved_by || 'nobody')}</li></ul><div class="mt-2 text-xs text-gray-500">Your name is recorded as the one who generated them. They become invalid when the timesheet changes.</div>`});
        if (!ok) return;
        try {
            const j = await post('/signature', scope());
            const skipped = Object.entries(j.skipped || {});
            await loadDetail();
            if (skipped.length) toast(skipped.map(([k, m]) => (k === 'prepared' ? 'Prepared By: ' : 'Approved By: ') + m).join(' '), 'error');
            else toast(j.done.length ? 'Signature generated' : 'Already signed');
        } catch (err) { toast(err.message, 'error'); }
    }
    async function removeSignature() {
        if (!(await askConfirm({title: 'Remove signature?', okText: 'Remove', danger: true, html: 'Removes both signatures from the form of this period.'}))) return;
        try {
            const j = await post('/signature/delete', scope());
            await loadDetail();
            toast(j.count ? 'Signature removed' : 'No signature to remove');
        } catch (err) { toast(err.message, 'error'); }
    }
    $('tsrSign')?.addEventListener('click', generateSignature);
    $('tsrUnsign')?.addEventListener('click', removeSignature);

    $('tsrXlsx')?.addEventListener('click', () => doExport('excel'));
    $('tsrPdf')?.addEventListener('click', () => doExport('pdf'));
    $('tsrPrint')?.addEventListener('click', () => doExport('print'));
    /* ===================== PENGATURAN ===================== */
    const sm = $('tsrSettingsModal');
    if (sm) {
        const GPS_CITY = [['setGpsDaily', 'gps_city_daily'], ['setGpsPreview', 'gps_city_preview'], ['setGpsExport', 'gps_city_export']];
        $('tsrSettingsBtn').addEventListener('click', () => {
            $('setAct').value = SETTINGS.limit_activity; $('setLoc').value = SETTINGS.limit_location; setSelect('setMode', SETTINGS.approved_edit); $('setClosed').checked = !!SETTINGS.allow_closed_period; $('setFbTitle').value = SETTINGS.approver_fallback_title || '';
            setSelect('setSource', SETTINGS.approver_source);
            setSelect('setLayAct', SETTINGS.layout_activity); setSelect('setLayLoc', SETTINGS.layout_location); $('setEnfAct').checked = !!SETTINGS.enforce_activity; $('setEnfLoc').checked = !!SETTINGS.enforce_location;
            GPS_CITY.forEach(([id, k]) => { $(id).checked = !!SETTINGS[k]; });
            $('setReqReason').checked = !!SETTINGS.require_reason; $('setReqConfirm').checked = !!SETTINGS.require_confirm;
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
        // Kotak cari sekaligus dropdown. load(q) mengembalikan daftar label yang ditampilkan.
        function combo(id, load) {
            const input = $(id), list = $(id + 'List');
            let timer, seq = 0;
            const close = () => { list.classList.add('hidden'); input.setAttribute('aria-expanded', 'false'); };
            const open = async (q) => {
                const mine = ++seq, labels = await load(q);
                if (mine !== seq || document.activeElement !== input) return;
                list.innerHTML = labels.length
                    ? labels.map(l => `<button type="button" role="option" class="w-full text-left px-3 py-2 text-sm text-gray-700 hover:bg-gray-100 focus:bg-gray-100">${esc(l)}</button>`).join('')
                    : '<p class="px-3 py-2 text-sm text-gray-400">No results</p>';
                list.classList.remove('hidden'); input.setAttribute('aria-expanded', 'true'); list.scrollIntoView({block: 'nearest'});
            };
            input.addEventListener('focus', () => { input.select(); open(''); });
            input.addEventListener('click', () => open(''));
            input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => open(input.value.trim()), 250); });
            input.addEventListener('keydown', ev => {
                if (ev.code === 'Escape') close();
                if (ev.code === 'Enter' || ev.code === 'ArrowDown') { ev.preventDefault(); const first = list.querySelector('[role=option]'); if (first) ev.code === 'Enter' ? first.click() : first.focus(); }
            });
            list.addEventListener('mousedown', ev => ev.preventDefault());
            list.addEventListener('keydown', ev => {
                const next = ev.code === 'ArrowDown' ? ev.target.nextElementSibling : ev.code === 'ArrowUp' ? ev.target.previousElementSibling || input : null;
                if (next) { ev.preventDefault(); next.focus(); }
            });
            list.addEventListener('click', ev => { const o = ev.target.closest('[role=option]'); if (!o) return; input.value = o.textContent; close(); });
            input.parentElement.addEventListener('focusout', ev => { if (!input.parentElement.contains(ev.relatedTarget)) close(); });
        }
        combo('setFbSearch', async q => {
            const j = await get('/employee-search', {q});
            return (j.data || []).map(e => { fbMap[e.label] = e.employee_id; return e.label; });
        });
        const ROLES = @json(collect(['Project Manager'])->merge($roleOptions ?? [])->unique()->values());
        combo('setFbTitle', async q => ROLES.filter(r => r.toLowerCase().includes(q.toLowerCase())));
        $('setSave').addEventListener('click', async () => {
            const lbl = $('setFbSearch').value.trim();
            const id = lbl === '' ? '' : (fbMap[lbl] || (lbl === savedPm ? fbId : null));
            if (id === null) { const el = $('setErr'); el.textContent = 'Choose the default PM from the list.'; el.classList.remove('hidden'); return; }
            try {
                const j = await post('/settings', {layout_activity: $('setLayAct').value, layout_location: $('setLayLoc').value, enforce_activity: $('setEnfAct').checked, enforce_location: $('setEnfLoc').checked, limit_activity: +$('setAct').value, limit_location: +$('setLoc').value, approved_edit: $('setMode').value, allow_closed_period: $('setClosed').checked, approver_source: $('setSource').value, approver_fallback_employee_id: id || null, approver_fallback_title: $('setFbTitle').value.trim(), ...Object.fromEntries(GPS_CITY.map(([id, k]) => [k, $(id).checked])), require_reason: $('setReqReason').checked, require_confirm: $('setReqConfirm').checked});
                SETTINGS = j.settings; fbId = SETTINGS.approver_fallback_employee_id; savedPm = lbl; sm.classList.add('hidden'); toast('Settings saved');
                // Detail yang terbuka langsung mengikuti pengaturan, kecuali ada isian yang belum disimpan.
                if (!$('tsrBody').classList.contains('hidden') && !anyDirty()) loadDetail();
            } catch (err) { const el = $('setErr'); el.textContent = err.message; el.classList.remove('hidden'); }
        });
    }

    if (typeof initCustomDropdowns === 'function') initCustomDropdowns();
    loadProjects();
    if (history.state?.tsr) openDetail(history.state.tsr, false);  // muat ulang halaman saat di detail
    else loadList();
})();
</script>
@endif

@if($canSupport)
<div id="tsrPaneSupport" class="{{ $canProject ? 'hidden' : '' }}">
    @include('calendar.partials.timesheet-review-support')
</div>
@endif

@if($canProject && $canSupport)
<script>
(function () {
    const tabs = document.querySelectorAll('.tsrTab');
    function show(name, keepState) {
        document.getElementById('tsrPaneProject').classList.toggle('hidden', name !== 'project');
        document.getElementById('tsrPaneSupport').classList.toggle('hidden', name !== 'support');
        tabs.forEach(t => {
            const on = t.dataset.tab === name;
            t.setAttribute('aria-selected', on);
        });
        if (name === 'support' && window.tssActivate) window.tssActivate();
        if (!keepState) history.replaceState(null, '', name === 'support' ? '#support' : location.pathname + location.search);
    }
    tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
    if (location.hash === '#support') show('support', true);
})();
</script>
@endif
@endsection
