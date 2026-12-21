{{-- data-no-enhance: panel dropdown kustom ditaruh di <body>, sehingga tertutup <dialog>. --}}
{{-- Pilih baris yang diekspor: sesuai tabel, per periode, atau rentang tanggal. Kolom dipilih sesudahnya. --}}
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white';
    $label = 'block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5';
@endphp
<dialog id="tsExportModal" aria-labelledby="tsExportTitle" class="bg-white rounded-xl shadow-xl p-0">
    <div class="p-6">
        <h3 id="tsExportTitle" class="text-base font-bold text-gray-900 mb-4">Export Timesheet</h3>
        <form id="tsExportForm" class="space-y-4">
            <div>
                <label class="{{ $label }}" for="tsxRows">Rows</label>
                <select data-no-enhance id="tsxRows" class="{{ $input }}">
                    <option value="table">As shown in the table</option>
                    @foreach($exportOptions['periods'] as $p)
                        <option value="period" data-from="{{ $p['from'] }}" data-to="{{ $p['to'] }}">{{ $p['label'] }}</option>
                    @endforeach
                    <option value="custom">Custom range</option>
                </select>
            </div>
            <div id="tsxFilters" class="space-y-4" hidden>
                <div id="tsxDates" class="grid grid-cols-2 gap-4" hidden>
                    <div><label class="{{ $label }}" for="tsxFrom">From</label><input type="date" id="tsxFrom" class="{{ $input }}"></div>
                    <div><label class="{{ $label }}" for="tsxTo">To</label><input type="date" id="tsxTo" class="{{ $input }}"></div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="tsxType">Type</label>
                        <select data-no-enhance id="tsxType" class="{{ $input }}">
                            @if(count($exportOptions['types']) > 1)<option value="">All</option>@endif
                            @foreach($exportOptions['types'] as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}" for="tsxStatus">Status</label>
                        <select data-no-enhance id="tsxStatus" class="{{ $input }}">
                            <option value="approved">Approved</option>
                            <option value="submitted">Submitted</option>
                            <option value="draft">Draft</option>
                            <option value="rejected">Rejected</option>
                            <option value="">All</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="{{ $label }}" for="tsxProject">Project</label>
                    <select data-no-enhance id="tsxProject" class="{{ $input }}">
                        <option value="">All</option>
                        @foreach($exportOptions['projects'] as $project)
                            <option value="{{ $project->id }}">{{ trim(($project->io_number ? $project->io_number . ' - ' : '') . $project->name) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="tsxEmployee">Employee</label>
                    <select data-no-enhance id="tsxEmployee" class="{{ $input }}">
                        <option value="">All</option>
                        @foreach($exportOptions['employees'] as $person)<option value="{{ $person['id'] }}">{{ $person['label'] }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" id="tsxCancel" class="px-4 py-2 text-sm font-semibold text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</button>
                <button type="submit" class="px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90">Next</button>
            </div>
        </form>
    </div>
</dialog>

@push('scripts')
<style>
    #tsExportModal { margin: auto; width: min(32rem, calc(100vw - 2rem)); max-height: 90vh; }
    #tsExportModal::backdrop { background: rgba(0, 0, 0, .5); }
    #tsxFilters[hidden], #tsxDates[hidden] { display: none !important; }
</style>
<script>
(function () {
    const $ = id => document.getElementById(id);
    const modal = $('tsExportModal');   // <dialog> bawaan: tombol Esc menutupnya sendiri
    const rows = $('tsxRows');
    const sync = () => {
        $('tsxFilters').hidden = rows.value === 'table';
        $('tsxDates').hidden = rows.value !== 'custom';
        $('tsxFrom').required = $('tsxTo').required = rows.value === 'custom';
    };

    window.openTsExport = () => {
        // Tipe mengikuti tab yang sedang dibuka.
        const tab = (typeof currentFilters !== 'undefined' && currentFilters.type_filter) || window.lockedType || '';
        if ([...$('tsxType').options].some(o => o.value === tab)) $('tsxType').value = tab;
        sync();
        modal.showModal();
    };

    rows.addEventListener('change', sync);
    $('tsxCancel').addEventListener('click', () => modal.close());
    modal.addEventListener('click', e => { if (e.target === modal) modal.close(); });   // klik di luar jendela

    $('tsExportForm').addEventListener('submit', e => {
        e.preventDefault();
        if (rows.value === 'table') { modal.close(); runTsExportNow(); return; }

        const option = rows.selectedOptions[0];
        const from = rows.value === 'custom' ? $('tsxFrom').value : option.dataset.from;
        const to = rows.value === 'custom' ? $('tsxTo').value : option.dataset.to;
        if (to < from) { $('tsxTo').setCustomValidity('"To" cannot be before "From".'); $('tsxTo').reportValidity(); $('tsxTo').setCustomValidity(''); return; }

        modal.close();
        runTsExportNow({ from, to, status: $('tsxStatus').value, project_id: $('tsxProject').value || null, employee_id: $('tsxEmployee').value || null }, $('tsxType').value);
    });
})();
</script>
@endpush
