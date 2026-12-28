@php($loc = $form['pdf']['loc'])
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Timesheet Project</title>
<style>
    @page { margin: {{ $form['pdf']['top'] }}mm 0.75in 0.25in; size: A4 portrait; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 6.5pt; color: #111; margin: 0; }
    table { border-collapse: collapse; width: 168.3mm; }
    td, th { border: 0.2mm solid #8a96ad; padding: 0; text-indent: 1.2mm; overflow: hidden; }
    /* dompdf tidak mengikuti colgroup: setiap sel diberi lebar sendiri (tabel 168,3 mm ditambah garis pas di antara margin 0,75 inci).
       wl mengikuti lokasi terpanjang; wx sisa kolom Location yang dipakai Activity. */
    .wd { width: 15mm; } .wf { width: 10mm; } .wt { width: 10mm; } .wo { width: 10mm; }
    .wp { width: 15mm; } .wl { width: {{ $loc }}mm; } .wx { width: {{ 34 - $loc }}mm; } .wa { width: 76.3mm; } .wda { width: {{ 111 - $loc }}mm; }
    .w4 { width: 45mm; } .w2 { width: 49mm; } .w6 { width: 94mm; } .w3 { width: 30mm; } .w7 { width: 168.3mm; }
    .kop td { border: 0; text-indent: 0; height: 11mm; vertical-align: middle; }
    .brand { background: #ececec; }
    .hd { text-indent: 0; background: #c3d3fb; font-weight: bold; text-align: center; font-size: 7.5pt; height: 5mm; }
    .lbl { font-size: 6pt; color: #444; height: 3.8mm; border-bottom: 0; padding-top: 0.5mm; text-indent: 1.6mm; white-space: nowrap; }
    .val { font-size: 8.5pt; height: 6mm; border-top: 0; text-indent: 1.6mm; white-space: nowrap; }
    /* Baris ECLECTIC ID, SAP Module, dan Timesheet Period memakai tinggi yang sama (rapat). */
    .rp .lbl { height: 2.8mm; padding-top: 0.2mm; }
    .rp .val { height: 4mm; }
    .th { text-indent: 0; background: #c3d3fb; font-weight: bold; text-align: center; font-size: 6.5pt; }
    .r td { height: 3.6mm; max-height: 6mm; font-size: 6.8pt; line-height: 1.15; white-space: nowrap; }
    .r2 td { height: 5.4mm; }
    .ln { height: 2.55mm; line-height: 2.55mm; white-space: nowrap; overflow: hidden; }
    .r td.c { text-align: center; text-indent: 0; }
    .r.off td { background: #f7dede; }
    .r.off td.d { color: #9b1c4a; }
    .tot td { font-weight: bold; height: 6mm; font-size: 7.5pt; }
    .sig td { border: 0; text-indent: 0; font-size: 8pt; }
    .sig td.sg { width: 80mm; text-align: center; } .sig td.sm { width: 11mm; }
    .name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
@php($h = $form['header'])
@php($logo = public_path('images/eclectic_logo_kop.png'))
@php($logoH = is_file($logo) ? round(34 * getimagesize($logo)[1] / getimagesize($logo)[0], 2) : 0)
<table>
    <!-- Kop satu tabel dengan isi supaya tepi kiri dan kanannya selalu sejajar. -->
    <tr class="kop">
        <td class="brand w4" colspan="4" style="vertical-align:top">@if(is_file($logo))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" style="display:block; margin-left:9mm; margin-top:{{ round((11 - $logoH) / 2, 2) }}mm; width:34mm; height:{{ $logoH }}mm" alt="Eclectic Consulting">@endif</td>
        <td colspan="4" style="background:#ececec; font-size:18pt; font-weight:bold; text-align:center; text-indent:0; padding-right:45mm">TIMESHEET PROJECT</td>
    </tr>
    <!-- Satu sel per kolom supaya dompdf memakai lebar kolom yang sama di seluruh tabel. -->
    <tr>@foreach(['wd', 'wf', 'wt', 'wo', 'wp', 'wl', 'wx', 'wa'] as $col)<td class="{{ $col }}" style="border:0;height:2mm"></td>@endforeach</tr>
    <tr><td class="hd w6" colspan="7">PERSONAL DATA</td><td class="hd wa">PROJECT DATA</td></tr>
    <tr class="rp"><td class="lbl w4" colspan="4">ECLECTIC ID</td><td class="lbl w2" colspan="3">PERSONAL NAME</td><td class="lbl wa">PROJECT ID</td></tr>
    <tr class="rp"><td class="val w4" colspan="4">@php($t = $h['eci_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['eci'] }}@endif</td><td class="val w2" colspan="3">@php($t = $h['name_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['name'] }}@endif</td><td class="val wa">@php($t = $h['project_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:{{ count($t['lines']) > 2 ? 1.95 : 2.9 }}mm; line-height:{{ count($t['lines']) > 2 ? 1.95 : 2.9 }}mm">{{ $line }}</div>@endforeach @else{{ $h['project'] }}@endif</td></tr>
    <tr class="rp"><td class="lbl w4" colspan="4">SAP MODULE</td><td class="lbl w2" colspan="3">SAP PROJECT ROLE</td><td class="lbl wa">CUSTOMER</td></tr>
    <tr class="rp"><td class="val w4" colspan="4">@php($t = $h['module_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['module'] }}@endif</td><td class="val w2" colspan="3">@php($t = $h['role_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['role'] }}@endif</td><td class="val wa">@php($t = $h['customer_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['customer'] }}@endif</td></tr>
    <tr class="rp"><td class="lbl w4" colspan="4">TIMESHEET PERIOD</td><td class="lbl w2" colspan="3">IO NUMBER</td><td class="lbl wa">SAP PROJECT MANAGER / COORDINATOR</td></tr>
    <tr class="rp"><td class="val w4" colspan="4">@php($t = $h['period_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['period'] }}@endif</td><td class="val w2" colspan="3">@php($t = $h['io_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['io'] }}@endif</td><td class="val wa">@php($t = $h['pm_fit'])@if(count($t['lines']) > 1 || $t['size'] < 8.5)@foreach($t['lines'] as $line)<div class="ln" style="font-size:{{ $t['size'] }}pt; height:2.9mm; line-height:2.9mm">{{ $line }}</div>@endforeach @else{{ $h['pm'] }}@endif</td></tr>
    <tr><td colspan="8" class="w7" style="border:0;height:3mm"></td></tr>
    <tr><th class="th wd" rowspan="2" style="height:11mm">Date</th><th class="th w3" colspan="3">Time</th><th class="th" style="width:{{ 15 + $loc }}mm" colspan="2">Work Presence</th><th class="th wda" colspan="2" rowspan="2">Activity Description<br>(Define Activity / RICEF ID / Deliverable)</th></tr>
    <tr><th class="th wf">From</th><th class="th wt">To</th><th class="th wo">Total</th><th class="th wp">Presence</th><th class="th wl">Location</th></tr>
    {{-- Satu baris per hari periode: 28 sampai 31, tanpa baris kosong tambahan. --}}
    @foreach($form['rows'] as $r)
        <tr class="r {{ max(count($r['location_pdf']['lines'] ?? []), count($r['activity_pdf']['lines'] ?? [])) > 1 ? 'r2' : '' }} {{ ($r && $r['off']) ? 'off' : '' }}">
            <td class="d wd">{{ $r['label'] ?? '' }}</td>
            <td class="c wf">{{ $r['from'] ?? '' }}</td>
            <td class="c wt">{{ $r['to'] ?? '' }}</td>
            <td class="c wo">{{ $r['total'] ?? '' }}</td>
            <td class="c wp">{{ $r['presence'] ?? '' }}</td>
            <td class="wl">@php($t = $r['location_pdf'] ?? null)@foreach(($t['lines'] ?? []) as $ln)<div class="ln" style="font-size:{{ $t['size'] }}pt{{ count($t['lines']) > 2 ? '; height:1.85mm; line-height:1.85mm' : '' }}">{{ $ln }}</div>@endforeach</td>
            <td class="act wda" colspan="2">@php($t = $r['activity_pdf'] ?? null)@foreach(($t['lines'] ?? []) as $ln)<div class="ln" style="font-size:{{ $t['size'] }}pt{{ count($t['lines']) > 2 ? '; height:1.85mm; line-height:1.85mm' : '' }}">{{ $ln }}</div>@endforeach</td>
        </tr>
    @endforeach
    <tr class="tot"><td colspan="4" class="w4">Total Days &amp; Hours</td><td colspan="4" class="w6">{{ $form['total_days'] }} Days / {{ $form['total_hours'] }} Hours</td></tr>
</table>
<table style="margin-top:{{ $form['pdf']['gap'] }}mm">
    <tr class="sig"><td class="sg">Prepared By</td><td class="sm"></td><td class="sg">Approved By</td></tr>
    <tr class="sig">@foreach(['prepared', 'approved'] as $role)<td class="sg" style="height:{{ $form['pdf']['sign'] }}mm; vertical-align:bottom">@if($img = $form['signature_images'][$role] ?? null)<img src="{{ $img['uri'] }}" style="width:{{ $img['w'] }}mm; height:{{ $img['h'] }}mm" alt="">@endif</td>@if($loop->first)<td class="sm"></td>@endif @endforeach</tr>
    <tr class="sig"><td class="sg name" style="font-size:{{ $form['signer_size']['prepared_by'] }}pt">{{ $form['prepared_by'] }}</td><td class="sm"></td><td class="sg name" style="font-size:{{ $form['signer_size']['approved_by'] }}pt">{{ $form['approved_by'] }}</td></tr>
    <tr class="sig"><td class="sg" style="font-size:7.5pt; padding-top:0.8mm">{{ $form['prepared_title'] ?? '' }}</td><td class="sm"></td><td class="sg" style="font-size:7.5pt; padding-top:0.8mm">{{ $form['approved_title'] ?? '' }}</td></tr>
</table>
</body>
</html>
