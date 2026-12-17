{{--
    Tabel baris biaya - dipakai bersama oleh form pengajuan (ESS), form "New RB"
    milik admin, dan form Edit milik HR. Satu berkas supaya ketiganya tidak
    pernah menyimpang satu sama lain.

    Variabel yang diharapkan:
      $branches       Collection [{id, label}]
      $settings       ReimbursementSetting
      $existingItems  Collection|array|null - baris yang sudah ada (form Edit)
      $objectMode    bool - konsep Object aktif: kolom Branch menjadi Object (Office / Project / Support)
      $projects       Collection [{id, label}] - hanya dipakai saat $objectMode

    🔴 NAMA FIELD MEMAKAI KUNCI ACAK: items[<key>][amount], BUKAN indeks
    berurutan. Dengan indeks berurutan, menghapus baris di tengah membuat
    nomornya bolong dan baris berikutnya tertimpa saat dikirim. Nomor urut yang
    dilihat pengguna dibangun ulang di server oleh
    ReimbursementService::normaliseItems().

    🔴 NOMINAL MEMAKAI type="number": nilainya dikirim mentah, bukan sebagai
    "Rp 300.000". Yang berformat hanya total di bawah tabel, yang tidak pernah
    dikirim ke server.

    Tabel berukuran tetap (table-fixed): lebarnya selalu pas dengan kartu, tanpa
    gulir horizontal. Tanggal nota berada di bawah deskripsi. Nota satu hari hanya
    menampilkan satu kotak tanggal; kotak kedua muncul lewat "+ End date".
    Pada konsep Object, IO (hanya baca) punya kolomnya sendiri.

    Mata uang dipilih SEKALI per dokumen (#reimbursementCurrency, di form
    induk), bukan per baris: total dokumen tidak berarti bila barisnya berbeda
    mata uang.
--}}
@php
    $objectMode = $objectMode ?? false;
    $projects   = $projects ?? collect();

    // Sumber baris, berurutan: isian yang gagal validasi -> data yang sudah ada
    // -> satu baris kosong. Tanpa cabang pertama, isian pengguna hilang setiap
    // kali ada satu field yang salah.
    $rows = old('items');

    if ($rows === null) {
        $rows = collect($existingItems ?? [])->mapWithKeys(fn ($item, $i) => [
            'row' . $i => [
                'description'       => $item->description ?? '',
                'branch_id'         => $item->branch_id ?? '',
                'cost_center_type'  => $item->cost_center_type ?? 'branch',
                'delivery_project_id' => $item->delivery_project_id ?? '',
                'ticket_id'         => $item->ticket_id ?? '',
                'ticket_label'      => ($item->cost_center_type ?? '') === 'support' ? ($item->cost_center_label ?? '') : '',
                'fund_category'     => $item->fund_category ?? '',
                'receipt_no'        => $item->receipt_no ?? '',
                'receipt_date_from' => optional($item->receipt_date_from)->toDateString() ?? '',
                'receipt_date_to'   => optional($item->receipt_date_to)->toDateString() ?? '',
                'amount'            => $item->amount ?? '',
            ],
        ])->all();
    }

    if ($rows === []) {
        $rows = ['row0' => []];
    }
@endphp

<div>
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Reimbursement Items</h3>
        @if($settings->hasItemLimit())
            <span class="text-xs text-gray-400">Maximum {{ $settings->max_items_per_request }} items</span>
        @endif
    </div>

    <div class="border border-gray-200 rounded-lg">
        <table class="w-full text-sm table-fixed">
            <colgroup>
                <col class="w-10">
                <col>
                <col class="{{ $objectMode ? 'w-[20%]' : 'w-[22%]' }}">
                @if($objectMode)<col class="w-[13%]">@endif
                <col class="w-[11%]">
                <col class="{{ $objectMode ? 'w-[14%]' : 'w-[16%]' }}">
                <col class="w-10">
            </colgroup>
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                    <th class="px-3 py-3">No</th>
                    <th class="px-3 py-3">Description &amp; Receipt Date</th>
                    <th class="px-3 py-3">{{ $objectMode ? 'Object' : 'Branch' }}</th>
                    @if($objectMode)<th class="px-3 py-3">IO</th>@endif
                    <th class="px-3 py-3">Receipt No.</th>
                    <th class="px-3 py-3 text-right">Amount (<span class="js-currency-code">IDR</span>)</th>
                    <th class="px-3 py-3"></th>
                </tr>
            </thead>
            <tbody id="itemRows" class="divide-y divide-gray-100">
                @foreach($rows as $key => $row)
                <tr class="js-item-row align-top" data-key="{{ $key }}">
                    <td class="px-3 py-3 text-gray-400 js-line-no">{{ $loop->iteration }}</td>

                    <td class="px-3 py-3">
                        <input type="text" name="items[{{ $key }}][description]" maxlength="200" required
                               value="{{ $row['description'] ?? '' }}" placeholder="e.g. Taxi fare to client office"
                               class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
                        @error("items.{$key}.description")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror

                        @include('hr-general.reimbursement.components.item-receipt-dates', [
                            'key'  => $key,
                            'from' => $row['receipt_date_from'] ?? '',
                            'to'   => $row['receipt_date_to'] ?? '',
                        ])
                        @error("items.{$key}.receipt_date_from")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        @error("items.{$key}.receipt_date_to")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </td>

                    <td class="px-3 py-3">
                        @if($objectMode)
                            @include('hr-general.reimbursement.components.item-object-cell', ['key' => $key, 'row' => $row])
                            @error("items.{$key}.cost_center_type")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            @error("items.{$key}.delivery_project_id")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            @error("items.{$key}.ticket_id")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        @else
                        <select name="items[{{ $key }}][branch_id]" required
                                data-searchable="true" data-search-placeholder="Search branch…"
                                class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
                            <option value="">- choose a branch -</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch['id'] }}" @selected((string) ($row['branch_id'] ?? '') === (string) $branch['id'])>
                                    {{ $branch['label'] }}
                                </option>
                            @endforeach
                        </select>
                        @endif
                        @error("items.{$key}.branch_id")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </td>

                    @if($objectMode)
                    <td class="px-3 py-3">@include('hr-general.reimbursement.components.item-io-cell')</td>
                    @endif

                    <td class="px-3 py-3">
                        <input type="text" name="items[{{ $key }}][receipt_no]" maxlength="50"
                               @required($settings->require_receipt_no)
                               value="{{ $row['receipt_no'] ?? '' }}" placeholder="No."
                               class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
                        @error("items.{$key}.receipt_no")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </td>

                    <td class="px-3 py-3">
                        <input type="number" name="items[{{ $key }}][amount]" min="0" max="99999999999999" step="0.01" required
                               value="{{ $row['amount'] ?? '' }}" placeholder="0"
                               class="js-amount w-full px-2 py-1.5 border border-gray-300 rounded text-sm text-right focus:outline-none focus:ring-1 focus:ring-red-800">
                        @error("items.{$key}.amount")<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </td>

                    <td class="px-3 py-3 text-center">
                        <button type="button" title="Remove this item"
                                class="js-remove-row px-2 py-1 text-red-600 hover:bg-red-50 rounded transition-all">&times;</button>
                    </td>
                </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-gray-50 border-t border-gray-200">
                <tr>
                    <td colspan="{{ $objectMode ? 5 : 4 }}" class="px-3 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        Total Reimbursement
                    </td>
                    <td class="px-3 py-3 text-right font-bold text-gray-900" id="itemsTotal">Rp 0</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="mt-3">
        <button type="button" id="addItemRow"
                class="inline-flex items-center gap-2 px-4 py-2 bg-white text-red-800 text-sm font-semibold rounded-lg border border-red-200 hover:bg-red-50 transition-all">
            <span class="text-base leading-none">+</span> Add More Reimbursement
        </button>
        @error('items')<p class="text-xs text-red-600 mt-2">{{ $message }}</p>@enderror
    </div>
</div>

{{-- Cetakan baris baru. Kunci `__KEY__` diganti nilai acak saat digandakan. --}}
<template id="itemRowTemplate">
    <tr class="js-item-row align-top" data-key="__KEY__">
        <td class="px-3 py-3 text-gray-400 js-line-no"></td>
        <td class="px-3 py-3">
            <input type="text" name="items[__KEY__][description]" maxlength="200" required placeholder="e.g. Taxi fare to client office"
                   class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
            @include('hr-general.reimbursement.components.item-receipt-dates', ['key' => '__KEY__', 'from' => '', 'to' => ''])
        </td>
        <td class="px-3 py-3">
            @if($objectMode)
                @include('hr-general.reimbursement.components.item-object-cell', ['key' => '__KEY__', 'row' => []])
            @else
            <select name="items[__KEY__][branch_id]" required
                    data-searchable="true" data-search-placeholder="Search branch…"
                    class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
                <option value="">- choose a branch -</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch['id'] }}">{{ $branch['label'] }}</option>
                @endforeach
            </select>
            @endif
        </td>
        @if($objectMode)
        <td class="px-3 py-3">@include('hr-general.reimbursement.components.item-io-cell')</td>
        @endif
        <td class="px-3 py-3">
            <input type="text" name="items[__KEY__][receipt_no]" maxlength="50" placeholder="No."
                   @required($settings->require_receipt_no)
                   class="w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800">
        </td>
        <td class="px-3 py-3">
            <input type="number" name="items[__KEY__][amount]" min="0" max="99999999999999" step="0.01" required placeholder="0"
                   class="js-amount w-full px-2 py-1.5 border border-gray-300 rounded text-sm text-right focus:outline-none focus:ring-1 focus:ring-red-800">
        </td>
        <td class="px-3 py-3 text-center">
            <button type="button" title="Remove this item"
                    class="js-remove-row px-2 py-1 text-red-600 hover:bg-red-50 rounded transition-all">&times;</button>
        </td>
    </tr>
</template>
