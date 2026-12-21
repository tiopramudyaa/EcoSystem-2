@extends('dashboard')

@section('title', 'Reimbursement - Create from Timesheet')
@section('page-title', 'Reimbursement')
@section('page-subtitle', 'Create from timesheets')

@section('content')
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white';
    $label = 'block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5';
    $th    = 'px-3 py-2.5 text-left text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap border-b border-gray-200';
    $td    = 'px-3 py-2.5 text-sm text-gray-700 border-b border-gray-100 align-top';
    $rp    = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
@endphp

@include('hr-general.reimbursement.components.hub-tabs')

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-blue-900 bg-blue-50 border border-blue-200 rounded-lg px-4 py-3">
        <p>Step 2 of 2. Check the days, amounts and receivers, then create. All entries of a chosen date are counted together.</p>
        <a href="{{ route('general.reimbursement.from-timesheet') }}" class="font-semibold underline">Back to the entry list</a>
    </div>

        @foreach($result['problems'] as $problem)
            <p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">{{ $problem }}</p>
        @endforeach

        <form method="POST" action="{{ route('general.reimbursement.from-timesheet.store') }}" class="space-y-4" data-create-form>
        @csrf
        <input type="hidden" name="entry_ids" value="{{ $entryIds }}">

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="{{ $th }}"><input type="checkbox" id="pickAll" checked aria-label="Select all"></th>
                        <th class="{{ $th }}">Employee</th>
                        <th class="{{ $th }}">Charged to</th>
                        <th class="{{ $th }}">Paid to</th>
                        <th class="{{ $th }}">Receipt No.</th>
                        <th class="{{ $th }} text-right">Days</th>
                        <th class="{{ $th }} text-right">Rate</th>
                        <th class="{{ $th }} text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($result['rows'] as $row)
                        <tr>
                            <td class="{{ $td }}"><input type="checkbox" name="picks[]" value="{{ $row['key'] }}" data-pick data-amount="{{ $row['amount'] }}" @checked(old('picks') === null || in_array($row['key'], (array) old('picks'), true)) aria-label="Select {{ $row['employee'] }}"></td>
                            <td class="{{ $td }}">
                                <span class="font-semibold text-gray-900">{{ $row['employee'] }}</span>
                                @foreach($row['warnings'] as $warning)
                                    <span class="block text-xs text-amber-700"><i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i>{{ $warning }}</span>
                                @endforeach
                            </td>
                            <td class="{{ $td }}">{{ $row['charged_to'] }}<span class="block text-xs text-gray-400">{{ \Carbon\Carbon::parse($row['from'])->format('d M Y') }} - {{ \Carbon\Carbon::parse($row['to'])->format('d M Y') }}</span></td>
                            <td class="{{ $td }}">{{ $row['payee'] ?? '-' }}<span class="block text-xs text-gray-400">{{ $row['account'] ?? 'No account' }}</span></td>
                            <td class="{{ $td }}">{{ $row['receipt_no'] }}</td>
                            <td class="{{ $td }} text-right" title="{{ collect($row['dates'])->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d M'))->implode(', ') }}">{{ $row['days'] }}</td>
                            <td class="{{ $td }} text-right whitespace-nowrap">{{ $rp($row['rate']) }}</td>
                            <td class="{{ $td }} text-right whitespace-nowrap font-semibold">{{ $rp($row['amount']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-3 py-10 text-center text-sm text-gray-500">None of the selected entries can be paid now. Go back to the entry list.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <p class="text-gray-900"><span class="font-semibold" id="pickSummary"></span></p>
            <p class="text-gray-500">
                {{ $result['documents']->count() }} document(s) for all rows,
                {{ $payeeMode === 'one' ? 'paid to one coordinator' : 'one per employee' }}.
            </p>
        </div>

        @if($result['rows']->isNotEmpty())
        <div class="bg-white rounded-xl border border-gray-200 px-5 py-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @if($needsBranch)
                <div>
                    <label class="{{ $label }}" for="branch_id">Office (branch) to charge</label>
                    <select id="branch_id" name="branch_id" class="{{ $input }}" required>
                        <option value="">- choose -</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch['id'] }}" @selected((string) old('branch_id') === (string) $branch['id'])>{{ $branch['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div>
                    <label class="{{ $label }}" for="supporting_url">Supporting document link{{ $settings->require_supporting_url ? '' : ' (optional)' }}</label>
                    <input type="url" id="supporting_url" name="supporting_url" maxlength="1000" value="{{ old('supporting_url') }}" class="{{ $input }}" @required($settings->require_supporting_url)>
                </div>
                @foreach($choosers as $chooser)
                <div>
                    <label class="{{ $label }}" for="step_{{ $chooser['step_id'] }}">{{ $chooser['label'] }}</label>
                    <select id="step_{{ $chooser['step_id'] }}" name="{{ $chooser['field'] }}[{{ $chooser['step_id'] }}]" class="{{ $input }}" required>
                        <option value="">- choose -</option>
                        @foreach($chooser['people'] as $person)
                            <option value="{{ $person['id'] }}" @selected((string) old($chooser['field'] . '.' . $chooser['step_id']) === (string) $person['id'])>{{ $person['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                @endforeach
                @foreach($categories as $category)
                <div>
                    <label class="{{ $label }}" for="fund_category_{{ $category['project_id'] }}">Fund category, {{ $category['label'] }}</label>
                    <select id="fund_category_{{ $category['project_id'] }}" name="fund_category[{{ $category['project_id'] }}]" class="{{ $input }}">
                        <option value="">- choose -</option>
                        @foreach($category['names'] as $name)
                            <option value="{{ $name }}" @selected(old('fund_category.' . $category['project_id'], count($category['names']) === 1 ? $name : '') === $name)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                @endforeach
                <div class="md:col-span-2">
                    <label class="{{ $label }}" for="over_allocation_reason">Reason (only if the amount exceeds the remaining fund)</label>
                    <input type="text" id="over_allocation_reason" name="over_allocation_reason" maxlength="500" value="{{ old('over_allocation_reason') }}" class="{{ $input }}">
                </div>
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-800">
                <input type="checkbox" name="confirm" value="1" required class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                I have checked the days, amounts and receivers.
            </label>
            <button type="submit" data-create class="px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all disabled:opacity-50">Create Reimbursement</button>
        </div>
        @endif
        </form>

</div>
@endsection

@push('scripts')
<script>
(function () {
    const all     = document.getElementById('pickAll');
    const picks   = () => Array.from(document.querySelectorAll('[data-pick]'));
    const summary = document.getElementById('pickSummary');
    const refresh = () => {
        if (!summary) return;
        const chosen = picks().filter(box => box.checked);
        const total  = chosen.reduce((sum, box) => sum + Number(box.dataset.amount), 0);
        const create = document.querySelector('[data-create]');
        if (create) create.disabled = chosen.length === 0;
        summary.textContent = chosen.length + ' row(s) selected, total Rp ' + total.toLocaleString('id-ID');
        all.checked = chosen.length > 0 && chosen.length === picks().length;
    };
    document.querySelector('[data-create-form]')?.addEventListener('submit', () => {
        const create = document.querySelector('[data-create]');
        setTimeout(() => { create.disabled = true; }, 0);   // cegah klik ganda
    });
    all?.addEventListener('change', () => { picks().forEach(box => { box.checked = all.checked; }); refresh(); });
    picks().forEach(box => box.addEventListener('change', refresh));
    refresh();
})();
</script>
@endpush
