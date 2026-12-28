<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Timesheet Recap {{ $periodLabel }}</title>
<style>
    @page { size: A4 landscape; margin: 12mm 14mm; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8.5px; color: #111827; margin: 0; }
    h1 { font-size: 15px; margin: 0 0 2px; text-align: center; letter-spacing: .5px; }
    .period { text-align: center; margin-bottom: 10px; font-size: 10px; color: #374151; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th, table.data td { border: 1px solid #c9ccd1; padding: 3px 5px; vertical-align: middle; word-wrap: break-word; }
    table.data thead { display: table-header-group; }
    table.data th { background: #cc0000; color: #ffffff; text-align: center; font-weight: bold; border-color: #a30000; }
    table.data tbody tr:nth-child(even) td { background: #f7f7f8; }
    table.data td.r, table.data th.r { text-align: right; }
    table.data th.r { text-align: center; }
    table.data td.c { text-align: center; }
    table.data td.nw { white-space: nowrap; }
    table.data tfoot td { background: #eceef1; font-weight: bold; }
    tr { page-break-inside: avoid; }
    .sign { margin-top: 14px; width: 100%; page-break-inside: avoid; }
    .sign td { border: 0; text-align: right; }
    .sign .box { display: inline-block; width: 230px; text-align: center; }
    .sign img { height: 48px; }
    .sign .gap { height: 48px; }
    .noprint { display: none; }
    @media screen { body { padding: 12px; font-size: 12px; } .noprint { display: flex !important; align-items: center; } h1 { font-size: 20px; } }
    @media print { .noprint { display: none !important; } body { padding: 0; } }
</style>
</head>
<body>
@isset($preview)
<div class="noprint" style="font-family:Arial,sans-serif;font-size:13px;margin:0 0 12px;padding:10px 14px;background:#f9fafb;border-bottom:1px solid #e5e7eb;gap:10px">
    <strong style="font-size:14px;color:#111827;margin-right:auto">Timesheet Recap, {{ $periodLabel }}</strong>
    <a href="{{ $pdfUrl }}" style="padding:8px 14px;border:1px solid #d1d5db;border-radius:8px;background:#fff;color:#374151;font-weight:600;text-decoration:none">Download PDF</a>
    <button onclick="window.print()" style="padding:8px 16px;border:0;border-radius:8px;background:linear-gradient(135deg,#991b1b,#dc2626);color:#fff;font-weight:600;cursor:pointer">Print</button>
</div>
@if(!empty($autoprint))<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>@endif
@endisset
<h1>TIMESHEET RECAP</h1>
<div class="period">Period: {{ $periodLabel }}</div>
@php
    $widths = ['Name' => '12%', 'ECI' => '7%', 'Grading' => '11%', 'Project' => '23%', 'Presence' => '7%', 'Days' => '4%', 'Type' => '17%', 'Rate' => '8%', 'Total' => '9%'];
    $money = ['Rate', 'Total'];
@endphp
<table class="data">
    <thead>
        <tr>
            <th style="width:3%">No</th>
            @foreach($headings as $h)
                <th class="{{ in_array($h, ['Days', 'Rate', 'Total']) ? 'r' : '' }}" @if(isset($widths[$h])) style="width:{{ $widths[$h] }}" @endif>{{ $h }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $i => $row)
        <tr>
            <td class="c">{{ $i + 1 }}</td>
            @foreach($row as $j => $cell)
                @php $h = $headings[$j]; @endphp
                <td class="{{ in_array($h, ['Days', 'Rate', 'Total']) ? 'r' : '' }} {{ in_array($h, ['ECI', 'Presence', 'Days', 'Rate', 'Total']) ? 'nw' : '' }}">{{ $cell }}</td>
            @endforeach
        </tr>
        @empty
        <tr><td colspan="{{ count($headings) + 1 }}" class="c">No approved project timesheets for this period and filter.</td></tr>
        @endforelse
    </tbody>
    @if($showTotal && count($rows))
    <tfoot>
        <tr>
            <td colspan="{{ count($headings) }}" class="r">Grand total</td>
            <td class="r nw">{{ $grandTotal }}</td>
        </tr>
    </tfoot>
    @endif
</table>
@if($sign)
<table class="sign"><tr><td>
    <div class="box">
        Approved by
        @if($approver['signature'])<div><img src="{{ $approver['signature'] }}" alt=""></div>@else<div class="gap"></div>@endif
        <strong>{{ $approver['name'] }}</strong><br>{{ $approver['title'] }}
    </div>
</td></tr></table>
@endif
</body>
</html>
