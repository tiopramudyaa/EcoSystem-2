{{-- Tab Support pada Timesheet Review: daftar, pratinjau form, tanda tangan, export, Settings. Skrip memakai awalan "tss" supaya tidak bentrok dengan tab Project. --}}
<style>
#tss .tssView, #tss .tssPres { color:#4b5563; background:transparent; }
#tss .tssView[aria-selected="true"], #tss .tssPres.on { background: var(--primary-color); color:#fff; }
#tss .tssPrimary { background: var(--primary-color); color:#fff; }
#tss .tssPrimary:disabled { opacity:.5; }
#tss .tssDayWk:not(.bg-amber-50):not(.bg-red-50) { background:#fdf1f1; }
#tss .tsGrid { table-layout:fixed; border-collapse:separate; border-spacing:0; }
#tss .tsGrid th { position:sticky; top:0; z-index:5; background:#f9fafb; text-align:left; font-size:11px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; padding:10px 8px; border-bottom:1px solid #e5e7eb; }
#tss .tsGrid td { vertical-align:top; padding:10px 8px; border-bottom:1px solid #dde3ea; }
#tss .tsGrid tbody td:first-child { padding-left:12px; }
#tss .tsGrid tbody tr[data-empty] td { padding-top:4px; padding-bottom:4px; }
#tss .tsGrid tbody tr[data-empty]:not(.tssDayWk) td { background:#f7f8fa; }
#tss .tsGrid input, #tss .tsGrid .se-btn { height:36px !important; min-height:36px; box-sizing:border-box; }
#tss .tsGrid textarea { height:52px; min-height:36px; box-sizing:border-box; resize:vertical; }
#tss .tsGrid .cellText { display:block; line-height:36px; }
#tss .tsGrid .rowBtn { height:32px; margin-top:2px; }
#tss .tsGrid .addCell { text-align:center; padding-left:0; padding-right:0; }
#tss .tsScroll { overflow:auto; max-height:calc(100vh - 190px); border:1px solid #e5e7eb; border-radius:10px; }
#tss .tssAdd { margin-top:2px; width:32px; height:32px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center; background:#fff; border:1px solid #d1d5db; color: var(--primary-color); }
#tss .tssAdd:hover { background: var(--primary-color); border-color: var(--primary-color); color:#fff; }
</style>
<div class="space-y-5" id="tss" data-url="{{ url('/calendar/timesheet-review/support') }}">

{{-- ===================== DAFTAR ===================== --}}
<div id="tssList">
    <div class="bg-white rounded-xl border border-gray-200">
        <div class="px-4 py-3 border-b border-gray-100 space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1" style="min-width:240px">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
                    <input type="search" id="tssQ" placeholder="Search employee, ECI, or ticket number" aria-label="Search support timesheets" autocomplete="off" class="w-full pl-9 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                </div>
                <select id="tssPeriod" aria-label="Period" class="border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white" style="width:260px">
                    <option value="all">All periods (last 12)</option>
                    @foreach($periods as $p)
                        <option value="{{ $p['year'] }}-{{ sprintf('%02d', $p['month']) }}">{{ $p['label'] }}</option>
                    @endforeach
                </select>
    @if($support['canSettings'] ?? false)
                    <button type="button" id="tssSettingsBtn" class="inline-flex items-center gap-2 px-3 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-sliders-h"></i> Settings</button>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-gray-500">Status</span>
                <div class="flex flex-wrap gap-1" id="tssStatusBar" role="group" aria-label="Filter by status of entries">
                    @foreach(['' => 'All', 'draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                        <button type="button" data-status="{{ $value }}" aria-pressed="{{ $value === '' ? 'true' : 'false' }}" class="px-3 py-1 rounded-full border border-gray-200 text-xs text-gray-600 hover:bg-gray-50">{{ $label }}</button>
                    @endforeach
                </div>
                <button type="button" id="tssReset" class="hidden ml-auto inline-flex items-center gap-1 px-2.5 py-1 text-xs text-red-700 hover:underline"><i class="fas fa-times text-[10px]"></i> Reset filters</button>
            </div>
        </div>
        <div class="overflow-auto" style="max-height: calc(100vh - 340px); min-height: 220px;">
            <table class="w-full text-sm border-collapse" style="min-width:900px">
                <thead class="sticky top-0 z-10 bg-gray-50">
                    <tr>
                        @foreach(['name' => 'Employee', 'period' => 'Period', 'tickets' => 'Tickets', 'days' => 'Days', 'hours' => 'Hours'] as $key => $label)
                            <th class="p-0 border-b border-gray-200 bg-gray-50"><button type="button" data-sort="{{ $key }}" class="tssSort w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest text-left whitespace-nowrap">{{ $label }} <span class="tssSortIco text-gray-300">&#8597;</span></button></th>
                        @endforeach
                        <th class="px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest border-b border-gray-200 bg-gray-50 whitespace-nowrap">Status of entries</th>
                        <th class="p-0 border-b border-gray-200 bg-gray-50"><button type="button" data-sort="updated" class="tssSort w-full px-3 py-2.5 text-[11px] font-semibold text-gray-500 uppercase tracking-widest text-left whitespace-nowrap">Last updated <span class="tssSortIco text-gray-300">&#8597;</span></button></th>
                        <th class="border-b border-gray-200 bg-gray-50" style="min-width:90px"><span class="sr-only">Action</span></th>
                    </tr>
                </thead>
                <tbody id="tssBody"><tr><td colspan="8" class="py-10 text-center text-gray-500">Loading...</td></tr></tbody>
            </table>
        </div>
        <div class="flex items-center justify-between flex-wrap gap-2 px-4 py-2.5 border-t border-gray-100">
            <span class="text-xs text-gray-500" aria-live="polite" id="tssCount">Loading...</span>
            <div class="flex items-center gap-2">
                <label class="text-xs text-gray-500" for="tssPer">Rows</label>
                <select id="tssPer" class="border border-gray-200 rounded-lg px-2 py-1 text-xs text-gray-600"><option>10</option><option selected>25</option><option>50</option></select>
                <button type="button" id="tssPrev" class="px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-600 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-40">Previous</button>
                <span class="text-xs text-gray-500" id="tssPage"></span>
                <button type="button" id="tssNext" class="px-2.5 py-1.5 rounded-lg text-xs font-medium text-gray-600 bg-white border border-gray-200 hover:bg-gray-50 disabled:opacity-40">Next</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================== DETAIL: PRATINJAU FORM ===================== --}}
<div id="tssDetail" class="hidden space-y-4">
    <div class="bg-white rounded-xl border border-gray-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <button type="button" id="tssBack" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm font-medium text-gray-700"><i class="fas fa-arrow-left mr-1"></i>Back to list</button>
            <div class="min-w-0">
                <div class="font-bold text-gray-900 truncate" id="tssTitle"></div>
                <div class="text-xs text-gray-500 truncate" id="tssSub"></div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="text-xs font-semibold text-gray-600" for="tssDPeriod">Period</label>
            <select id="tssDPeriod" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm" style="width:270px;max-width:100%">
                @foreach($periods as $p)
                    <option value="{{ $p['year'] }}-{{ $p['month'] }}">{{ $p['label'] }}</option>
                @endforeach
            </select>
            @if($support['canSign'] ?? false)
                <button type="button" id="tssSign" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-sm font-medium"><i class="fas fa-signature mr-1"></i>Generate signature</button>
                <button type="button" id="tssUnsign" class="px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium">Remove signature</button>
            @endif
            @if($support['canExport'] ?? false)
                <button type="button" id="tssXlsx" class="tssFixed px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#16a34a;color:#15803d;background:#fff"><i class="fas fa-file-excel mr-1" style="color:#16a34a"></i>Excel</button>
                <button type="button" id="tssPdf" class="tssFixed px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#dc2626;color:#b91c1c;background:#fff"><i class="fas fa-file-pdf mr-1" style="color:#dc2626"></i>PDF</button>
                <button type="button" id="tssPrint" class="tssFixed px-3 py-1.5 rounded-lg border text-sm font-medium" style="border-color:#4b5563;color:#374151;background:#fff"><i class="fas fa-print mr-1" style="color:#4b5563"></i>Print</button>
            @endif
        </div>
    </div>

    <div id="tssWarn" class="hidden rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm text-amber-800"></div>
    <div id="tssSigNote" class="hidden rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-700"></div>


    {{-- Pilihan tampilan --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-lg border border-gray-300 bg-white p-0.5" role="tablist" aria-label="Detail view">
            <button type="button" role="tab" data-view="daily" aria-selected="true" class="tssView px-4 py-1.5 rounded-md text-sm font-medium"><i class="fas fa-calendar-day mr-1.5"></i>Daily review</button>
            <button type="button" role="tab" data-view="form" aria-selected="false" class="tssView px-4 py-1.5 rounded-md text-sm font-medium"><i class="fas fa-file-alt mr-1.5"></i>Form preview</button>
        </div>
        <div id="tssChips" class="flex flex-wrap items-center gap-2 text-xs"></div>
    </div>

    {{-- Tinjauan harian: hanya hari yang punya entri, diubah langsung di baris --}}
    <div id="tssDailyView" class="bg-white rounded-xl border border-gray-200 p-4 overflow-x-auto">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold text-gray-800">Daily review</h2>
            @if($support['canCreate'] ?? false)<button type="button" id="tssAddEntry" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium"><i class="fas fa-plus mr-1"></i>Add entry</button>@endif
        </div>
        <div id="tssBulkBar" class="hidden sticky top-0 z-20 mb-3 flex items-center justify-between gap-3 flex-wrap rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">
            <span class="text-sm text-amber-900"><i class="fas fa-pen mr-1"></i><b id="tssBulkCount">0</b> <span id="tssBulkWord">unsaved changes</span>. Save them together, or use Save on a single row.</span>
            <span class="flex gap-2">
                <button type="button" id="tssDiscardAll" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700">Discard all</button>
                <button type="button" id="tssSaveAll" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold">Save all changes</button>
            </span>
        </div>
        <div class="tsScroll">
        <table class="tsGrid w-full text-sm" style="min-width:1240px">
            <colgroup><col style="width:134px"><col style="width:90px"><col style="width:90px"><col style="width:46px"><col style="width:196px"><col style="width:122px"><col style="width:62px"><col><col style="width:86px"><col style="width:158px"><col style="width:44px"></colgroup>
            <thead><tr>
                <th>Date</th><th>From</th><th>To</th><th>Hours</th><th>Ticket / Customer</th><th>Presence</th><th>MD</th><th>Activity Description</th><th>Status</th><th>Action</th><th><span class="sr-only">Add</span></th>
            </tr></thead>
            <tbody id="tssDays"></tbody>
        </table>
        </div>
    </div>

    <div id="tssPreviewView" class="hidden space-y-4">
    {{-- Pratinjau meniru form cetak --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-auto"><div style="min-width:860px">
        <div style="position:relative;background:#ececec;min-height:62px;display:flex;align-items:center;justify-content:center;padding:8px 190px">
            <img src="{{ asset('images/eclectic_logo_kop.png') }}" alt="Eclectic Consulting" style="position:absolute;left:18px;top:50%;transform:translateY(-50%);height:36px;width:auto">
            <div style="text-align:center">
                <div style="font-family:Arial,sans-serif;font-size:21px;font-weight:700;color:#111;white-space:nowrap">Timesheet Tiket - Internal EC</div>
                <div id="tssNo" class="text-xs font-semibold text-gray-600"></div>
            </div>
        </div>
        <div class="text-center text-xs font-bold py-1.5 border-y border-gray-300 mt-0" style="background:#c3d3fb;font-family:Arial,sans-serif">PERSONAL DATA</div>
        <div class="overflow-auto">
            <table class="w-full text-sm border-collapse" style="font-family:Arial,sans-serif;min-width:760px;table-layout:fixed">
                <tr class="text-[10px] text-gray-500">
                    <td class="border border-gray-300 px-3 pt-1.5 pb-0 border-b-0" style="width:18%">ECLECTIC ID</td>
                    <td class="border border-gray-300 px-3 pt-1.5 pb-0 border-b-0" style="width:30%">PERSONAL NAME</td>
                    <td class="border border-gray-300 px-3 pt-1.5 pb-0 border-b-0" style="width:20%">ROLE</td>
                    <td class="border border-gray-300 px-3 pt-1.5 pb-0 border-b-0">TIMESHEET PERIOD</td>
                </tr>
                <tr>
                    <td class="border border-gray-300 border-t-0 px-3 pb-1.5" id="tssEci"></td>
                    <td class="border border-gray-300 border-t-0 px-3 pb-1.5" id="tssName"></td>
                    <td class="border border-gray-300 border-t-0 px-3 pb-1.5" id="tssRole"></td>
                    <td class="border border-gray-300 border-t-0 px-3 pb-1.5" id="tssPeriodTxt"></td>
                </tr>
                <tr class="text-[10px] text-gray-500"><td colspan="4" class="border border-gray-300 px-3 pt-1.5 pb-0 border-b-0">SAP PROJECT MANAGER / COORDINATOR</td></tr>
                <tr><td colspan="4" class="border border-gray-300 border-t-0 px-3 pb-1.5" id="tssPm"></td></tr>
            </table>
        </div>
        <div style="margin-top:10px">
            <table class="w-full text-xs border-collapse" style="font-family:Arial,sans-serif;table-layout:fixed;width:100%">
                <colgroup><col style="width:8%"><col style="width:5%"><col style="width:5%"><col style="width:5%"><col style="width:9%"><col style="width:19%"><col style="width:10%"><col style="width:9%"><col style="width:23%"><col style="width:7%"></colgroup>
                <thead style="background:#c3d3fb">
                    <tr>
                        <th class="border border-gray-300 px-2 py-1" rowspan="2">Date</th>
                        <th class="border border-gray-300 px-2 py-1" colspan="3">Time</th>
                        <th class="border border-gray-300 px-2 py-1" colspan="3">Support / Ticket</th>
                        <th class="border border-gray-300 px-2 py-1" rowspan="2">Presence<br><span class="font-normal">(Onsite/ Remote)</span></th>
                        <th class="border border-gray-300 px-2 py-1" rowspan="2">Activity Description<br><span class="font-normal">(Define Activity / Deliverable)</span></th>
                        <th class="border border-gray-300 px-2 py-1" rowspan="2">Status</th>
                    </tr>
                    <tr>
                        <th class="border border-gray-300 px-2 py-1">From</th><th class="border border-gray-300 px-2 py-1">To</th><th class="border border-gray-300 px-2 py-1">Total</th>
                        <th class="border border-gray-300 px-2 py-1">ID Ticket</th><th class="border border-gray-300 px-2 py-1">Customer</th><th class="border border-gray-300 px-2 py-1">IO Number</th>
                    </tr>
                </thead>
                <tbody id="tssRows"></tbody>
                <tfoot><tr class="font-bold"><td class="border border-gray-300 px-2 py-1.5" colspan="5">Total Days &amp; Hours</td><td class="border border-gray-300 px-2 py-1.5" colspan="5" id="tssTotals"></td></tr></tfoot>
            </table>
        </div>
        <div class="grid grid-cols-2 gap-6 px-6 py-5 text-sm border-t border-gray-300 mt-3" style="font-family:Arial,sans-serif">
            @foreach(['prepared' => 'Prepared By', 'approved' => 'Approved By'] as $role => $label)
                <div>
                    <div>{{ $label }}</div>
                    <div class="flex items-end" style="height:46px"><img id="tssImg_{{ $role }}" class="hidden" alt="Signature" style="max-height:44px;max-width:180px"></div>
                    <div class="font-bold underline" id="tssBy_{{ $role }}"></div>
                    <div class="text-xs text-gray-600" id="tssTitle_{{ $role }}"></div>
                    <div class="text-[11px] mt-1" id="tssSt_{{ $role }}"></div>
                </div>
            @endforeach
        </div>
    </div></div>

    </div>
</div>


{{-- Alasan koreksi --}}
<div id="tssReasonModal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="tssReasonTitle">
    <div class="bg-white rounded-xl p-5 w-full max-w-md space-y-3">
        <h3 class="font-bold text-gray-900" id="tssReasonTitle">Reason for correction</h3>
        <div id="tssDiff" class="rounded-lg bg-gray-50 border border-gray-200 p-2 text-xs text-gray-700 space-y-0.5" style="max-height:180px;overflow-y:auto"></div>
        <div class="flex flex-wrap gap-1" id="tssPresets" aria-label="Quick reasons">
            @foreach(['Typo', 'Wrong time', 'Missing entry', 'Duplicate entry', 'Requested by employee'] as $preset)
                <button type="button" class="px-2 py-0.5 rounded-full border border-gray-200 text-[11px] text-gray-600 hover:bg-gray-50">{{ $preset }}</button>
            @endforeach
        </div>
        <textarea id="tssReason" rows="3" maxlength="500" class="w-full border border-gray-300 rounded-lg p-2 text-sm" placeholder="Why is this data corrected? (at least 3 characters)"></textarea>
        <div id="tssModeWrap" class="hidden">
            <label class="block text-xs font-semibold text-gray-600 mb-1" for="tssMode">This entry is already approved</label>
            <select id="tssMode" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="reapprove">Send for approval again (status becomes Submitted)</option>
                <option value="keep">Keep it Approved</option>
            </select>
        </div>
        <p id="tssReasonErr" class="text-xs text-red-600 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="tssReasonCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="tssReasonOk" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Confirm</button>
        </div>
    </div>
</div>

{{-- Konfirmasi --}}
<div id="tssConfirm" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4" style="z-index:9999" role="dialog" aria-modal="true" aria-labelledby="tssConfirmTitle">
    <div class="bg-white rounded-xl p-6 w-full max-w-sm space-y-4">
        <h3 class="font-bold text-gray-900" id="tssConfirmTitle">Confirm</h3>
        <p class="text-sm text-gray-700" id="tssConfirmText"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="tssConfirmNo" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="tssConfirmYes" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Confirm</button>
        </div>
    </div>
</div>

@if($support['canSettings'] ?? false)
<div id="tssSettingsModal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="tssSetTitle">
    <div class="bg-white rounded-xl p-6 w-full max-w-2xl max-h-[90vh] overflow-y-auto space-y-4">
        <div class="flex items-center justify-between"><h3 class="font-bold text-gray-900" id="tssSetTitle">Support timesheet settings</h3><button type="button" id="tssSetClose" class="text-gray-400 hover:text-gray-700" aria-label="Close"><i class="fas fa-times"></i></button></div>

        <div class="space-y-3">
            <div class="text-xs font-semibold text-gray-500 uppercase tracking-widest">People on the form</div>
            @foreach(['approver' => 'Approved By', 'coordinator' => 'SAP PM / Coordinator'] as $k => $label)
                <div>
                    <label class="text-sm font-medium text-gray-700" for="tssS_{{ $k }}Q">{{ $label }}</label>
                    <input type="hidden" id="tssS_{{ $k }}" value="">
                    <input type="search" id="tssS_{{ $k }}Q" autocomplete="off" placeholder="Type name or ECI to search" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1">
                    <div id="tssS_{{ $k }}L" class="hidden border border-gray-200 rounded-lg mt-1 max-h-40 overflow-y-auto bg-white"></div>
                </div>
            @endforeach
            <div>
                <label class="text-sm font-medium text-gray-700" for="tssS_title">Approved By job title</label>
                <input type="text" id="tssS_title" maxlength="40" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1">
            </div>
            <p class="text-xs text-gray-500">An employee never approves their own timesheet: when the approver is the same person, the Approved By box stays empty.</p>
        </div>

        <div class="space-y-2">
            <div class="text-xs font-semibold text-gray-500 uppercase tracking-widest">Character guide (max characters)</div>
            <div class="grid grid-cols-2 gap-3">
                @foreach(['limit_ticket' => 'ID Ticket', 'limit_customer' => 'Customer', 'limit_io' => 'IO Number', 'limit_activity' => 'Activity Description'] as $k => $label)
                    <label class="text-sm text-gray-700">{{ $label }} <span class="text-xs text-gray-400">({{ \App\Services\TimesheetSupportFormService::LIMIT_RANGE[$k][0] }} to {{ \App\Services\TimesheetSupportFormService::LIMIT_RANGE[$k][1] }})</span>
                        <input type="number" id="tssS_{{ $k }}" min="{{ \App\Services\TimesheetSupportFormService::LIMIT_RANGE[$k][0] }}" max="{{ \App\Services\TimesheetSupportFormService::LIMIT_RANGE[$k][1] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                @endforeach
            </div>
        </div>

        <div class="space-y-2">
            <div class="text-xs font-semibold text-gray-500 uppercase tracking-widest">Form number</div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" id="tssS_numOn"> Give each form a document number</label>
            <p class="text-xs text-gray-500">Off: the form has no number. On: the form gets a unique document number, like a letter number, printed under the title in the preview, Excel and PDF.</p>
            <div class="grid grid-cols-2 gap-3">
                <label class="text-sm text-gray-700">Prefix <span class="text-xs text-gray-400">(the fixed letters at the front)</span><input type="text" id="tssS_prefix" maxlength="12" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                <label class="text-sm text-gray-700">Next number <span class="text-xs text-gray-400">(given to the next form)</span><input type="number" id="tssS_next" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
            </div>
            <p class="text-xs text-gray-500">The number is written as <b>prefix + number (two digits) / year of the period</b>. With these values the next form will be numbered <span id="tssNumEx" class="font-semibold"></span>, then the one after it goes up by one. A form gets its number the first time it is exported, and keeps it for that employee and period. A number is never reused, even if you lower <i>Next number</i> later.</p>
        </div>

        <p id="tssSetErr" class="text-xs text-red-600 hidden"></p>
        <div class="flex justify-end gap-2">
            <button type="button" id="tssSetCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button>
            <button type="button" id="tssSetSave" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Save</button>
        </div>
    </div>
</div>
@endif

</div>

<script>
(function () {
    const root = document.getElementById('tss');
    const base = root.dataset.url;
    const SUP = @json($support);
    let SETTINGS = SUP.settings;
    let NAMES = SUP.names;
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const STATUS = {draft: ['Draft', 'bg-gray-100 text-gray-700'], submitted: ['Submitted', 'bg-amber-100 text-amber-800'], approved: ['Approved', 'bg-green-100 text-green-700'], rejected: ['Rejected', 'bg-red-100 text-red-700']};

    async function get(path, params) {
        const q = params ? '?' + new URLSearchParams(params) : '';
        const r = await fetch(base + path + q, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        return r.json();
    }
    async function post(path, body) {
        const r = await fetch(base + path, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(j.message || Object.values(j.errors || {}).flat()[0] || 'Request failed (' + r.status + ')');
        return j;
    }
    // Notifikasi memakai toast dashboard (pojok kanan atas) agar sama dengan menu lain.
    function toast(msg, ok = true) {
        if (typeof window.showToast === 'function') { window.showToast(msg, ok ? 'success' : 'error', ok ? 3500 : 6000); return; }
        alert(msg);
    }
    function askConfirm(title, text, yes) {
        return new Promise(res => {
            $('tssConfirmTitle').textContent = title; $('tssConfirmText').textContent = text; $('tssConfirmYes').textContent = yes || 'Confirm';
            const m = $('tssConfirm'); m.classList.remove('hidden'); $('tssConfirmYes').focus();
            const done = (v) => { m.classList.add('hidden'); $('tssConfirmYes').onclick = $('tssConfirmNo').onclick = null; res(v); };
            $('tssConfirmYes').onclick = () => done(true); $('tssConfirmNo').onclick = () => done(false);
        });
    }

    /* ===================== DAFTAR ===================== */
    let page = 1, sortKey = '', sortDir = 'asc', statusFilter = '', timer, loaded = false;
    const chip = (n, label, cls) => n ? `<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${cls}">${n} ${label}</span>` : '';

    async function loadList() {
        $('tssBody').innerHTML = '<tr><td colspan="8" class="py-10 text-center text-gray-500">Loading...</td></tr>';
        const p = {page, per_page: $('tssPer').value, period: $('tssPeriod').value};
        if ($('tssQ').value.trim()) p.q = $('tssQ').value.trim();
        if (statusFilter) p.status = statusFilter;
        if (sortKey) { p.sort = sortKey; p.dir = sortDir; }
        let j;
        try { j = await get('/summary', p); } catch (e) { j = {success: false}; }
        if (!j.success) { $('tssCount').textContent = ''; $('tssBody').innerHTML = '<tr><td colspan="8" class="py-10 text-center text-red-600">Could not load the list. Try again.</td></tr>'; return; }
        const m = j.meta;
        $('tssCount').innerHTML = m.total ? `Showing <b class="text-gray-600">${m.from}-${m.to}</b> of <b class="text-gray-700">${m.total}</b> timesheets` : 'No timesheets';
        $('tssPage').textContent = m.total ? `Page ${m.page} of ${m.last_page}` : '';
        $('tssPrev').disabled = m.page <= 1; $('tssNext').disabled = m.page >= m.last_page;
        $('tssReset').classList.toggle('hidden', !($('tssQ').value.trim() || statusFilter || $('tssPeriod').value !== 'all'));
        if (!j.data.length) { $('tssBody').innerHTML = '<tr><td colspan="8" class="py-10 text-center text-gray-500">No support timesheets match. Change the period, status, or search.</td></tr>'; return; }
        $('tssBody').innerHTML = j.data.map((r, i) => `<tr class="border-b border-gray-100 hover:bg-gray-50 cursor-pointer" data-i="${i}" tabindex="0">
            <td class="px-3 py-2.5"><div class="font-medium text-gray-900">${esc(r.name)}</div><div class="text-xs text-gray-500">${esc(r.eci)}</div></td>
            <td class="px-3 py-2.5 whitespace-nowrap">${esc(r.period_label)}</td>
            <td class="px-3 py-2.5">${r.tickets}</td><td class="px-3 py-2.5">${r.days}</td><td class="px-3 py-2.5">${r.hours}</td>
            <td class="px-3 py-2.5 space-x-1">${chip(r.draft, 'Draft', STATUS.draft[1])}${chip(r.submitted, 'Submitted', STATUS.submitted[1])}${chip(r.approved, 'Approved', STATUS.approved[1])}${chip(r.rejected, 'Rejected', STATUS.rejected[1])}</td>
            <td class="px-3 py-2.5 text-xs text-gray-500 whitespace-nowrap">${esc(r.last_updated)}</td>
            <td class="px-3 py-2.5 text-right"><button type="button" class="tssOpen px-2.5 py-1 rounded-lg border border-gray-300 text-xs font-medium text-gray-700">View</button></td></tr>`).join('');
        $('tssBody').querySelectorAll('tr[data-i]').forEach(tr => {
            const r = j.data[tr.dataset.i];
            tr.onclick = () => openDetail(r.employee_id, r.year, r.month);
            tr.onkeydown = (e) => { if (e.key === 'Enter') openDetail(r.employee_id, r.year, r.month); };
        });
    }
    const reload = () => { page = 1; loadList(); };
    $('tssQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(reload, 350); });
    $('tssPeriod').addEventListener('change', reload);
    $('tssPer').addEventListener('change', reload);
    $('tssPrev').onclick = () => { page = Math.max(1, page - 1); loadList(); };
    $('tssNext').onclick = () => { page++; loadList(); };
    $('tssStatusBar').querySelectorAll('button').forEach(b => b.onclick = () => {
        statusFilter = b.dataset.status;
        $('tssStatusBar').querySelectorAll('button').forEach(x => { const on = x === b; x.setAttribute('aria-pressed', on); x.classList.toggle('bg-gray-800', on); x.classList.toggle('text-white', on); });
        reload();
    });
    document.querySelectorAll('.tssSort').forEach(b => b.onclick = () => {
        sortDir = sortKey === b.dataset.sort && sortDir === 'asc' ? 'desc' : 'asc'; sortKey = b.dataset.sort;
        document.querySelectorAll('.tssSortIco').forEach(x => x.textContent = '↕');
        b.querySelector('.tssSortIco').textContent = sortDir === 'asc' ? '▲' : '▼';
        reload();
    });
    $('tssReset').onclick = () => { $('tssQ').value = ''; $('tssPeriod').value = 'all'; statusFilter = ''; sortKey = ''; document.querySelectorAll('.tssSortIco').forEach(x => x.textContent = '↕'); $('tssStatusBar').querySelector('button').click(); };
    $('tssStatusBar').querySelector('button').classList.add('bg-gray-800', 'text-white');

    /* ===================== DETAIL ===================== */
    let cur = null, form = null;
    // Posisi (orang, periode, tampilan) disimpan di history supaya muat ulang tetap di halaman detail dan tombol Back kembali ke daftar.
    let curView = 'daily';
    const saveState = (push) => { const st = {tss: {...cur, view: curView}}; push ? history.pushState(st, '', '#support') : history.replaceState(st, '', '#support'); };
    async function openDetail(employeeId, year, month, push = true, view = 'daily') {
        cur = {employee_id: employeeId, year, month};
        curView = view; setView(view);
        if (push) saveState(true);
        $('tssList').classList.add('hidden'); $('tssDetail').classList.remove('hidden');
        // label select-enhance ikut berubah hanya bila atribut value diubah juga
        $('tssDPeriod').value = `${year}-${month}`; $('tssDPeriod').setAttribute('value', `${year}-${month}`);
        await loadDetail();
    }
    async function loadDetail() {
        $('tssRows').innerHTML = '<tr><td colspan="10" class="py-8 text-center text-gray-500">Loading...</td></tr>';
        let j;
        try { j = await get('/data', cur); } catch (e) { j = {success: false}; }
        if (!j.success) { $('tssRows').innerHTML = `<tr><td colspan="10" class="py-8 text-center text-red-600">${esc(j.message || 'Could not load this timesheet.')}</td></tr>`; return; }
        form = j.form; SETTINGS = j.settings;
        render();
    }
    const cell = (v, over) => `<td class="border border-gray-300 px-2 py-1 align-top ${over ? 'bg-amber-100' : ''}" style="word-break:break-word;font-size:11px" ${over ? 'title="Longer than the character guide"' : ''}>${esc(v)}</td>`;
    function render() {
        const h = form.header;
        $('tssTitle').textContent = h.name; $('tssSub').textContent = `${h.eci} - ${h.period}`;
        $('tssEci').textContent = h.eci; $('tssName').textContent = h.name; $('tssRole').textContent = h.role; $('tssPeriodTxt').textContent = h.period; $('tssPm').textContent = h.pm || '-';
        $('tssNo').textContent = form.form_number ? 'No. ' + form.form_number : (form.form_number_enabled ? 'Number is given at the first export' : '');
        $('tssRows').innerHTML = form.rows.length ? form.rows.map(r => {
            const o = (k) => r.over.includes(k);
            const st = STATUS[r.status] || [r.status, 'bg-gray-100 text-gray-700'];
            return `<tr><td class="border border-gray-300 px-2 py-1 text-center whitespace-nowrap">${esc(r.label)}</td><td class="border border-gray-300 px-2 py-1 text-center">${esc(r.from)}</td><td class="border border-gray-300 px-2 py-1 text-center">${esc(r.to)}</td><td class="border border-gray-300 px-2 py-1 text-center">${esc(r.total)}</td>${cell(r.ticket, o('ticket'))}${cell(r.customer, o('customer'))}${cell(r.io, o('io'))}<td class="border border-gray-300 px-2 py-1 text-center">${esc(r.presence)}</td>${cell(r.activity, o('activity'))}<td class="border border-gray-300 px-2 py-1 text-center"><span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${st[1]}">${esc(st[0])}</span></td></tr>`;
        }).join('') : '<tr><td colspan="10" class="py-8 text-center text-gray-500">No support timesheet entries in this period.</td></tr>';
        $('tssTotals').textContent = `${form.total_days} Days / ${form.total_hours} Hours`;
        $('tssWarn').classList.toggle('hidden', !form.over_count);
        if (form.over_count) $('tssWarn').textContent = `${form.over_count} entr${form.over_count === 1 ? 'y is' : 'ies are'} longer than the character guide (amber cells). They still print in full; the row just gets taller.`;
        const sg = form.signatures || {};
        for (const role of ['prepared', 'approved']) {
            $('tssBy_' + role).textContent = form[role + '_by'] || (role === 'approved' ? '(no approver)' : '');
            $('tssTitle_' + role).textContent = form[role + '_title'] || '';
            const img = form.signature_images?.[role], s = sg[role];
            $('tssImg_' + role).classList.toggle('hidden', !img);
            if (img) $('tssImg_' + role).src = img.uri;
            $('tssSt_' + role).innerHTML = s ? (s.signed ? `<span class="text-green-700">Signed ${esc(s.signed_at || '')}</span>` : `<span class="text-gray-500">Not signed: ${esc(s.reason_text || '')}</span>`) : '';
        }
        renderDaily();
        const noSig = form.rows.length === 0;
        for (const id of ['tssSign', 'tssXlsx', 'tssPdf', 'tssPrint']) if ($(id)) $(id).disabled = noSig, $(id).classList.toggle('opacity-50', noSig);
    }
    const showList = () => { setView('daily'); $('tssDetail').classList.add('hidden'); $('tssList').classList.remove('hidden'); loadList(); };
    $('tssBack').onclick = async () => { if (history.state?.tss) history.back(); else if (await confirmLeave()) showList(); };
    window.addEventListener('popstate', async (ev) => {
        if (root.closest('.hidden')) return;
        if (ev.state?.tss) { const t = ev.state.tss; openDetail(t.employee_id, t.year, t.month, false, t.view || 'daily'); return; }
        if ($('tssDetail').classList.contains('hidden')) return;
        $('tssReasonModal').classList.add('hidden');
        if (!(await confirmLeave())) { saveState(true); return; }
        showList();
    });
    $('tssDPeriod').onchange = async () => { if (!(await confirmLeave())) { const v = `${cur.year}-${cur.month}`; $('tssDPeriod').value = v; $('tssDPeriod').setAttribute('value', v); return; } const [y, m] = $('tssDPeriod').value.split('-'); cur.year = +y; cur.month = +m; saveState(false); loadDetail(); };
    const qs = () => '?' + new URLSearchParams(cur);
    const confirmExport = async (kind) => {
        const answer = askConfirm(`Export ${kind}`, `Download the ${kind} form of ${form.header.name} for ${form.header.period}?`, 'Download');
        // Isian nama berkas ditambahkan ke dialog; hilang sendiri saat teks dialog berikutnya diisi.
        const label = document.createElement('label'), input = document.createElement('input');
        label.className = 'block mt-3 text-xs font-medium text-gray-600'; label.textContent = `File name (.${kind === 'Excel' ? 'xlsx' : 'pdf'})`;
        Object.assign(input, {id: 'tssFileName', type: 'text', maxLength: 150, value: form.file_name, className: 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900'});
        label.appendChild(input); $('tssConfirmText').appendChild(label);
        if (await answer) window.location = base + (kind === 'Excel' ? '/export/excel' : '/export/pdf') + qs() + '&' + new URLSearchParams({file_name: input.value.trim()});
    };
    if ($('tssXlsx')) $('tssXlsx').onclick = () => confirmExport('Excel');
    if ($('tssPdf')) $('tssPdf').onclick = () => confirmExport('PDF');
    if ($('tssPrint')) $('tssPrint').onclick = async () => {
        if (!(await askConfirm('Print PDF', `Print the PDF form of ${form.header.name} for ${form.header.period}?`, 'Print'))) return;
        const btn = $('tssPrint'); btn.disabled = true;
        try {
            const r = await fetch(base + '/export/pdf' + qs(), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!r.ok || !(r.headers.get('content-type') || '').includes('pdf')) {
                let msg = 'Print failed (' + r.status + ').';
                try { msg = (await r.json()).message || msg; } catch (e) { /* bukan JSON */ }
                throw new Error(msg);
            }
            window.tsPrintPdf(await r.blob());
        } catch (err) { toast(err.message, false); } finally { btn.disabled = false; }
    };
    if ($('tssSign')) $('tssSign').onclick = async () => {
        if (anyDirty()) { toast('Save your changes first, then generate the signature.', false); return; }
        if (!await askConfirm('Generate signature', 'Fill in Prepared By and Approved By from the employee master data? A signature only stays valid while the timesheet does not change.', 'Generate')) return;
        try {
            const j = await post('/signature', cur);
            const names = {prepared: 'Prepared By', approved: 'Approved By'};
            const done = j.done.map(r => names[r]).join(' and ');
            const skipped = Object.entries(j.skipped).map(([r, why]) => `${names[r]}: ${why}`).join(' ');
            toast((done ? `Signature filled in for ${done}. ` : 'Nothing new to sign. ') + skipped, !skipped || !!done);
            loadDetail();
        } catch (e) { toast(e.message, false); }
    };
    if ($('tssUnsign')) $('tssUnsign').onclick = async () => {
        if (!await askConfirm('Remove signature', 'Both signatures on this form are removed. You can generate them again.', 'Remove')) return;
        try { await post('/signature/delete', cur); toast('Signatures removed.'); loadDetail(); } catch (e) { toast(e.message, false); }
    };

                /* ===================== TINJAUAN HARIAN DAN ENTRI ===================== */
    const CAN = {create: !!SUP.canCreate, edit: !!SUP.canEdit, del: !!SUP.canDelete};
    const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    const pad = (n) => String(n).padStart(2, '0');
    const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const presenceBadge = (p) => p === 'onsite' ? '<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium bg-blue-50 text-blue-700">Onsite</span>' : '<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium bg-violet-50 text-violet-700">Remote</span>';

    function setView(v) {
        document.querySelectorAll('.tssView').forEach(b => b.setAttribute('aria-selected', b.dataset.view === v));
        $('tssDailyView').classList.toggle('hidden', v !== 'daily');
        $('tssPreviewView').classList.toggle('hidden', v !== 'form');
    }
    document.querySelectorAll('.tssView').forEach(b => b.onclick = () => { setView(b.dataset.view); curView = b.dataset.view; if (cur) saveState(false); });

    const FIELDS = ['date', 'from', 'to', 'ticket_id', 'presence', 'md', 'description'];
    const FIELD_LABEL = {date: 'Date', from: 'From', to: 'To', ticket_id: 'Ticket', presence: 'Presence', md: 'MD', description: 'Activity'};
    const rowVal = (tr, k) => tr.querySelector(`[data-k=${k}]`).value;
    const entryRows = () => [...$('tssDays').querySelectorAll('tr')].filter(tr => tr._orig);
    const rowDirty = (tr) => !tr.dataset.id || FIELDS.some(k => rowVal(tr, k) !== tr._orig[k]);
    const dirtyRows = () => entryRows().filter(rowDirty);
    const anyDirty = () => entryRows().some(tr => tr.dataset.id && rowDirty(tr));
    const confirmLeave = async () => !anyDirty() || askConfirm('Leave without saving?', 'You have unsaved changes on this timesheet. They will be lost if you leave.', 'Leave');
    const guardUnsaved = async () => !anyDirty() || askConfirm('Unsaved changes will be lost', 'This action reloads the entries, so your unsaved changes on this page are dropped. Continue?', 'Continue');

    function updateBulkBar() {
        const n = dirtyRows().length;
        $('tssBulkBar').classList.toggle('hidden', n === 0 || !(CAN.edit || CAN.create));
        $('tssBulkCount').textContent = n;
        $('tssBulkWord').textContent = n === 1 ? 'unsaved change' : 'unsaved changes';
    }

    const dayInfo = (key) => {
        const [y, m, d] = key.split('-').map(Number), weekday = new Date(y, m - 1, d).getDay(), holiday = form.holidays?.[key] || '';
        return {off: weekday === 0 || weekday === 6 || holiday !== '', holiday, weekday: WEEKDAYS[weekday]};
    };
    const addDayButton = (key) => CAN.create ? `<button type="button" class="tssAdd" data-add="${key}" aria-label="Add entry on ${key}" title="Add entry"><i class="fas fa-plus text-xs"></i></button>` : '';
    // Nama hari tertulis di bawah tanggal, dan tombol + selalu di kolom paling kanan (baris pertama tiap hari).
    function decorate(tr, key, first) {
        const i = dayInfo(key);
        tr.dataset.first = first ? '1' : '';
        let name = tr.querySelector('.dayName');
        if (!name) { name = document.createElement('div'); tr.cells[0].appendChild(name); }
        name.className = 'dayName text-[11px] mt-1 ' + (i.off ? 'text-red-700' : 'text-gray-500');
        name.textContent = first ? i.weekday + (i.holiday ? ' - ' + i.holiday : '') : '';
        let add = tr.querySelector('.addCell');
        if (!add) { add = document.createElement('td'); add.className = 'addCell'; tr.appendChild(add); }
        add.innerHTML = first ? addDayButton(key) : '';
    }

    function entryRow(r, key) {
        const tr = document.createElement('tr');
        const isNew = !r.id;
        const canSave = isNew ? CAN.create : CAN.edit;
        const dis = canSave ? '' : 'disabled';
        const inCls = 'border border-gray-300 rounded px-1.5 py-1 text-xs w-full disabled:bg-gray-50 disabled:text-gray-500';
        const st = STATUS[r.status] || [r.status || 'new', 'bg-blue-100 text-blue-800'];
        const presence = r.presence_raw === 'onsite' ? 'onsite' : 'remote';
        const ticketText = r.ticket_id ? `${r.ticket}${r.customer ? ' - ' + r.customer : ''}` : '';
        tr.className = 'border-b align-top';
        tr.dataset.id = r.id || '';
        tr.dataset.day = key;
        tr.dataset.status = r.status || '';
        tr._orig = {date: r.date, from: r.from, to: r.to, ticket_id: String(r.ticket_id || ''), presence, md: String(r.md ?? ''), description: r.description};
        tr._ticketText = ticketText;
        tr.innerHTML = `
          <td><input type="date" class="${inCls}" data-k="date" value="${r.date}" min="${form.range.start}" max="${form.range.end}" ${dis}></td>
          <td><input type="time" class="${inCls}" data-k="from" value="${r.from}" ${dis}></td>
          <td><input type="time" class="${inCls}" data-k="to" value="${r.to}" ${dis}></td>
          <td class="text-xs text-gray-600 tabular-nums whitespace-nowrap"><span class="cellText"><span class="dur"></span></span></td>
          <td><input type="hidden" data-k="ticket_id" value="${r.ticket_id || ''}"><input type="search" class="${inCls} tkQ" autocomplete="off" placeholder="Type ticket number or subject" value="${esc(ticketText)}" title="${esc(ticketText)}" ${dis}><div class="tkL hidden border border-gray-200 rounded-lg mt-1 max-h-48 overflow-y-auto bg-white shadow"></div></td>
          <td><select class="${inCls}" data-k="presence" ${dis}><option value="onsite" ${presence === 'onsite' ? 'selected' : ''}>Onsite</option><option value="remote" ${presence === 'remote' ? 'selected' : ''}>Remote</option></select></td>
          <td><input type="number" class="${inCls}" data-k="md" min="0" max="99" step="0.25" placeholder="0" value="${esc(r.md)}" ${dis}></td>
          <td><textarea rows="2" class="${inCls}" data-k="description" ${dis}>${esc(r.description)}</textarea><span class="cA"></span></td>
          <td style="padding-top:16px"><span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${st[1]}">${esc(st[0])}</span><div class="dirtyTag text-[10px] text-amber-600 mt-1 hidden">Unsaved</div><div class="rowErr text-[10px] text-red-600 mt-1 hidden" style="max-width:150px"></div></td>
          <td class="whitespace-nowrap">${canSave ? '<button type="button" class="bSave rowBtn text-xs px-2 rounded bg-blue-600 text-white disabled:opacity-40 disabled:cursor-not-allowed" title="Save only this row">Save</button> ' : ''}${isNew ? '' : '<button type="button" class="bUndo rowBtn text-xs px-2 rounded border border-gray-300 text-gray-600 hidden">Undo</button> '}${(CAN.del || isNew) ? '<button type="button" class="bDel rowBtn text-xs px-2 rounded border border-red-300 text-red-600">' + (isNew ? 'Remove' : 'Delete') + '</button>' : ''}</td>`;
        decorate(tr, key, false);
        if (dayInfo(key).off) tr.classList.add('tssDayWk');
        const el = (k) => tr.querySelector(`[data-k=${k}]`);
        const mins = (a, b) => { if (!a || !b) return null; const [h1, m1] = a.split(':').map(Number), [h2, m2] = b.split(':').map(Number); const d = (h2 * 60 + m2) - (h1 * 60 + m1); return d > 0 ? d : null; };
        const sync = () => {
            const d = rowDirty(tr);
            tr.classList.toggle('bg-amber-50', d);
            tr.querySelector('.dirtyTag').classList.toggle('hidden', !(d && !isNew));
            tr.querySelector('.rowErr').classList.add('hidden');
            const sv = tr.querySelector('.bSave'); if (sv) sv.disabled = !d;
            tr.querySelector('.bUndo')?.classList.toggle('hidden', !(d && !isNew));
            const m = mins(el('from').value, el('to').value), bad = !m && el('from').value && el('to').value;
            tr.querySelector('.dur').textContent = m ? (Math.round(m / 6) / 10) + ' h' : (bad ? 'check time' : '');
            tr.querySelector('.dur').classList.toggle('text-red-600', !!bad);
            const n = el('description').value.length, max = SETTINGS.limit_activity, out = tr.querySelector('.cA');
            out.textContent = `${n}/${max}`;
            out.className = 'cA text-[10px] ' + (n > max ? 'text-amber-600 font-semibold' : 'text-gray-400');
            updateBulkBar();
        };
        tr._sync = sync;
        tr.querySelectorAll('[data-k]').forEach(x => { x.addEventListener('input', sync); x.addEventListener('change', sync); });

        // Cari ticket langsung di baris; mengetik ulang mengosongkan pilihan sampai dipilih lagi.
        const tq = tr.querySelector('.tkQ'), box = tr.querySelector('.tkL');
        let tkTimer;
        tq.addEventListener('input', () => {
            el('ticket_id').value = ''; sync(); clearTimeout(tkTimer);
            tkTimer = setTimeout(async () => {
                const q = tq.value.trim();
                if (q.length < 2) { box.classList.add('hidden'); return; }
                const j = await get('/tickets', {q});
                box.innerHTML = (j.data || []).map(t => `<button type="button" data-id="${t.ticket_id}" data-label="${esc(t.number + (t.customer ? ' - ' + t.customer : ''))}" class="w-full text-left px-3 py-2 text-xs hover:bg-gray-50 border-b border-gray-50"><div class="font-medium">${esc(t.number)} <span class="font-normal text-gray-500">${esc(t.customer)}</span></div><div class="text-gray-500 truncate">${esc(t.subject)}</div></button>`).join('') || '<div class="px-3 py-2 text-xs text-gray-500">No ticket found</div>';
                box.classList.remove('hidden');
                box.querySelectorAll('button').forEach(b => b.onclick = () => { el('ticket_id').value = b.dataset.id; tq.value = b.dataset.label; tq.title = b.dataset.label; box.classList.add('hidden'); sync(); });
            }, 300);
        });

        tr.querySelector('.bSave')?.addEventListener('click', () => askReason([tr], 'save'));
        tr.querySelector('.bUndo')?.addEventListener('click', () => {
            FIELDS.forEach(k => { el(k).value = tr._orig[k]; });
            tq.value = tr._ticketText; box.classList.add('hidden');
            el('presence').dispatchEvent(new Event('change'));
        });
        tr.querySelector('.bDel')?.addEventListener('click', async () => {
            if (isNew) { removeNewRow(tr); return; }
            if (await guardUnsaved()) askReason([tr], 'delete');
        });
        return tr;
    }

    const emptyNotice = () => `<tr data-empty="1"><td colspan="11" class="py-6 text-center text-gray-500 text-sm">No entries in this period.${CAN.create ? ' Use Add entry.' : ''}</td></tr>`;
    // Hanya hari yang punya entri yang ditampilkan.
    function renderDaily() {
        const tb = $('tssDays');
        tb.innerHTML = '';
        const byDate = {};
        form.rows.forEach(r => (byDate[r.date] ||= []).push(r));
        Object.keys(byDate).sort().forEach(key => byDate[key].forEach((r, i) => {
            const tr = entryRow(r, key);
            if (i === 0) decorate(tr, key, true);
            tb.appendChild(tr);
            tr._sync();
        }));
        if (!form.rows.length) tb.innerHTML = emptyNotice();
        updateBulkBar();
        const c = {draft: 0, submitted: 0, approved: 0, rejected: 0};
        form.rows.forEach(r => c[r.status] = (c[r.status] || 0) + 1);
        $('tssChips').innerHTML = `<span class="text-gray-600"><b>${form.rows.length}</b> entries &middot; <b>${form.total_days}</b> days &middot; <b>${form.total_hours}</b> hours</span>`
            + Object.entries(c).filter(([, n]) => n).map(([k, n]) => `<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${STATUS[k][1]}">${n} ${STATUS[k][0]}</span>`).join('');
    }

    // Entri baru disisipkan menurut tanggalnya.
    function addRow(key) {
        const tb = $('tssDays');
        tb.querySelector('tr[data-empty]')?.remove();
        const rows = entryRows(), same = rows.filter(x => x.dataset.day === key), next = rows.find(x => x.dataset.day > key);
        const tr = entryRow({id: null, date: key, from: '08:00', to: '17:00', ticket_id: null, ticket: '', customer: '', presence_raw: 'remote', md: '', description: '', status: ''}, key);
        if (!same.length) decorate(tr, key, true);
        if (same.length) same[same.length - 1].after(tr);
        else if (next) next.before(tr);
        else tb.appendChild(tr);
        tr._sync();
        tr.scrollIntoView({block: 'nearest'});
        tr.querySelector('.tkQ').focus();
    }
    function removeNewRow(tr) {
        const key = tr.dataset.day, first = tr.dataset.first === '1';
        const rest = entryRows().filter(x => x !== tr && x.dataset.day === key);
        if (first && rest.length) decorate(rest[0], key, true);
        tr.remove();
        if (!entryRows().length) $('tssDays').innerHTML = emptyNotice();
        updateBulkBar();
    }
    $('tssDays').addEventListener('click', (ev) => { const b = ev.target.closest('[data-add]'); if (b) addRow(b.dataset.add); });
    if ($('tssAddEntry')) $('tssAddEntry').onclick = () => addRow(form.range.start);

    /* Jendela alasan: simpan satuan, simpan semua, dan hapus */
    let pending = null;
    const shown = (tr, k, v) => k === 'ticket_id' ? (v === tr._orig.ticket_id ? tr._ticketText : tr.querySelector('.tkQ').value) : v;
    const rowSummary = (tr) => {
        if (!tr.dataset.id) return `<div><span class="font-semibold text-blue-700">New:</span> ${esc(rowVal(tr, 'date'))} ${esc(rowVal(tr, 'from'))}-${esc(rowVal(tr, 'to'))} ${esc(tr.querySelector('.tkQ').value)} ${esc(rowVal(tr, 'description').slice(0, 70))}</div>`;
        const ch = FIELDS.filter(k => rowVal(tr, k) !== tr._orig[k]);
        return `<div class="mb-0.5"><span class="font-semibold">${esc(tr._orig.date)}</span> ${ch.map(k => `${FIELD_LABEL[k]}: <span class="text-gray-500 line-through">${esc(String(shown(tr, k, tr._orig[k]) || '(empty)').slice(0, 50))}</span> &rarr; ${esc(String(shown(tr, k, rowVal(tr, k)) || '(empty)').slice(0, 50))}`).join('; ')}</div>`;
    };
    function askReason(rows, kind) {
        pending = {rows, kind};
        const n = rows.length, isNewOne = kind === 'save' && !rows[0].dataset.id;
        $('tssReason').value = '';
        $('tssReasonErr').classList.add('hidden');
        $('tssReasonTitle').textContent = kind === 'delete' ? 'Confirm delete' : kind === 'bulk' ? `Confirm save of ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Confirm new entry' : 'Confirm save';
        const ok = $('tssReasonOk');
        ok.textContent = kind === 'delete' ? 'Delete entry' : kind === 'bulk' ? `Save ${n} change${n > 1 ? 's' : ''}` : isNewOne ? 'Add entry' : 'Save entry';
        ok.className = 'px-3 py-2 rounded-lg text-white text-sm font-medium ' + (kind === 'delete' ? 'bg-red-600' : 'bg-blue-600');
        $('tssModeWrap').classList.toggle('hidden', !(kind !== 'delete' && rows.some(tr => tr.dataset.id && tr.dataset.status === 'approved')));
        $('tssMode').value = SETTINGS.approved_edit || 'reapprove';
        const o = rows[0]._orig;
        $('tssDiff').innerHTML = (kind === 'delete'
            ? `<div><span class="font-semibold text-red-700">This entry will be deleted:</span> ${esc(o.date)} ${esc(o.from)}-${esc(o.to)} ${esc(rows[0]._ticketText)}</div>`
            : rows.map(rowSummary).join(''))
            + '<div class="text-gray-500 mt-1">The change is kept in the Audit Log and any signature on this form becomes invalid.</div>';
        $('tssReasonModal').classList.remove('hidden');
        $('tssReason').focus();
    }
    const showErr = (m) => { $('tssReasonErr').textContent = m; $('tssReasonErr').classList.remove('hidden'); };
    const rowError = (tr, m) => { const e = tr.querySelector('.rowErr'); e.textContent = m; e.classList.remove('hidden'); tr.classList.add('bg-red-50'); };
    // Pemeriksaan sebelum dikirim; aturan lainnya tetap diperiksa server.
    const rowProblem = (tr) => !rowVal(tr, 'ticket_id') ? 'Pick a ticket from the search results.'
        : (!rowVal(tr, 'date') || !rowVal(tr, 'from') || !rowVal(tr, 'to')) ? 'Date, From, and To are required.'
        : !rowVal(tr, 'description').trim() ? 'Activity description is required.' : '';

    async function confirmReason() {
        const reason = $('tssReason').value.trim();
        if (reason.length < 3) { showErr('Please write a reason (at least 3 characters).'); return; }
        const {rows, kind} = pending;
        const ok = $('tssReasonOk');
        if (ok.disabled) return; // klik ganda tidak mengirim dua kali
        const label = ok.textContent;
        const done = () => { ok.disabled = false; ok.textContent = label; $('tssReasonCancel').disabled = false; };
        ok.disabled = true;
        ok.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>' + (kind === 'delete' ? 'Deleting...' : 'Saving...');
        $('tssReasonCancel').disabled = true;
        if (kind === 'delete') {
            try { await post(`/entry/${rows[0].dataset.id}/delete`, {employee_id: cur.employee_id, reason}); }
            catch (e) { done(); showErr(e.message); return; }
            $('tssReasonModal').classList.add('hidden'); done(); toast('Entry deleted');
            await loadDetail();
            return;
        }
        // Disimpan satu per satu; baris yang gagal tetap di layar dengan pesannya.
        const mode = $('tssMode').value, failed = [];
        let saved = 0;
        const wasNew = !rows[0].dataset.id;
        for (const tr of rows) {
            const problem = rowProblem(tr);
            if (problem) { failed.push([tr, problem]); continue; }
            try {
                const j = await post('/entry', {...cur, id: tr.dataset.id, md_consumed: rowVal(tr, 'md'), date: rowVal(tr, 'date'), start_time: rowVal(tr, 'from'), end_time: rowVal(tr, 'to'), ticket_id: +rowVal(tr, 'ticket_id'), presence: rowVal(tr, 'presence'), description: rowVal(tr, 'description').trim(), reason, approved_edit: mode});
                saved++;
                tr.dataset.id = j.id; tr.dataset.status = j.status;
                FIELDS.forEach(k => { tr._orig[k] = rowVal(tr, k); });
                tr._ticketText = tr.querySelector('.tkQ').value;
            } catch (e) { failed.push([tr, e.message]); }
        }
        done();
        if (failed.length && !saved && rows.length === 1) { showErr(failed[0][1]); rowError(failed[0][0], failed[0][1]); return; }
        $('tssReasonModal').classList.add('hidden');
        if (!failed.length) {
            toast(saved > 1 ? `${saved} entries saved. Signatures need to be generated again.` : (wasNew ? 'Entry added. Signatures need to be generated again.' : 'Entry saved. Signatures need to be generated again.'));
            await loadDetail();
            return;
        }
        rows.forEach(tr => { if (!failed.some(f => f[0] === tr)) tr._sync(); });
        failed.forEach(([tr, m]) => rowError(tr, m));
        updateBulkBar();
        toast(`${saved} saved, ${failed.length} not saved. See the message on each row.`, false);
    }

    $('tssReasonOk').onclick = confirmReason;
    $('tssReasonCancel').onclick = () => $('tssReasonModal').classList.add('hidden');
    $('tssPresets').querySelectorAll('button').forEach(b => b.onclick = () => { $('tssReason').value = b.textContent.trim(); $('tssReason').focus(); });
    $('tssReason').addEventListener('keydown', ev => { if (ev.code === 'Enter' && (ev.ctrlKey || ev.metaKey)) confirmReason(); });
    $('tssSaveAll').onclick = () => { const rows = dirtyRows(); if (rows.length) askReason(rows, 'bulk'); };
    $('tssDiscardAll').onclick = async () => {
        if (await askConfirm('Discard all changes?', `${dirtyRows().length} unsaved change(s) will be dropped and the rows return to their saved values.`, 'Discard')) { await loadDetail(); toast('Changes discarded'); }
    };
    window.addEventListener('beforeunload', ev => { if (!$('tssDetail').classList.contains('hidden') && anyDirty()) { ev.preventDefault(); ev.returnValue = ''; } });

    /* ===================== SETTINGS ===================== */
    @if($support['canSettings'] ?? false)
    const pick = {approver: null, coordinator: null};
    function fillSettings() {
        const s = SETTINGS;
        pick.approver = s.approver_employee_id; pick.coordinator = s.coordinator_employee_id;
        $('tssS_approverQ').value = NAMES.approver || ''; $('tssS_coordinatorQ').value = NAMES.coordinator || '';
        $('tssS_title').value = s.approver_title;
        for (const k of ['limit_ticket', 'limit_customer', 'limit_io', 'limit_activity']) $('tssS_' + k).value = s[k];
        $('tssS_numOn').checked = !!s.form_number_enabled; $('tssS_prefix').value = s.form_number_prefix; $('tssS_next').value = s.form_number_next;
        numEx(); $('tssSetErr').classList.add('hidden');
    }
    const numEx = () => { const y = form ? form.year : new Date().getFullYear(); const n = Math.max(1, +$('tssS_next').value || 1); $('tssNumEx').textContent = `${$('tssS_prefix').value}${String(n).padStart(2, '0')}/${y}`; };
    ['tssS_prefix', 'tssS_next'].forEach(id => $(id).addEventListener('input', numEx));
    for (const k of ['approver', 'coordinator']) {
        let t;
        $('tssS_' + k + 'Q').addEventListener('input', () => {
            pick[k] = null; clearTimeout(t);
            t = setTimeout(async () => {
                const q = $('tssS_' + k + 'Q').value.trim(); const box = $('tssS_' + k + 'L');
                if (q.length < 2) { box.classList.add('hidden'); return; }
                const j = await get('/employee-search', {q});
                box.innerHTML = (j.data || []).map(e => `<button type="button" data-id="${e.employee_id}" class="w-full text-left px-3 py-1.5 text-sm hover:bg-gray-50">${esc(e.label)}</button>`).join('') || '<div class="px-3 py-2 text-xs text-gray-500">No match</div>';
                box.classList.remove('hidden');
                box.querySelectorAll('button').forEach(b => b.onclick = () => { pick[k] = +b.dataset.id; $('tssS_' + k + 'Q').value = b.textContent; box.classList.add('hidden'); });
            }, 300);
        });
    }
    const closeSettings = () => $('tssSettingsModal').classList.add('hidden');
    $('tssSettingsBtn').onclick = () => { fillSettings(); $('tssSettingsModal').classList.remove('hidden'); };
    $('tssSetClose').onclick = $('tssSetCancel').onclick = closeSettings;
    $('tssSetSave').onclick = async () => {
        const err = $('tssSetErr'); err.classList.add('hidden');
        const body = {
            approver_employee_id: pick.approver || '', coordinator_employee_id: pick.coordinator || '', approver_title: $('tssS_title').value.trim(),
            form_number_enabled: $('tssS_numOn').checked ? 1 : 0, form_number_prefix: $('tssS_prefix').value.trim(), form_number_next: +$('tssS_next').value || 1,
        };
        for (const k of ['limit_ticket', 'limit_customer', 'limit_io', 'limit_activity']) body[k] = +$('tssS_' + k).value;
        for (const k of ['approver', 'coordinator']) if (!pick[k] && $('tssS_' + k + 'Q').value.trim()) { err.textContent = 'Pick the person from the search results for ' + (k === 'approver' ? 'Approved By' : 'SAP PM / Coordinator') + '.'; err.classList.remove('hidden'); return; }
        if (!await askConfirm('Save settings', 'Save the Support timesheet settings? They apply to every Support form.', 'Save')) return;
        try {
            const j = await post('/settings', body);
            SETTINGS = j.settings; NAMES = j.names; closeSettings(); toast('Settings saved.');
            if (!$('tssDetail').classList.contains('hidden')) loadDetail();
        } catch (e) { err.textContent = e.message; err.classList.remove('hidden'); }
    };
    @endif

    // Daftar dimuat saat tab Support pertama kali dibuka (tab Project tidak menunggu query ini).
    const initial = history.state?.tss;
    window.tssActivate = function () { if (!loaded) { loaded = true; loadList(); if (initial) openDetail(initial.employee_id, initial.year, initial.month, false, initial.view || 'daily'); } };
    if (!root.closest('.hidden')) window.tssActivate();
})();
</script>
