{{--
    Cetakan dokumen reimbursement.

    Berdiri sendiri, TIDAK memakai layout `dashboard` - halaman cetak tidak boleh
    membawa sidebar, notifikasi, maupun skrip aplikasi. Pola yang sama dipakai
    berkas cetak di modul Delivery (`project-planning/exports/*.blade.php`).

    Tata letaknya sama dengan berkas Excel (Keputusan D113 & D114): judul, identitas
    perusahaan, No / Date / Currency, tabel item (tanggal nota di bawah deskripsinya),
    Total, kotak tanda tangan sesuai alur dokumen (selebar dokumen, dibagi rata, paling
    banyak empat per baris), lalu tanggal persetujuan terakhir.
--}}
@php
    $printSettings = \App\Models\Reimbursement\ReimbursementSetting::current();
    [$paperW, $paperH] = $printSettings->paperDimensions();
    $small = $paperW < 180;
    $boxRows = $signatureBoxes === [] ? [] : array_chunk($signatureBoxes, (int) ceil(count($signatureBoxes) / ceil(count($signatureBoxes) / 4)));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $request->request_no }} - Reimbursement</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            color: #1f2937;
            background: #e5e7eb;
            padding: 24px;
        }

        .sheet {
            width: {{ $paperW }}mm;
            min-height: {{ $paperH }}mm;
            margin: 0 auto;
            padding: {{ $small ? '12mm 10mm' : '18mm 16mm' }};
            background: #fff;
            box-shadow: 0 1px 8px rgba(0, 0, 0, .15);
        }

        .doc-title { text-align: center; font-size: 18px; font-weight: bold; letter-spacing: .5px; }
        .doc-company { text-align: center; font-size: 13px; font-weight: bold; margin-top: 2px; }

        .meta { margin-top: 22px; font-size: 12px; }
        .meta td { padding: 2px 0; }
        .meta .label { width: 70px; }
        .meta .colon { width: 14px; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
        table.items th, table.items td { border: 1px solid #9ca3af; padding: 5px 7px; }
        table.items th { background: #f3f4f6; font-size: 11px; text-align: center; }
        table.items .group { text-align: center; font-weight: bold; background: #fafafa; }
        table.items .num { text-align: center; width: 34px; }
        table.items .item-date { display: block; margin-top: 2px; font-size: 10px; color: #4b5563; }
        table.items .receipt { text-align: center; width: 76px; }
        table.items .amount { text-align: right; width: 100px; white-space: nowrap; }
        table.items .io { text-align: center; width: 92px; overflow-wrap: anywhere; }
        table.items .total-label { text-align: right; font-weight: bold; }

        .signatures { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 34px; page-break-inside: avoid; }
        .signatures + .signatures { margin-top: 12px; }
        .signatures th {
            border: 1px solid #9ca3af; background: #f3f4f6;
            padding: 5px; font-size: 11px; font-weight: bold;
        }
        .signatures td {
            border: 1px solid #9ca3af; height: 74px; padding: 5px;
            text-align: center; vertical-align: bottom; font-size: 11px;
        }

        .signatures td img { display: block; margin: 0 auto 4px; max-height: 52px; max-width: 100%; }

        .last-approval { margin-top: 10px; text-align: right; font-size: 11px; }

        /* Kop surat dari Letter Templates: satu halaman A4 penuh di belakang isi. */
        .sheet.has-letterhead {
            background-size: 100% 100%;
            background-repeat: no-repeat;
            padding: 40mm 18mm 30mm;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .toolbar { width: {{ $paperW }}mm; margin: 0 auto 12px; text-align: right; }
        .toolbar button {
            padding: 7px 16px; font-size: 12px; font-weight: bold; cursor: pointer;
            background: #991b1b; color: #fff; border: 0; border-radius: 6px;
        }

        @media print {
            body { background: #fff; padding: 0; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: {{ $small ? '8mm' : '12mm' }}; box-shadow: none; }
            .sheet.has-letterhead { width: {{ $paperW }}mm; min-height: {{ $paperH }}mm; padding: 40mm 18mm 30mm; }
            @page { size: {{ $paperW }}mm {{ $paperH }}mm; margin: 0; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <button type="button" onclick="window.print()">Print</button>
</div>

<div class="sheet {{ !empty($letterheadUri) ? 'has-letterhead' : '' }}"
     @if(!empty($letterheadUri)) style="background-image: url('{{ $letterheadUri }}');" @endif>
    <div class="doc-title">{{ $printSettings->documentTitle() }}</div>
    <div class="doc-company">{{ $printSettings->printHeading($heading) }}</div>

    <table class="meta">
        <tr>
            <td class="label">No</td>
            <td class="colon">:</td>
            <td>{{ $request->request_no }}</td>
        </tr>
        <tr>
            <td class="label">Date</td>
            <td class="colon">:</td>
            <td>{{ $request->request_date->format('d.m.Y') }}</td>
        </tr>
        <tr>
            <td class="label">Currency</td>
            <td class="colon">:</td>
            <td>{{ $request->currency ?: 'IDR' }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="num">No.</th>
                <th>Description</th>
                <th class="io">IO</th>
                <th class="receipt">Receipt No.</th>
                <th class="amount">Amount</th>
            </tr>
        </thead>
        <tbody>
            {{-- Baris judul dokumen, mengikuti bentuk berkas acuan: satu baris
                 penuh berisi judul, lalu rinciannya di bawahnya. --}}
            <tr>
                <td colspan="5" class="group">{{ $printSettings->printText((string) $request->title) }}</td>
            </tr>

            @foreach($request->items as $item)
            <tr>
                <td class="num">{{ $item->line_no }}</td>
                <td>{{ $printSettings->printText($item->exportDescription()) }}<span class="item-date">{{ $item->exportDate() }}</span></td>
                <td class="io">{{ $item->io_number ?: '-' }}</td>
                <td class="receipt">{{ $item->receipt_no ?? '-' }}</td>
                <td class="amount">{{ number_format((float) $item->amount, 2, ',', '.') }}</td>
            </tr>
            @endforeach

            <tr>
                <td colspan="4" class="total-label">Total</td>
                <td class="amount"><strong>{{ number_format((float) $request->total_amount, 2, ',', '.') }}</strong></td>
            </tr>
        </tbody>
    </table>

    {{-- Kotak selalu selebar dokumen: 2 kotak = dua kolom sama besar. Lebih dari empat dibagi rata ke beberapa baris. --}}
    @foreach($boxRows as $row)
    <table class="signatures">
        <thead>
            <tr>
                @foreach($row as $box)<th>{{ $box['label'] }},</th>@endforeach
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach($row as $box)
                <td>
                    @if(!empty($box['image']))
                        <img src="{{ $box['image'] }}" alt="Signature">
                    @endif
                    {{ $box['name'] }}
                </td>
                @endforeach
            </tr>
        </tbody>
    </table>
    @endforeach

    @if($lastApprovalAt)
    <p class="last-approval">Last approved: {{ $lastApprovalAt->format('d.m.Y') }}</p>
    @endif
</div>

</body>
</html>
