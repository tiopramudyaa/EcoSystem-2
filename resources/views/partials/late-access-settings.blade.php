{{-- Pengaturan Late Access. Disertakan oleh late-access-queue, memakai _lateSettings dan helper di sana. --}}
@if(\App\Support\LateAccessApproval::canManageSettings(\App\Models\Employee::find(session('user')['id'] ?? 0)))
<div id="lateSettingsModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4" style="z-index:60">
    <div class="bg-white rounded-xl p-6 w-full max-h-[90vh] overflow-y-auto space-y-4" style="max-width:49rem">
        <h3 class="font-bold text-gray-900">Late Access settings</h3>
        <div class="border border-gray-200 rounded-lg p-3 space-y-2">
            <p class="text-sm font-bold text-gray-900">Access duration</p>
            <p class="text-[11px] text-gray-500">Counted from the RPMO approval, for Back Date and Closed Period.</p>
            <div class="flex items-center gap-2 text-sm text-gray-800"><input type="radio" name="lsMode" id="lsDays" class="w-4 h-4"><label for="lsDays">Open for</label><input id="lsN" type="number" min="1" max="{{ \App\Support\LateAccessSettings::MAX_DAYS }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" style="width:80px" aria-label="Days">days <span id="lsH" class="text-xs text-gray-500"></span></div>
            <div class="flex items-center gap-2 text-sm text-gray-800"><input type="radio" name="lsMode" id="lsDate" class="w-4 h-4"><label for="lsDate">Until a fixed deadline</label><input id="lsD" type="datetime-local" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" aria-label="Deadline"></div>
        </div>
        <div class="border border-gray-200 rounded-lg p-3 space-y-3">
            @php $fieldModes = ['required' => 'Required', 'optional' => 'Optional, can be skipped', 'off' => 'Do not ask']; @endphp
            @foreach([
                ['lsReason', 'Reason when requesting', 'Filled in by the employee in Request Late Access.', $fieldModes],
                ['lsNotes', 'Notes when approving', 'Filled in by Head and RPMO. Rejecting always asks for a reason.', $fieldModes],
                ['lsShow', 'Reason and notes in the approval list', 'What Head and RPMO see under Late Access Requests. The data stays saved.', ['show' => 'Show', 'link' => 'Hide, open with View reason', 'hide' => 'Hide']],
            ] as [$name, $title, $help, $choices])
            <div role="radiogroup" aria-label="{{ $title }}">
                <p class="text-sm font-bold text-gray-900">{{ $title }}</p>
                <p class="text-[11px] text-gray-500">{{ $help }}</p>
                <div class="flex flex-wrap gap-4 mt-2 text-sm text-gray-800">
                    @foreach($choices as $value => $label)
                    <label class="flex items-center gap-2"><input type="radio" name="{{ $name }}" value="{{ $value }}" class="w-4 h-4">{{ $label }}</label>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
        <div class="border border-gray-200 rounded-lg p-3 space-y-3">
            <div class="flex items-start gap-2">
                <input id="lsRem" type="checkbox" class="mt-1">
                <label for="lsRem" class="text-sm text-gray-800"><b>Remind the employee to fill in the timesheet</b><br><span class="text-[11px] text-gray-500">Sent only to the person who made the request. Stops when the timesheet is filled in or the access ends.</span></label>
            </div>
            <div id="lsRemBody" class="space-y-2">
                <div id="lsList" class="space-y-2"></div>
                <button type="button" id="lsAdd" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-medium text-gray-700"><i class="fas fa-plus mr-1"></i>Add reminder</button>
                <p class="text-[11px] text-gray-500" id="lsEx"></p>
            </div>
        </div>
        <div class="flex justify-between gap-2">
            <button type="button" id="lsReset" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Reset to default</button>
            <div class="flex gap-2"><button type="button" id="lsCancel" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Cancel</button><button type="button" id="lsSave" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium">Save settings</button></div>
        </div>
    </div>
</div>
<script>
(function () {
    const DEFAULTS = @json(\App\Support\LateAccessSettings::DEFAULTS);
    const MAX_REMINDERS = {{ \App\Support\LateAccessSettings::MAX_REMINDERS }};
    const MAX_DAYS = {{ \App\Support\LateAccessSettings::MAX_DAYS }};
    const OFFICE = [{{ \App\Support\LateAccessSettings::OFFICE_START }}, {{ \App\Support\LateAccessSettings::OFFICE_END }}];
    const INPUT = 'border border-gray-300 rounded-lg px-3 py-2 text-sm';
    const $ = id => document.getElementById(id);
    const copy = o => JSON.parse(JSON.stringify(o));
    const clamp = (v, lo, hi, fallback) => Math.max(lo, Math.min(hi, parseInt(v, 10) || fallback));
    const FIELDS = [['lsReason', 'reason'], ['lsNotes', 'notes'], ['lsShow', 'show']];
    let form = null;

    // Contoh jam kirim, aturannya sama dengan LateAccessSettings::reminderTimes().
    function reminderTimes(from) {
        const until = lateAccessUntil(from, form), times = [];
        form.reminders.forEach(r => {
            const d = new Date(from);
            if (r.type === 'after') {
                d.setHours(d.getHours() + r.n);
                if (d.getDate() !== from.getDate() || d.getHours() < OFFICE[0] || d.getHours() * 60 + d.getMinutes() > OFFICE[1] * 60) return;
            } else {
                if (r.type === 'next') d.setDate(d.getDate() + r.n);
                const [h, m] = (r.at || '00:00').split(':').map(Number);
                d.setHours(h, m, 0, 0);
            }
            if (d > from && d < until && !times.some(t => +t === +d)) times.push(d);
        });
        return times.sort((a, b) => a - b);
    }

    function example(hour) {
        const from = new Date();
        from.setHours(hour, 0, 0, 0);
        const times = reminderTimes(from).map(t => (t.getDate() === from.getDate() ? '' : t.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' ') + `${_exPad(t.getHours())}:${_exPad(t.getMinutes())}`);
        return `Example: approved today at ${_exPad(hour)}:00, reminders at ${times.join(', ') || '-'}`;
    }

    function reminderRow(r, i) {
        const option = (v, label) => `<option value="${v}" ${r.type === v ? 'selected' : ''}>${label}</option>`;
        const number = (max, label) => `<input data-i="${i}" data-k="n" type="number" min="1" max="${max}" value="${r.n}" class="${INPUT}" style="width:64px" aria-label="${label}">`;
        const time = `<input data-i="${i}" data-k="at" type="time" value="${r.at}" class="${INPUT}" style="width:115px" aria-label="Time">`;
        const value = r.type === 'after' ? `${number(8, 'Hours')} hour(s)` : (r.type === 'next' ? `${number(MAX_DAYS, 'Days later')} day(s) later at ${time}` : `at ${time}`);
        return `<div class="flex flex-wrap items-center gap-2 text-sm text-gray-800">
            <span class="text-xs font-semibold text-gray-600" style="width:84px">Reminder ${i + 1}</span>
            <div style="width:238px"><select data-i="${i}" data-k="type" class="${INPUT} w-full" aria-label="When">${option('after', 'Hours after approval')}${option('same', 'Same day, after office hours')}${option('next', 'Following day')}</select></div>
            ${value}
            <button type="button" data-remove="${i}" aria-label="Remove reminder ${i + 1}" class="text-gray-400 hover:text-red-600 px-2"><i class="fas fa-trash text-xs"></i></button>
        </div>`;
    }

    function draw() {
        $('lsDays').checked = form.mode === 'days';
        $('lsDate').checked = form.mode === 'date';
        $('lsN').value = form.days;
        $('lsN').disabled = form.mode !== 'days';
        $('lsD').value = form.deadline || '';
        $('lsD').disabled = form.mode !== 'date';
        $('lsH').textContent = `(${form.days * 24} hours)`;
        FIELDS.forEach(([name, k]) => document.getElementsByName(name).forEach(el => { el.checked = el.value === form[k]; }));
        $('lsRem').checked = form.remind;
        $('lsRemBody').classList.toggle('hidden', !form.remind);
        $('lsList').innerHTML = form.reminders.map(reminderRow).join('');
        $('lsAdd').classList.toggle('hidden', form.reminders.length >= MAX_REMINDERS);
        $('lsEx').innerHTML = `${example(10)}<br>${example(16)}`;
    }

    window.openLateSettings = () => {
        form = copy(_lateSettings);
        draw();
        $('lateSettingsModal').classList.remove('hidden');
    };
    const close = () => $('lateSettingsModal').classList.add('hidden');

    $('lsDays').onchange = $('lsDate').onchange = () => {
        form.mode = $('lsDays').checked ? 'days' : 'date';
        if (form.mode === 'date' && !form.deadline) {
            const d = lateAccessUntil(new Date(), { mode: 'days', days: form.days });
            form.deadline = `${d.getFullYear()}-${_exPad(d.getMonth() + 1)}-${_exPad(d.getDate())}T17:00`;
        }
        draw();
    };
    $('lsN').onchange = e => { form.days = clamp(e.target.value, 1, MAX_DAYS, DEFAULTS.days); draw(); };
    $('lsD').onchange = e => { form.deadline = e.target.value; draw(); };
    FIELDS.forEach(([name, k]) => document.getElementsByName(name).forEach(el => { el.onchange = () => { form[k] = el.value; }; }));
    $('lsRem').onchange = e => { form.remind = e.target.checked; draw(); };
    $('lsList').addEventListener('change', e => {
        const { i, k } = e.target.dataset;
        if (i === undefined) return;
        const r = form.reminders[i];
        if (k === 'type') {
            r.type = e.target.value;
            Object.assign(r, DEFAULTS.reminders.find(d => d.type === r.type));
        } else if (k === 'n') {
            r.n = clamp(e.target.value, 1, r.type === 'after' ? 8 : MAX_DAYS, 1);
        } else if (e.target.value) {
            r.at = e.target.value;
        }
        draw();
    });
    $('lsList').addEventListener('click', e => {
        const b = e.target.closest('[data-remove]');
        if (b) { form.reminders.splice(+b.dataset.remove, 1); draw(); }
    });
    $('lsAdd').onclick = () => { form.reminders.push({ type: 'next', n: 1, at: '13:00' }); draw(); };
    $('lsReset').onclick = () => { form = copy(DEFAULTS); draw(); };
    $('lsCancel').onclick = close;
    $('lsSave').onclick = async () => {
        $('lsSave').disabled = true;
        try {
            const res  = await fetch('/api/periods/late-access/settings', { method: 'POST', headers: _exHeaders(), credentials: 'same-origin', body: JSON.stringify(form) });
            const data = await _exRead(res);
            showNotification(data.message || 'The settings could not be saved. Please try again.', data.success ? 'success' : 'error');
            if (data.success) { _lateSettings = data.data; close(); renderExRequests(); }
        } catch (e) {
            showNotification(_exOffline, 'error');
        } finally {
            $('lsSave').disabled = false;
        }
    };
})();
</script>
@endif
