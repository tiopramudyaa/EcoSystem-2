<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $single ? 'Cetak Laporan Pelanggaran' : 'Cetak Rekap Laporan Pelanggaran' }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f5; color: #172033; font: 13px/1.5 Arial, sans-serif; }
        main { max-width: 210mm; margin: 24px auto; padding: 12mm; background: white; }
        header img, footer img { display: block; width: 100%; }
        h1 { font-size: 21px; margin-bottom: 0; }
        h2 { font-size: 14px; margin-top: 20px; }
        .subtitle { margin-top: 0; color: #526075; }
        .toolbar { margin-bottom: 16px; }
        .signature { width: 210px; margin: 28px 0 24px auto; text-align: center; break-inside: avoid; }
        .signature img { display: block; margin: auto; height: 52px; max-width: 180px; object-fit: contain; }
        .signature-space { height: 52px; }
        .signer { display: block; margin-top: 5px; padding-top: 4px; border-top: 1px solid #172033; }
        .chronology { white-space: pre-wrap; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 6px; vertical-align: top; text-align: left; overflow-wrap: anywhere; }
        th { background: #f6f7f9; }
        dt { font-weight: bold; }
        dd { margin: 0 0 8px; overflow-wrap: anywhere; }
        @media print {
            body { background: white; }
            main { margin: 0; padding: 0; max-width: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
<main>
    <div class="toolbar"><button type="button" onclick="window.print()">Cetak</button></div>
    <header><img src="{{ asset('lapor-assets/print-header.png') }}" alt="Eclectic Consulting"></header>
    <h1>Laporan Pelanggaran</h1>
    <p class="subtitle">{{ $single ? 'Whistle Blowing System' : 'Whistle Blowing System · Rekapitulasi Laporan' }}</p>
    <p>Dicetak pada {{ now()->locale('id')->translatedFormat('d F Y H:i') }} WIB</p>

    @if($single)
        @php $report = $reports->first(); @endphp
        <h2>I. Informasi Laporan</h2>
        <dl>
            <dt>Nomor laporan</dt><dd>{{ $report->tracking_code }}{{ $report->lapor_source_id ? ' · LAPOR #' . $report->lapor_source_id : '' }}</dd>
            <dt>Tanggal lapor</dt><dd>{{ $report->created_at->locale('id')->translatedFormat('d F Y H:i') }} WIB</dd>
            <dt>Pelapor</dt><dd>{{ $report->reporter_name ?: 'Anonim' }}</dd>
            <dt>Kontak</dt><dd>{{ $report->reporter_contact ?: '—' }}</dd>
            <dt>Terlapor</dt><dd>{{ $report->reported_name }}</dd>
            <dt>Status</dt><dd>{{ $report->statusLabel() }}</dd>
        </dl>
        <h2>II. Uraian Pengaduan</h2>
        <div class="chronology">{{ $report->chronology }}</div>
        <h2>III. Dokumen / Bukti Pendukung</h2>
        @if($report->evidence_path)
            <a href="{{ route('admin.web-reports.evidence', $report->id) }}">{{ $report->evidence_name }}</a>
        @else
            <p>Tidak ada bukti pendukung yang dilampirkan.</p>
        @endif
    @else
        <p>Total laporan {{ $reports->count() }} kasus</p>
        <table>
            <thead><tr><th>No.</th><th>Pelapor</th><th>Kontak</th><th>Terlapor</th><th>Kronologi</th><th>Tanggal lapor</th><th>Bukti</th></tr></thead>
            <tbody>
            @forelse($reports as $report)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $report->reporter_name ?: 'Anonim' }}</td>
                    <td>{{ $report->reporter_contact ?: '—' }}</td>
                    <td>{{ $report->reported_name }}</td>
                    <td class="chronology">{{ $report->chronology }}</td>
                    <td>{{ $report->created_at->locale('id')->translatedFormat('d F Y') }}</td>
                    <td>
                        @if($report->evidence_path)
                            <a href="{{ route('admin.web-reports.evidence', $report->id) }}">{{ $report->evidence_name }}</a>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">Belum ada laporan yang dapat dicetak.</td></tr>
            @endforelse
            </tbody>
        </table>
    @endif

    <p>Dokumen ini bersifat terbatas dan digunakan untuk penanganan laporan.</p>
    <div class="signature">
        <div>{{ $single ? 'Dibuat oleh' : 'Mengetahui' }}</div>
        @if($signature)
            <img src="{{ $signature }}" alt="Tanda tangan">
        @else
            <div class="signature-space"></div>
        @endif
        <strong class="signer">{{ $signerName }}</strong>
        <div>{{ $signerTitle }}</div>
    </div>
    <footer><img src="{{ asset('lapor-assets/print-footer.png') }}" alt="Eclectic Consulting"></footer>
</main>
</body>
</html>
