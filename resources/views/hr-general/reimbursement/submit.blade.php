@extends('dashboard')

@section('title', 'Submit Reimbursement')
@section('page-title', 'Submit Reimbursement')
@section('page-subtitle', 'Claim expenses you already paid for. The request is verified before it is paid.')

@section('content')
@include('partials.page-toolbar', ['back' => route('general.my-reimbursement.index'), 'backLabel' => 'Back'])
@include('hr-general.reimbursement.components.date-picker')
{{-- Lebar penuh (D152/D176), sejalan dengan Purchase Request & Cash Advance. --}}
<div class="w-full space-y-5">

    @if($steps->isEmpty())
    <div class="bg-red-50 border border-red-200 rounded-xl px-5 py-4">
        <p class="text-sm text-red-800 font-semibold">No approval step is configured.</p>
        <p class="text-sm text-red-700 mt-1">
            Reimbursements cannot be submitted until HR sets up at least one approval step in
            Reimbursement Settings.
        </p>
    </div>
    @endif

    {{-- 🔴 Karyawan TIDAK dapat membatalkan dokumennya sendiri (Keputusan D111).
         Peringatan ini adalah satu-satunya pengaman yang tersisa di sisi
         karyawan, jadi ia ditampilkan sebelum form, bukan sesudahnya. --}}
    <div class="bg-amber-50 border border-amber-200 rounded-xl px-5 py-3">
        <p class="text-sm text-amber-900">
            <span class="font-semibold">Check the amounts before you submit.</span>
            A submitted reimbursement cannot be cancelled by you - only HR can edit or remove it.
        </p>
    </div>

    <form method="POST" action="{{ route('general.my-reimbursement.store') }}" id="reimbursementForm"
          class="bg-white rounded-xl p-6 shadow-sm space-y-6">
        @csrf

        @php
            $fieldLabel = 'block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5';
            $fieldInput = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800';
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-12 gap-x-4 gap-y-4">
            <div class="md:col-span-3">
                <label class="{{ $fieldLabel }}">Request Date</label>
                {{-- Always today. The server sets the date itself; the hidden field only feeds the reviewer preview. --}}
                <input type="hidden" name="request_date" value="{{ now()->toDateString() }}">
                <input type="text" value="{{ now()->format('d M Y') }}" disabled aria-label="Request date"
                       class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-50 text-gray-500">
                <p class="text-xs text-gray-400 mt-1">Always today.</p>
                @error('request_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="md:col-span-2">
                <label class="{{ $fieldLabel }}">Currency <span class="text-red-600">*</span></label>
                <select name="currency" id="reimbursementCurrency" required class="{{ $fieldInput }}">
                    @foreach($currencies as $code)
                        <option value="{{ $code }}" @selected(old('currency', 'IDR') === $code)>{{ $code }}</option>
                    @endforeach
                </select>
                @error('currency')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="md:col-span-7">
                <label class="{{ $fieldLabel }}">Reimbursement Title <span class="text-red-600">*</span></label>
                <input type="text" name="title" maxlength="200" required
                       minlength="{{ $settings->require_title_min_chars }}"
                       value="{{ old('title') }}"
                       placeholder="e.g. Client visit expenses, November 2026" class="{{ $fieldInput }}">
                @error('title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="md:col-span-12">
                <label class="{{ $fieldLabel }}">
                    Supporting Document @if($settings->require_supporting_url)<span class="text-red-600">*</span>@endif
                </label>
                <input type="url" name="supporting_url" maxlength="1000"
                       @required($settings->require_supporting_url)
                       value="{{ old('supporting_url') }}"
                       placeholder="https://drive.google.com/..." class="{{ $fieldInput }}">
                <p class="text-xs text-gray-400 mt-1">
                    Make sure your reviewers can open the link.
                    @if($settings->allowedSupportingHosts())Accepted links: {{ implode(', ', $settings->allowedSupportingHosts()) }}@endif
                </p>
                @error('supporting_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        @include('hr-general.reimbursement.components.item-rows', ['existingItems' => null])

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Requester</label>
                <input type="text" disabled value="{{ $signatoryRequester ?? (session('user.name') ?? 'You') }}"
                       class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-50 text-gray-500">
            </div>

            @if($objectMode ?? false)
                <div class="md:col-span-2">@include('hr-general.reimbursement.components.object-preview')</div>
            @else
                @include('hr-general.reimbursement.components.step-choices', ['choiceSteps' => $choiceSteps, 'fixedSteps' => $fixedSteps])
            @endif
        </div>

        @include('hr-general.reimbursement.components.signature-preview', ['requesterName' => $signatoryRequester ?? (session('user.name') ?? 'You')])

        <div class="flex items-center gap-3 pt-2 border-t border-gray-100">
            <button type="submit" id="submitBtn"
                    @disabled($steps->isEmpty())
                    class="inline-flex items-center gap-2 px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                </svg>
                Submit Request
            </button>
            <a href="{{ route('general.my-reimbursement.index') }}"
               class="px-5 py-2.5 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@include('hr-general.reimbursement.components.item-rows-script')
<script>
    // Konfirmasi sebelum kirim. Karena karyawan tidak dapat membatalkan
    // dokumennya (Keputusan D111), inilah kesempatan terakhir memeriksa nominal.
    document.getElementById('reimbursementForm').addEventListener('submit', async function (event) {
        const form = event.currentTarget;
        if (form.dataset.confirmed === 'yes') return;

        // Biarkan validasi bawaan peramban berjalan lebih dulu.
        if (!form.checkValidity()) return;

        event.preventDefault();

        const total = document.getElementById('itemsTotal').textContent;
        const count = document.querySelectorAll('#itemRows .js-item-row').length;

        const ok = await showConfirm(
            `Submit ${count} item(s) totalling ${total}? You will not be able to cancel or edit it yourself afterwards.`,
            'Submit Reimbursement',
            'warning',
            { okText: 'Submit', cancelText: 'Check again' }
        );

        if (!ok) return;

        form.dataset.confirmed = 'yes';
        form.submit();
    });
</script>
@endpush
