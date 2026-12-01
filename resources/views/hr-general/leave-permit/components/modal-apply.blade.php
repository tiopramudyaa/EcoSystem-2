<div id="modalApplyLeavePermit" class="fixed inset-0 z-50 hidden overflow-y-auto bg-black bg-opacity-50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl lg:max-w-5xl max-h-[90vh] overflow-y-auto transform transition-all">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between primary-gradient text-white sticky top-0 z-10">
            <div class="flex items-center gap-2.5">
                <i class="fas fa-paper-plane text-lg"></i>
                <h3 class="font-bold text-base" id="modalApplyTitle">Apply Leave / Permit</h3>
            </div>
            <button onclick="closeApplyModal()" class="text-white opacity-80 hover:opacity-100 transition-opacity">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <form id="formApplyLeavePermit" onsubmit="handleApplySubmit(event)" class="p-6 space-y-5" enctype="multipart/form-data">
            <input type="hidden" id="applyAppId" value="">

            @if(isset($isHR) && $isHR)
            <!-- ── Employee Selector for HR: Searchable Dropdown (search is inside the dropdown) ── -->
            <div class="bg-red-50 border border-red-100 rounded-xl p-4 space-y-2">
                <label class="block text-xs font-bold text-red-900 uppercase tracking-wider">
                    <i class="fas fa-user-cog text-red-600 mr-1"></i> Select Employee
                    <span class="text-[10px] text-red-400 normal-case font-normal ml-1">(search by name or Employee ID)</span>
                </label>

                <input type="hidden" id="applyEmployeeId">

                <!-- The toggle button (mirrors Bootstrap's data-bs-toggle="dropdown" pattern) -->
                <div class="relative" id="empDropdownWrapper">
                    <button type="button" id="empDropdownBtn"
                        onclick="toggleEmpDropdown()"
                        class="w-full flex items-center justify-between gap-2 bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs text-left hover:border-red-400 focus:outline-none focus:ring-2 focus:ring-red-500 transition-all">
                        <span class="flex items-center gap-2 min-w-0">
                            <i class="fas fa-user-circle text-gray-400 flex-shrink-0"></i>
                            <span id="empDropdownBtnLabel" class="truncate text-gray-500 font-medium">Select an employee...</span>
                        </span>
                        <i id="empDropdownChevron" class="fas fa-caret-down text-gray-400 flex-shrink-0 transition-transform duration-200"></i>
                    </button>

                    <!-- Dropdown panel: search at top, filtered list below -->
                    <ul id="empDropdownList"
                        class="absolute z-50 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-xl hidden"
                        style="max-height: 260px; display: flex; flex-direction: column;">

                        <!-- Search input inside the dropdown (key feature) -->
                        <li class="px-2 pt-2 pb-1 border-b border-gray-100 sticky top-0 bg-white z-10 flex-shrink-0">
                            <div class="flex items-center gap-2 border border-gray-200 rounded-lg px-2.5 py-1.5 bg-gray-50 focus-within:ring-1 focus-within:ring-red-400 focus-within:border-red-400">
                                <i class="fas fa-search text-gray-400 text-[10px]"></i>
                                <input type="text" id="applyEmployeeSearch"
                                    placeholder="Search name or employee ID..."
                                    autofocus
                                    autocomplete="off"
                                    class="flex-1 text-xs bg-transparent focus:outline-none text-gray-800 placeholder-gray-400 min-w-0"
                                    oninput="filterEmpDropdown()">
                                <button type="button" onclick="document.getElementById('applyEmployeeSearch').value=''; filterEmpDropdown();" class="text-gray-300 hover:text-gray-500 text-[10px]">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </li>

                        <div id="empDropdownItems" class="overflow-y-auto flex-1 py-1">
                        </div>
                        <li id="empDropdownEmpty" class="px-4 py-3 text-xs text-gray-400 text-center hidden list-none">
                            <i class="fas fa-search-minus mr-1"></i> No employees found.
                        </li>
                    </ul>
                </div>

                <div id="empSelectedBadge" class="hidden items-center gap-2 bg-white border border-green-200 rounded-lg px-3 py-1.5 text-xs">
                    <i class="fas fa-check-circle text-green-500 flex-shrink-0"></i>
                    <span id="empSelectedName" class="font-semibold text-gray-800 flex-1"></span>
                    <span id="empSelectedEci" class="text-gray-400 font-mono text-[10px]"></span>
                </div>
            </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-6 gap-y-5 items-start">
            {{-- Left: what and when --}}
            <div class="space-y-5">
            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Leave / Permit Type <span class="text-red-500">*</span>
                </label>
                <select id="applyTypeId" required class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all" onchange="onTypeSelectChange(); lpRefresh()">
                    <option value="" disabled selected hidden>-- Select Leave / Permit Type --</option>
                    @if(isset($activeTypes) && count($activeTypes) > 0)
                        @foreach($activeTypes as $t)
                            <option value="{{ is_object($t) ? $t->id : $t['id'] }}" 
                                    data-code="{{ is_object($t) ? $t->code : $t['code'] }}"
                                    data-requires-attachment="{{ (is_object($t) ? $t->requires_attachment : !empty($t['requires_attachment'])) ? '1' : '0' }}"
                                    data-requires-backup="{{ (is_object($t) ? $t->requires_backup : !empty($t['requires_backup'])) ? '1' : '0' }}"
                                    data-requires-notice="{{ (is_object($t) ? $t->requires_notice : !empty($t['requires_notice'])) ? '1' : '0' }}">
                                {{ is_object($t) ? $t->name : $t['name'] }} ({{ is_object($t) ? $t->code : $t['code'] }}) - {{ strtoupper(is_object($t) ? $t->category : $t['category']) }}
                            </option>
                        @endforeach
                    @endif
                </select>
                <span id="quotaHintText" class="text-xs text-gray-500 mt-1 block hidden"></span>
            </div>

            <!-- Leave Duration Mode (Full Day vs Half Day) -->
            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Leave Duration Mode <span class="text-red-500">*</span>
                </label>
                <select id="applyDayType" class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all" onchange="onDayTypeChange(); lpRefresh()">
                    <option value="full" selected>Full Day (1.0 Day / Multi-day)</option>
                    <option value="half">Half-Day Leave (0.5 Day)</option>
                </select>
            </div>

            <!-- Half-Day WFH Continuation Prompt (Shown only when Half-Day is selected) -->
            <div id="wfhPromptWrapper" class="p-3.5 rounded-xl border border-indigo-200 bg-indigo-50/80 space-y-2 hidden">
                <label class="block text-xs font-bold text-indigo-950 uppercase tracking-wider">
                    <i class="fas fa-laptop-house text-indigo-600 mr-1"></i> Work From Home (WFH) Continuation Prompt <span class="text-red-500">*</span>
                </label>
                <p class="text-xs text-indigo-800 font-medium">Please indicate whether work-from-home (WFH) will continue or not:</p>
                <select id="applyWfhOption" class="w-full text-xs sm:text-sm border border-indigo-300 rounded-lg px-3 py-2.5 bg-white focus:ring-2 focus:ring-indigo-500 font-semibold text-gray-800">
                    <option value="wfh_continue">Continue working via WFH (Work From Home for remaining half day)</option>
                    <option value="wfh_off">No WFH / Off (Not working for the remainder of the day)</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        Start Date <span class="text-red-500">*</span>
                    </label>
                    <input type="date" id="applyStartDate" required min="{{ isset($isHR) && $isHR ? '' : date('Y-m-d') }}" class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all" onchange="calculateDaysPreview(); lpRefresh()">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                        End Date <span class="text-red-500">*</span>
                    </label>
                    <input type="date" id="applyEndDate" required min="{{ isset($isHR) && $isHR ? '' : date('Y-m-d') }}" class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all" onchange="calculateDaysPreview(); lpRefresh()">
                </div>
            </div>

            <p class="text-[11px] text-gray-500 -mt-2 flex items-start gap-1.5">
                <i class="fas fa-info-circle mt-0.5 text-gray-400"></i>
                <span>Only weekdays (Mon-Fri) are counted against your quota.</span>
            </p>

            <!-- Earliest selectable date for planned leave (D-minimum of Leave & Permit Settings); earlier days are greyed out in the calendar -->
            <div id="lpDateRule" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 space-y-2">
                <p id="lpDateRuleText" class="font-semibold"></p>
                <label id="lpUrgentWrap" class="hidden flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" id="applyUrgent" onchange="lpApplyMin(); lpRefresh()" class="mt-0.5 rounded text-red-600 focus:ring-red-500">
                    <span><span class="font-semibold">This is an urgent case</span><span class="block font-normal text-amber-800">Unlocks earlier dates. Needs a justification.</span></span>
                </label>
            </div>

            <div id="daysCountBadge" class="p-3 rounded-xl bg-gray-50 border border-gray-200 flex items-center justify-between text-xs hidden">
                <span class="font-semibold text-gray-600">Calculated Business Days <span class="font-normal text-gray-400">(weekends excluded)</span>:</span>
                <span class="font-bold primary-text text-sm" id="daysCountValue">0 days</span>
            </div>

            <div id="applyQuotaWarningBanner" class="p-3.5 rounded-xl border border-red-200 bg-red-50 text-red-800 text-xs hidden items-center gap-2.5">
                <i class="fas fa-exclamation-triangle text-red-600 text-base flex-shrink-0"></i>
                <div>
                    <strong class="block">Quota Limit Exceeded!</strong>
                    <span id="applyQuotaWarningText" class="text-[11px]">The requested duration exceeds your available quota balance for this leave type. Application cannot be submitted.</span>
                </div>
            </div>

            </div>
            {{-- Right: notice, cover and details --}}
            <div class="space-y-5">
            <!-- Advance notice: shown for the types that ask for it; the server decides again on submit -->
            <div id="lpNoticeBox" class="hidden rounded-xl border p-3.5 text-xs">
                <p id="lpNoticeMessage" class="font-semibold"></p>
                <div id="lpJustWrap" class="hidden mt-2.5">
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Justification <span class="text-red-500">*</span></label>
                    <textarea id="applyNoticeJustification" rows="2" maxlength="1000" oninput="lpCount()" placeholder="Why is this request late or urgent?"
                        class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all"></textarea>
                    <p class="text-[11px] text-gray-500 mt-1"><span id="lpJustCount">0</span> / <span id="lpJustMin">20</span> characters minimum. HR reads this first.</p>
                </div>
            </div>

            <!-- Backup: agreed with a colleague outside the system first, then named here -->
            <div id="lpBackupWrap" class="hidden space-y-3 rounded-xl border border-indigo-200 bg-indigo-50/60 p-4">
                <div>
                    <label class="block text-xs font-bold text-indigo-950 uppercase tracking-wider">
                        <i class="fas fa-people-arrows text-indigo-600 mr-1"></i> Backup <span class="text-red-500">*</span>
                    </label>
                    <p class="text-[11px] text-indigo-800 mt-0.5">Agree with a colleague first, then choose them. No backup needed? Choose that only if your supervisor agrees.</p>
                </div>
                <input type="hidden" id="applyBackupId">
                <input type="hidden" id="applyNoBackup" value="0">
                <div class="relative" id="lpBackupDropdown">
                    <button type="button" id="lpBackupBtn" onclick="lpToggleBackup()"
                        class="w-full flex items-center justify-between gap-2 bg-white border border-gray-300 rounded-lg px-3 py-2.5 text-xs sm:text-sm text-left hover:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all">
                        <span class="flex items-center gap-2 min-w-0">
                            <i class="fas fa-user-friends text-gray-400 flex-shrink-0"></i>
                            <span id="lpBackupLabel" class="truncate text-gray-500 font-medium">Choose a backup...</span>
                        </span>
                        <i class="fas fa-caret-down text-gray-400 flex-shrink-0"></i>
                    </button>
                    <div id="lpBackupPanel" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-xl">
                        <div class="p-2 border-b border-gray-100">
                            <div class="flex items-center gap-2 border border-gray-200 rounded-lg px-2.5 py-1.5 bg-gray-50 focus-within:ring-1 focus-within:ring-indigo-400">
                                <i class="fas fa-search text-gray-400 text-[10px]"></i>
                                <input type="text" id="lpBackupQuery" autocomplete="off" placeholder="Search name or employee ID..." oninput="lpBackupSearch()"
                                    class="flex-1 text-xs bg-transparent focus:outline-none text-gray-800 placeholder-gray-400 min-w-0">
                            </div>
                        </div>
                        <ul id="lpBackupList" class="max-h-56 overflow-y-auto py-1 text-xs"></ul>
                    </div>
                </div>
                <p id="lpNoBackupNote" class="hidden text-[11px] text-indigo-800"><i class="fas fa-info-circle mr-1"></i>You confirm your supervisor agrees. Approvers see this.</p>
                <div id="lpHandoverWrap">
                    <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">Handover notes <span class="text-red-500">*</span></label>
                    <textarea id="applyHandoverNotes" rows="2" maxlength="2000" placeholder="What does your backup take over while you are away? Open tasks, deadlines, who to contact..."
                        class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition-all"></textarea>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Reason / Purpose <span class="text-red-500">*</span>
                </label>
                <textarea id="applyReason" rows="3" required placeholder="State your detailed reason..." class="w-full text-xs sm:text-sm border border-gray-300 rounded-lg px-3 py-2.5 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all"></textarea>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700 uppercase tracking-wider mb-1">
                    Attachment <span id="attachmentRequiredAsterisk" class="text-red-500 hidden">* (Required for Doctor Note / Event)</span>
                </label>
                <input type="file" id="applyAttachment" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" onchange="validateAttachmentSize(this)" class="w-full text-xs border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-red-500 focus:border-red-500 transition-all file:mr-3 file:py-1 file:px-2.5 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-red-50 file:text-red-700 hover:file:bg-red-100">
                <p class="text-[11px] text-gray-500 mt-1">Accepted formats: PDF, JPG, PNG, DOC (<strong>Max 1MB</strong>). Required for doctor's note or medical events.</p>
            </div>

            </div>
            </div>

            <div class="pt-4 border-t border-gray-100 flex items-center justify-end gap-3">
                <button type="button" onclick="closeApplyModal()" class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" id="btnSubmitApply" disabled class="px-6 py-2.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all shadow-sm disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:opacity-40">
                    Submit Application
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // ── Planning rules of a request: advance notice, backup, handover (the server decides again on submit) ──
    // The notice policy as saved in Leave & Permit Settings: the calendar follows it.
    const LP_RULES = @json(['min' => \App\Models\LeavePermitSetting::current()->min_notice_days, 'standard' => \App\Models\LeavePermitSetting::current()->standard_notice_days, 'urgent' => (bool) \App\Models\LeavePermitSetting::current()->allow_urgent_exception]);
    let lpNotice = null, lpTimer = null, lpSearchTimer = null;
    const lpEl = id => document.getElementById(id);
    const lpEsc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const lpOnBehalf = () => (typeof isHR !== 'undefined' && isHR && (lpEl('applyEmployeeId') || {}).value);   // HR logging for someone else is never blocked

    function lpFlags() {
        const sel = lpEl('applyTypeId');
        const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
        return { backup: !!opt && opt.getAttribute('data-requires-backup') === '1', notice: !!opt && opt.getAttribute('data-requires-notice') === '1' };
    }

    const lpIso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    /** Grey out the calendar days below the minimum notice (planned leave types, employees only). HR logging is never locked. */
    function lpApplyMin() {
        const f = lpFlags(), s = lpEl('applyStartDate'), e = lpEl('applyEndDate');
        const hr = typeof isHR !== 'undefined' && isHR;
        const today = new Date(); today.setHours(0, 0, 0, 0);
        const urgentOn = LP_RULES.urgent && lpEl('applyUrgent').checked;
        const locked = f.notice && !hr && !urgentOn;

        let min = hr ? '' : lpIso(today);
        if (locked) { const d = new Date(today); d.setDate(d.getDate() + LP_RULES.min); min = lpIso(d); }
        s.min = min; e.min = min;

        lpEl('lpDateRule').classList.toggle('hidden', !(f.notice && !hr));
        lpEl('lpUrgentWrap').classList.toggle('hidden', !LP_RULES.urgent);
        lpEl('lpUrgentWrap').classList.toggle('flex', LP_RULES.urgent);
        lpEl('lpDateRuleText').textContent = locked
            ? `Earliest date: ${min} (${LP_RULES.min} days notice).` + (LP_RULES.urgent ? '' : ' Urgent? Ask HR to log it.')
            : `Urgent case: earlier dates are open.`;

        let cleared = false;
        [s, e].forEach(el => { if (min && el.value && el.value < min) { el.value = ''; cleared = true; } });
        if (cleared && typeof showToast === 'function') showToast(`The date was cleared: the earliest date for this leave is ${min}.`, 'warning');
        if (cleared) calculateDaysPreview();
    }

    function lpRefresh() { clearTimeout(lpTimer); lpTimer = setTimeout(lpRefreshNow, 180); }

    async function lpRefreshNow() {
        lpApplyMin();
        const f = lpFlags(), start = lpEl('applyStartDate').value, typeId = lpEl('applyTypeId').value;
        lpEl('lpBackupWrap').classList.toggle('hidden', !f.backup);

        const box = lpEl('lpNoticeBox'), msg = lpEl('lpNoticeMessage'), just = lpEl('lpJustWrap');
        if (!f.notice || !start || !typeId) { box.classList.add('hidden'); lpNotice = null; lpValidate(); return; }

        try {
            const emp = (lpEl('applyEmployeeId') || {}).value || '';
            const res = await fetch(`/api/hr-general/leave-permit/notice-preview?type_id=${typeId}&start_date=${start}&employee_id=${emp}`, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            if (!json.success) { box.classList.add('hidden'); lpValidate(); return; }
            lpNotice = json.data;
        } catch (e) { lpValidate(); return; }

        const tone = { standard: 'border-green-200 bg-green-50 text-green-800', short: 'border-amber-200 bg-amber-50 text-amber-800', urgent: 'border-red-200 bg-red-50 text-red-800' }[lpNotice.tier];
        box.className = `rounded-xl border p-3.5 text-xs ${tone}`;
        msg.textContent = lpNotice.blocked ? lpNotice.message
            : ({ standard: `On time (${lpNotice.days} days ahead).`,
                 short: `Short notice (${lpNotice.days} days ahead, standard is ${LP_RULES.standard}). Add a reason.`,
                 urgent: `Urgent exception (${lpNotice.days} days ahead). Explain why; HR checks it first.` }[lpNotice.tier]);
        just.classList.toggle('hidden', !lpNotice.needs_justification);
        lpEl('lpJustMin').textContent = lpNotice.min_chars;
        lpCount();
        lpValidate();
    }

    /** Submit stays off until every required (*) field is complete. The server checks again. */
    function lpValidate() {
        const btn = lpEl('btnSubmitApply');
        if (!btn) return;
        const f = lpFlags(), onBehalf = lpOnBehalf(), editing = !!lpEl('applyAppId').value;
        const opt = lpEl('applyTypeId').selectedOptions[0];
        const miss = [];
        if (typeof isHR !== 'undefined' && isHR && !lpEl('applyEmployeeId').value) miss.push('employee');
        if (!lpEl('applyTypeId').value) miss.push('leave type');
        if (!lpEl('applyStartDate').value) miss.push('start date');
        if (!lpEl('applyEndDate').value) miss.push('end date');
        if (!lpEl('applyReason').value.trim()) miss.push('reason');
        if (opt && opt.getAttribute('data-requires-attachment') === '1' && !editing && !(lpEl('applyAttachment').files || []).length) miss.push('attachment');
        if (f.notice && lpNotice && lpNotice.needs_justification && !onBehalf && lpEl('applyNoticeJustification').value.trim().length < lpNotice.min_chars) miss.push('justification');
        if (f.backup && !onBehalf) {
            const none = lpEl('applyNoBackup').value === '1', backup = lpEl('applyBackupId').value;
            if (!backup && !none) miss.push('backup');
            else if (backup && lpEl('applyHandoverNotes').value.trim().length < 10) miss.push('handover notes');
        }
        btn.disabled = miss.length > 0;
        btn.title = miss.length ? 'Still needed: ' + miss.join(', ') : '';
    }
    document.getElementById('formApplyLeavePermit').addEventListener('input', lpValidate);
    document.getElementById('formApplyLeavePermit').addEventListener('change', lpValidate);

    function lpCount() { lpEl('lpJustCount').textContent = lpEl('applyNoticeJustification').value.trim().length; }

    // Backup picker
    let lpSearchSeq = 0;
    function lpBackupSearch() {
        clearTimeout(lpSearchTimer);
        lpSearchTimer = setTimeout(async () => {
            const seq = ++lpSearchSeq;   // a slower, older answer must not overwrite the newest one
            const q = lpEl('lpBackupQuery').value.trim();
            const emp = (lpEl('applyEmployeeId') || {}).value || '';
            const url = `/api/hr-general/leave-permit/backup-candidates?q=${encodeURIComponent(q)}&start=${lpEl('applyStartDate').value}&end=${lpEl('applyEndDate').value}&employee_id=${emp}`;
            const list = lpEl('lpBackupList');
            // "No backup needed" always leads the list (hidden only when the search text does not match it)
            const noneRow = (!q || q === '-' || (q.length >= 2 && 'no backup needed'.startsWith(q.toLowerCase())))
                ? `<li class="px-3 py-2 hover:bg-indigo-50 cursor-pointer border-b border-gray-100" onclick="lpPickNone()"><span class="font-semibold text-gray-800">- No backup needed</span><span class="block text-[10px] text-gray-500">I already agreed this with my supervisor</span></li>` : '';
            try {
                const json = await (await fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })).json();
                if (seq !== lpSearchSeq) return;
                const rows = (json.data || []).map(p => p.unavailable
                    ? `<li class="px-3 py-2 text-gray-400 cursor-not-allowed"><span class="font-semibold">${lpEsc(p.name)}</span> <span class="text-[10px]">on leave in these dates</span></li>`
                    : `<li class="px-3 py-2 hover:bg-indigo-50 cursor-pointer" onclick="lpPickBackup(${p.id}, '${lpEsc(p.name).replace(/'/g, '&#39;')}')"><span class="font-semibold text-gray-800">${lpEsc(p.name)}</span> <span class="text-gray-400 font-mono text-[10px]">${lpEsc(p.eci)}</span>${p.detail ? `<span class="block text-[10px] text-gray-500">${lpEsc(p.detail)}</span>` : ''}</li>`).join('');
                list.innerHTML = noneRow + (rows || (noneRow ? '' : '<li class="px-3 py-3 text-center text-gray-400">No colleague found.</li>'));
            } catch (e) { list.innerHTML = noneRow || '<li class="px-3 py-3 text-center text-gray-400">Could not load colleagues.</li>'; }
        }, 150);
    }
    function lpToggleBackup() {
        const panel = lpEl('lpBackupPanel');
        const open = panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !open);
        if (open) { lpEl('lpBackupQuery').value = ''; lpBackupSearch(); setTimeout(() => lpEl('lpBackupQuery').focus(), 40); }
    }
    function lpSetBackupLabel(text, chosen) {
        const l = lpEl('lpBackupLabel');
        l.textContent = text;
        l.classList.toggle('text-gray-500', !chosen); l.classList.toggle('text-gray-900', chosen); l.classList.toggle('font-semibold', chosen);
        lpEl('lpBackupPanel').classList.add('hidden');
    }
    function lpPickBackup(id, name) {
        lpEl('applyBackupId').value = id; lpEl('applyNoBackup').value = '0';
        lpSetBackupLabel(name.replace(/&#39;/g, "'"), true);
        lpEl('lpHandoverWrap').classList.remove('hidden'); lpEl('lpNoBackupNote').classList.add('hidden');
        lpValidate();
    }
    function lpPickNone() {
        lpEl('applyBackupId').value = ''; lpEl('applyNoBackup').value = '1';
        lpSetBackupLabel('- No backup needed (agreed with my supervisor)', true);
        lpEl('lpHandoverWrap').classList.add('hidden'); lpEl('lpNoBackupNote').classList.remove('hidden');
        lpValidate();
    }
    function lpClearBackupSilently() {
        lpEl('applyBackupId').value = ''; lpEl('applyNoBackup').value = '0';
        lpSetBackupLabel('Choose a backup...', false);
        lpEl('lpHandoverWrap').classList.remove('hidden'); lpEl('lpNoBackupNote').classList.add('hidden');
    }
    document.addEventListener('click', e => { if (!e.target.closest('#lpBackupDropdown')) lpEl('lpBackupPanel')?.classList.add('hidden'); });

    function lpReset() {
        lpEl('applyTypeId').value = '';   // the first open shows the placeholder, never a leave type
        lpClearBackupSilently();
        lpEl('applyHandoverNotes').value = ''; lpEl('applyNoticeJustification').value = '';
        lpEl('applyUrgent').checked = false; lpApplyMin();
        lpEl('lpBackupWrap').classList.add('hidden'); lpEl('lpNoticeBox').classList.add('hidden'); lpNotice = null;
        lpValidate();
    }
    /** Fill the planning fields when an application is opened for edit. */
    function lpFill(app) {
        lpEl('applyHandoverNotes').value = app.handover_notes || '';
        lpEl('applyNoticeJustification').value = app.notice_justification || '';
        lpEl('applyUrgent').checked = app.notice_tier === 'urgent';
        if (app.backup_employee_id) lpPickBackup(app.backup_employee_id, app.backup_display_name || 'Backup');
        else if (app.no_backup) lpPickNone();
        else lpClearBackupSilently();
        lpRefreshNow();
    }
    /** Check the planning rules and add the fields to the form data. Returns the problem text, or null when fine. */
    function lpAppend(formData) {
        const f = lpFlags(), onBehalf = lpOnBehalf();
        const noBackup = lpEl('applyNoBackup').value === '1';
        const backup = lpEl('applyBackupId').value, handover = lpEl('applyHandoverNotes').value.trim(), why = lpEl('applyNoticeJustification').value.trim();

        if (f.notice && lpNotice && lpNotice.blocked) return lpNotice.message;
        if (f.notice && lpNotice && lpNotice.needs_justification && !onBehalf && why.length < lpNotice.min_chars) { lpEl('applyNoticeJustification').focus(); return `Write the justification (at least ${lpNotice.min_chars} characters).`; }
        if (f.backup && !onBehalf) {
            if (!backup && !noBackup) return 'Choose your backup, or choose "No backup needed" if you agreed that with your supervisor.';
            if (backup && handover.length < 10) { lpEl('applyHandoverNotes').focus(); return 'Write the handover notes (at least 10 characters).'; }
        }
        if (f.backup && backup) formData.append('backup_employee_id', backup);
        if (f.backup && noBackup && !backup) formData.append('no_backup', '1');
        if (f.backup && backup) formData.append('handover_notes', handover);
        if (f.notice && why) formData.append('notice_justification', why);
        return null;
    }

    // Weekdays (Mon-Fri) between two yyyy-mm-dd strings, inclusive. Mirrors the server's diffInDaysFiltered(!isWeekend)
    // so the preview/quota check match what is actually saved. Parsed as local dates to avoid timezone shifts.
    function countBusinessDays(startStr, endStr) {
        const [sy, sm, sd] = startStr.split('-').map(Number);
        const [ey, em, ed] = endStr.split('-').map(Number);
        const cur = new Date(sy, sm - 1, sd);
        const end = new Date(ey, em - 1, ed);
        let days = 0;
        while (cur <= end) {
            const dow = cur.getDay();
            if (dow !== 0 && dow !== 6) days++;
            cur.setDate(cur.getDate() + 1);
        }
        return days > 0 ? days : 1; // server treats a weekend-only range as 1 day
    }

    // Quota-left hint text, always naming the selected leave type so it is clear the balance is per type, not overall.
    function quotaHintFor(qItem) {
        const label = `${qItem.type_name} (${qItem.type_code})`;
        const scope = qItem.is_monthly_reset ? 'this month only' : 'this leave type only';
        return qItem.remaining_quota <= 0
            ? `⚠️ Quota for ${label} is exhausted (${scope}).`
            : `Remaining quota for ${label}: ${qItem.remaining_quota} day(s) - ${scope}, other leave types have their own balance.`;
    }

    function validateAttachmentSize(input) {
        if (input.files && input.files[0]) {
            const file = input.files[0];
            const maxSizeInBytes = 1024 * 1024; // 1MB
            if (file.size > maxSizeInBytes) {
                const sizeMB = (file.size / (1024 * 1024)).toFixed(2);
                input.value = '';
                if (typeof showToast === 'function') {
                    showToast(`Attachment file size exceeds 1MB limit (Current file: ${sizeMB} MB). Please select a file smaller than 1MB.`, 'warning');
                }
            }
        }
    }
</script>
