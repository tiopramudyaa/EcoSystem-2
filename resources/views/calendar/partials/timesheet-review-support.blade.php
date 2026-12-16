{{-- Tab Support pada Timesheet Review: daftar, pratinjau form, tanda tangan, export, Settings. Skrip memakai awalan "tss" supaya tidak bentrok dengan tab Project. --}}
<style>
#tss .tssView, #tss .tssPres { color:#4b5563; background:transparent; }
#tss .tssView[aria-selected="true"], #tss .tssPres.on { background: var(--primary-color); color:#fff; }
#tss .tssPrimary { background: var(--primary-color); color:#fff; }
#tss .tssPrimary:disabled { opacity:.5; }
#tss .tssDayWk td { background:#fdf2f2; }
#tss .tssRow:hover td { background:#f9fafb; }
#tss .tssRow td { border-bottom:1px solid #f1f5f9; }
#tss .tssAct { width:30px; height:30px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; border:1px solid #e5e7eb; background:#fff; color:#374151; }
#tss .tssAct:hover { background:#f3f4f6; }
#tss .tssAdd { width:32px; height:32px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center; background: var(--primary-color); color:#fff; }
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
            <select id="tssDPeriod" class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm" style="width:320px;max-width:100%">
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

    {{-- Tinjauan harian: tiap hari pada periode, entri per hari, tombol tambah --}}
    <div id="tssDailyView" class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-auto" style="max-height:calc(100vh - 300px)">
            <table class="w-full text-sm border-collapse" style="min-width:1020px">
                <thead class="sticky top-0 z-10 bg-gray-50 text-[11px] uppercase tracking-widest text-gray-500">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-semibold border-b border-gray-200" style="width:130px">Date</th>
                        <th class="px-3 py-2.5 text-left font-semibold border-b border-gray-200" style="width:120px">Time</th>
                        <th class="px-3 py-2.5 text-left font-semibold border-b border-gray-200" style="width:230px">Ticket / Customer</th>
                        <th class="px-3 py-2.5 text-left font-semibold border-b border-gray-200" style="width:90px">Presence</th>
                        <th class="px-3 py-2.5 text-left font-semibold border-b border-gray-200">Activity</th>
                        <th class="px-3 py-2.5 text-left font-semibold border-b border-gray-200" style="width:110px">Status</th>
                        <th class="px-3 py-2.5 text-right font-semibold border-b border-gray-200" style="width:96px">Action</th>
                        <th class="px-3 py-2.5 font-semibold border-b border-gray-200" style="width:56px"><span class="sr-only">Add</span></th>
                    </tr>
                </thead>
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


{{-- Entri: lihat, tambah, ubah --}}
<div id="tssEntryModal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="tssEntryTitle">
    <div class="bg-white rounded-2xl p-6 w-full max-w-xl max-h-[92vh] overflow-y-auto space-y-4 shadow-2xl">
        <div class="flex items-start justify-between gap-3">
            <div><h3 class="font-bold text-gray-900 text-lg" id="tssEntryTitle">Entry</h3><div class="text-xs text-gray-500" id="tssEntrySub"></div></div>
            <button type="button" id="tssEntryClose" class="text-gray-400 hover:text-gray-700" aria-label="Close"><i class="fas fa-times"></i></button>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <label class="text-sm text-gray-700 col-span-3 sm:col-span-1">Date<input type="date" id="tssE_date" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
            <label class="text-sm text-gray-700">From<input type="time" id="tssE_from" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
            <label class="text-sm text-gray-700">To<input type="time" id="tssE_to" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
        </div>
        <div>
            <label class="text-sm text-gray-700" for="tssE_ticketQ">ID Ticket</label>
            <input type="hidden" id="tssE_ticket" value="">
            <input type="search" id="tssE_ticketQ" autocomplete="off" placeholder="Type ticket number or subject" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1">
            <div id="tssE_ticketL" class="hidden border border-gray-200 rounded-lg mt-1 max-h-48 overflow-y-auto bg-white shadow"></div>
        </div>
        <div>
            <div class="text-sm text-gray-700">Presence</div>
            <div class="inline-flex rounded-lg border border-gray-300 p-0.5 mt-1" role="group" aria-label="Presence" id="tssE_presence">
                <button type="button" data-v="onsite" class="tssPres px-4 py-1.5 rounded-md text-sm font-medium">Onsite</button>
                <button type="button" data-v="remote" class="tssPres px-4 py-1.5 rounded-md text-sm font-medium">Remote</button>
            </div>
        </div>
        <div>
            <label class="text-sm text-gray-700" for="tssE_desc">Activity Description</label>
            <textarea id="tssE_desc" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></textarea>
            <div class="text-right text-[11px] text-gray-500" id="tssE_count"></div>
        </div>
        <label class="text-sm text-gray-700 block">MD Consumed <span class="text-xs text-gray-400">(optional, man-days used on this ticket)</span>
            <input type="number" id="tssE_md" min="0" max="99" step="0.25" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1" placeholder="0"></label>
        <div id="tssE_apprWrap" class="hidden">
            <label class="text-sm text-gray-700" for="tssE_appr">This entry is Approved</label>
            <select id="tssE_appr" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"><option value="reapprove">Send for approval again (status becomes Submitted)</option><option value="keep">Keep it Approved</option></select>
        </div>
        <div id="tssE_reasonWrap">
            <label class="text-sm text-gray-700" for="tssE_reason">Reason for this change <span class="text-xs text-gray-400">(kept in the Audit Log)</span></label>
            <input type="text" id="tssE_reason" maxlength="500" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1">
        </div>
        <p id="tssE_err" class="text-xs text-red-600 hidden"></p>
        <div class="flex items-center justify-between gap-2 pt-1">
            <button type="button" id="tssE_delete" class="hidden px-3 py-2 rounded-lg border text-sm font-medium" style="border-color:#dc2626;color:#b91c1c"><i class="fas fa-trash-alt mr-1"></i>Delete</button>
            <div class="flex gap-2 ml-auto">
                <button type="button" id="tssE_cancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Close</button>
                <button type="button" id="tssE_save" class="tssPrimary px-4 py-2 rounded-lg text-sm font-medium">Save</button>
            </div>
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
        for (const id of ['tssSign', 'tssXlsx', 'tssPdf']) if ($(id)) $(id).disabled = noSig, $(id).classList.toggle('opacity-50', noSig);
    }
    const showList = () => { setView('daily'); $('tssDetail').classList.add('hidden'); $('tssList').classList.remove('hidden'); loadList(); };
    $('tssBack').onclick = () => { if (history.state?.tss) history.back(); else showList(); };
    window.addEventListener('popstate', (ev) => {
        if (root.closest('.hidden')) return;
        if (ev.state?.tss) { const t = ev.state.tss; openDetail(t.employee_id, t.year, t.month, false, t.view || 'daily'); } else if (!$('tssDetail').classList.contains('hidden')) showList();
    });
    $('tssDPeriod').onchange = () => { const [y, m] = $('tssDPeriod').value.split('-'); cur.year = +y; cur.month = +m; saveState(false); loadDetail(); };
    const qs = () => '?' + new URLSearchParams(cur);
    const confirmExport = async (kind) => { if (await askConfirm(`Export ${kind}`, `Download the ${kind} form of ${form.header.name} for ${form.header.period}?`, 'Download')) window.location = base + (kind === 'Excel' ? '/export/excel' : '/export/pdf') + qs(); };
    if ($('tssXlsx')) $('tssXlsx').onclick = () => confirmExport('Excel');
    if ($('tssPdf')) $('tssPdf').onclick = () => confirmExport('PDF');
    if ($('tssSign')) $('tssSign').onclick = async () => {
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

    function renderDaily() {
        const byDate = {};
        form.rows.forEach(r => (byDate[r.date] ||= []).push(r));
        const [sy, sm, sd] = form.range.start.split('-').map(Number), [ey, em, ed] = form.range.end.split('-').map(Number);
        const end = new Date(ey, em - 1, ed);
        let html = '';
        for (let d = new Date(sy, sm - 1, sd); d <= end; d.setDate(d.getDate() + 1)) {
            const key = iso(d), wk = d.getDay() === 0 || d.getDay() === 6, hol = form.holidays?.[key];
            const off = wk || hol, list = byDate[key] || [];
            const dateCell = (span) => `<td rowspan="${span}" class="px-4 py-2.5 align-top whitespace-nowrap ${off ? 'text-red-800' : ''}"><div class="text-xs ${off ? '' : 'text-gray-500'}">${WEEKDAYS[d.getDay()]}</div><div class="font-semibold">${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}</div>${hol ? `<div class="text-[10px] mt-0.5 text-red-700">${esc(hol)}</div>` : ''}</td>`;
            const addBtn = (span) => CAN.create ? `<td rowspan="${span}" class="px-3 py-2.5 align-top text-center"><button type="button" class="tssAdd" data-add="${key}" aria-label="Add entry on ${key}" title="Add entry"><i class="fas fa-plus text-xs"></i></button></td>` : `<td rowspan="${span}"></td>`;
            if (!list.length) {
                html += `<tr class="${off ? 'tssDayWk' : ''} tssRow">${dateCell(1)}<td colspan="6" class="px-3 py-2.5 text-xs text-gray-400">${off ? '' : 'No entry'}</td>${addBtn(1)}</tr>`;
                continue;
            }
            list.forEach((r, i) => {
                const st = STATUS[r.status] || [r.status, 'bg-gray-100 text-gray-700'];
                html += `<tr class="tssRow">${i === 0 ? dateCell(list.length) : ''}
                    <td class="px-3 py-2.5 whitespace-nowrap">${esc(r.from)} - ${esc(r.to)}<div class="text-[11px] text-gray-500">${esc(r.total)} h${r.md ? ' &middot; ' + esc(r.md) + ' MD' : ''}</div></td>
                    <td class="px-3 py-2.5"><div class="font-medium">${esc(r.ticket)}</div><div class="text-xs text-gray-500 truncate" style="max-width:210px" title="${esc(r.customer)}">${esc(r.customer)}</div></td>
                    <td class="px-3 py-2.5">${presenceBadge(r.presence_raw)}</td>
                    <td class="px-3 py-2.5 text-gray-700 ${r.over.includes('activity') ? 'bg-amber-50' : ''}">${esc(r.activity)}</td>
                    <td class="px-3 py-2.5"><span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${st[1]}">${esc(st[0])}</span>${r.status === 'rejected' ? '' : ''}</td>
                    <td class="px-3 py-2.5 text-right whitespace-nowrap"><button type="button" class="tssAct" data-open="${r.id}" aria-label="${CAN.edit ? 'View or edit' : 'View'} entry" title="${CAN.edit ? 'View / edit' : 'View'}"><i class="fas fa-eye text-xs"></i></button></td>
                    ${i === 0 ? addBtn(list.length) : ''}</tr>`;
            });
        }
        $('tssDays').innerHTML = html;
        $('tssDays').querySelectorAll('[data-open]').forEach(b => b.onclick = () => openEntry(form.rows.find(r => r.id == b.dataset.open)));
        $('tssDays').querySelectorAll('[data-add]').forEach(b => b.onclick = () => openEntry(null, b.dataset.add));
        const c = {draft: 0, submitted: 0, approved: 0, rejected: 0};
        form.rows.forEach(r => c[r.status] = (c[r.status] || 0) + 1);
        $('tssChips').innerHTML = `<span class="text-gray-600"><b>${form.rows.length}</b> entries &middot; <b>${form.total_days}</b> days &middot; <b>${form.total_hours}</b> hours</span>`
            + Object.entries(c).filter(([, n]) => n).map(([k, n]) => `<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-medium ${STATUS[k][1]}">${n} ${STATUS[k][0]}</span>`).join('');
    }

    /* Modal entri */
    let editing = null, pickedTicket = null, pres = 'remote';
    const setPres = (v) => { pres = v; document.querySelectorAll('.tssPres').forEach(b => b.classList.toggle('on', b.dataset.v === v)); };
    document.querySelectorAll('.tssPres').forEach(b => b.onclick = () => { if (!b.disabled) setPres(b.dataset.v); });
    const descCount = () => { const n = $('tssE_desc').value.length, max = SETTINGS.limit_activity; $('tssE_count').textContent = `${n} / ${max}`; $('tssE_count').className = 'text-right text-[11px] ' + (n > max ? 'text-amber-600 font-medium' : 'text-gray-500'); };
    $('tssE_desc').addEventListener('input', descCount);

    function openEntry(row, date) {
        editing = row;
        const ro = row ? !CAN.edit : !CAN.create;
        $('tssEntryTitle').textContent = row ? (ro ? 'Entry' : 'Edit entry') : 'Add entry';
        $('tssEntrySub').textContent = `${form.header.name} - ${form.header.period}`;
        $('tssE_date').min = form.range.start; $('tssE_date').max = form.range.end;
        $('tssE_date').value = row ? row.date : date;
        $('tssE_from').value = row ? row.from : '08:00'; $('tssE_to').value = row ? row.to : '17:00';
        pickedTicket = row ? row.ticket_id : null;
        $('tssE_ticketQ').value = row ? `${row.ticket}${row.customer ? ' - ' + row.customer : ''}` : '';
        setPres(row ? (row.presence_raw === 'onsite' ? 'onsite' : 'remote') : 'remote');
        $('tssE_desc').value = row ? row.description : '';
        $('tssE_md').value = row ? row.md : '';
        $('tssE_reason').value = ''; $('tssE_err').classList.add('hidden'); $('tssE_ticketL').classList.add('hidden');
        $('tssE_apprWrap').classList.toggle('hidden', !(row && row.status === 'approved' && !ro));
        $('tssE_appr').value = SETTINGS.approved_edit || 'reapprove';
        ['tssE_date', 'tssE_from', 'tssE_to', 'tssE_ticketQ', 'tssE_md', 'tssE_desc', 'tssE_reason', 'tssE_appr'].forEach(id => $(id).disabled = ro);
        document.querySelectorAll('.tssPres').forEach(b => b.disabled = ro);
        $('tssE_reasonWrap').classList.toggle('hidden', ro);
        $('tssE_save').classList.toggle('hidden', ro);
        $('tssE_delete').classList.toggle('hidden', !(row && CAN.del));
        descCount();
        $('tssEntryModal').classList.remove('hidden');
        if (!ro) $('tssE_from').focus();
    }
    const closeEntry = () => $('tssEntryModal').classList.add('hidden');
    $('tssEntryClose').onclick = $('tssE_cancel').onclick = closeEntry;

    let tkTimer;
    $('tssE_ticketQ').addEventListener('input', () => {
        pickedTicket = null; clearTimeout(tkTimer);
        tkTimer = setTimeout(async () => {
            const q = $('tssE_ticketQ').value.trim(), box = $('tssE_ticketL');
            if (q.length < 2) { box.classList.add('hidden'); return; }
            const j = await get('/tickets', {q});
            box.innerHTML = (j.data || []).map(t => `<button type="button" data-id="${t.ticket_id}" data-label="${esc(t.number + (t.customer ? ' - ' + t.customer : ''))}" class="w-full text-left px-3 py-2 text-sm hover:bg-gray-50 border-b border-gray-50"><div class="font-medium">${esc(t.number)} <span class="font-normal text-gray-500">${esc(t.customer)}</span></div><div class="text-xs text-gray-500 truncate">${esc(t.subject)}</div></button>`).join('') || '<div class="px-3 py-2 text-xs text-gray-500">No ticket found</div>';
            box.classList.remove('hidden');
            box.querySelectorAll('button').forEach(b => b.onclick = () => { pickedTicket = +b.dataset.id; $('tssE_ticketQ').value = b.dataset.label; box.classList.add('hidden'); });
        }, 300);
    });

    $('tssE_save').onclick = async () => {
        const err = $('tssE_err'); err.classList.add('hidden');
        const fail = (m) => { err.textContent = m; err.classList.remove('hidden'); };
        if (!pickedTicket) return fail('Pick a ticket from the search results.');
        if (!$('tssE_date').value || !$('tssE_from').value || !$('tssE_to').value) return fail('Date, From, and To are required.');
        if (!$('tssE_desc').value.trim()) return fail('Activity description is required.');
        if ($('tssE_reason').value.trim().length < 3) return fail('Write the reason for this change (at least 3 characters).');
        const when = `${$('tssE_date').value.split('-').reverse().join('.')} ${$('tssE_from').value}-${$('tssE_to').value}`;
        if (!await askConfirm(editing ? 'Save changes' : 'Add entry', editing ? `Save the changes to the entry on ${when}? The change is kept in the Audit Log and any signature on this form becomes invalid.` : `Add this entry on ${when} for ${form.header.name}? Any signature on this form becomes invalid.`, 'Save')) return;
        $('tssE_save').disabled = true;
        try {
            await post('/entry', {...cur, id: editing?.id || '', md_consumed: $('tssE_md').value, date: $('tssE_date').value, start_time: $('tssE_from').value, end_time: $('tssE_to').value, ticket_id: pickedTicket, presence: pres, description: $('tssE_desc').value.trim(), reason: $('tssE_reason').value.trim(), approved_edit: $('tssE_appr').value});
            closeEntry(); toast(editing ? 'Entry updated. Signatures need to be generated again.' : 'Entry added. Signatures need to be generated again.'); loadDetail();
        } catch (e) { fail(e.message); } finally { $('tssE_save').disabled = false; }
    };
    $('tssE_delete').onclick = async () => {
        const reason = $('tssE_reason').value.trim();
        if (reason.length < 3) { $('tssE_err').textContent = 'Write the reason for deleting this entry first.'; $('tssE_err').classList.remove('hidden'); $('tssE_reasonWrap').classList.remove('hidden'); $('tssE_reason').disabled = false; $('tssE_reason').focus(); return; }
        if (!await askConfirm('Delete entry', `Delete the entry on ${editing.label} (${editing.from} - ${editing.to}, ${editing.ticket})? It stays in the Audit Log.`, 'Delete')) return;
        try { await post(`/entry/${editing.id}/delete`, {employee_id: cur.employee_id, reason}); closeEntry(); toast('Entry deleted.'); loadDetail(); } catch (e) { $('tssE_err').textContent = e.message; $('tssE_err').classList.remove('hidden'); }
    };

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
