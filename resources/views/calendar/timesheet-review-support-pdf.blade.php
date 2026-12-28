<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Timesheet Tiket - Internal EC</title>
<style>
    @page { margin: 0.25in 0.75in; size: A4 portrait; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 6.2pt; color: #111; margin: 0; }
    /* dompdf tidak mengikuti colgroup: lebar diberikan per sel (persen) lewat baris pengukur di atas tabel. */
    table { border-collapse: collapse; width: 100%; table-layout: fixed; }
    td, th { border: 0.2mm solid #8a96ad; padding: 0.9mm 1mm; vertical-align: middle; word-wrap: break-word; }
    .c1 { width: 9%; } .c2 { width: 5.5%; } .c3 { width: 5.5%; } .c4 { width: 5.5%; } .c5 { width: 10.5%; }
    .c6 { width: 17.5%; } .c7 { width: 11.5%; } .c8 { width: 9.5%; } .c9 { width: 25.5%; }
    .sp td { padding: 0; border: 0; height: 0; line-height: 0; font-size: 0; }
    .kop td { border: 0; height: 11mm; padding: 0; vertical-align: middle; background: #ececec; }
    .hd { background: #c3d3fb; font-weight: bold; text-align: center; font-size: 7.5pt; }
    .lbl { font-size: 6pt; color: #444; border-bottom: 0; padding-bottom: 0; }
    .val { font-size: 7.5pt; border-top: 0; padding-top: 0.3mm; }
    .th { background: #c3d3fb; font-weight: bold; text-align: center; font-size: 6pt; }
    .r td { font-size: 6.4pt; line-height: 1.2; vertical-align: middle; }
    .r { page-break-inside: avoid; }
    .ctr { text-align: center; }
    .tot td { font-weight: bold; font-size: 7pt; }
    .sig { page-break-inside: avoid; margin-top: 2mm; }
    .sig td { border: 0; font-size: 7.5pt; padding: 0 0 0 1.2mm; }
    .name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
@php($h = $form['header'])
@php($logo = public_path('images/eclectic_logo_kop.png'))
@php($logoH = is_file($logo) ? round(34 * getimagesize($logo)[1] / getimagesize($logo)[0], 2) : 0)
<table>
    <tr class="kop">
        <td style="width:28%; vertical-align:top">@if(is_file($logo))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" style="display:block; margin-left:5mm; margin-top:{{ round((11 - $logoH) / 2, 2) }}mm; width:34mm; height:{{ $logoH }}mm" alt="Eclectic Consulting">@endif</td>
        <td style="width:44%; font-size:14pt; font-weight:bold; text-align:center; white-space:nowrap">Timesheet Tiket - Internal EC @if(!empty($form['form_number']))<div style="font-size:7pt; color:#444; font-weight:bold; text-align:center">No. {{ $form['form_number'] }}</div>@endif</td>
        <td style="width:28%"></td>
    </tr>
</table>
<table style="margin-top:2mm">
    <tr><td class="hd" colspan="9">PERSONAL DATA</td></tr>
    <tr><td class="lbl" colspan="4" style="width:17%">ECLECTIC ID</td><td class="lbl" colspan="2" style="width:33%">PERSONAL NAME</td><td class="lbl" colspan="2" style="width:20%">ROLE</td><td class="lbl" style="width:30%">TIMESHEET PERIOD</td></tr>
    <tr><td class="val" colspan="4">{{ $h['eci'] }}</td><td class="val" colspan="2">{{ $h['name'] }}</td><td class="val" colspan="2">{{ $h['role'] }}</td><td class="val">{{ $h['period'] }}</td></tr>
    <tr><td class="lbl" colspan="9">SAP PROJECT MANAGER / COORDINATOR</td></tr>
    <tr><td class="val" colspan="9">{{ $h['pm'] }}</td></tr>
</table>
<table style="margin-top:3mm">
    <thead>
        <tr class="sp"><td class="c1"></td><td class="c2"></td><td class="c3"></td><td class="c4"></td><td class="c5"></td><td class="c6"></td><td class="c7"></td><td class="c8"></td><td class="c9"></td></tr>
        <tr><th class="th c1" rowspan="2">Date</th><th class="th" colspan="3">Time</th><th class="th" colspan="3">Support / Ticket</th><th class="th c8" rowspan="2">Presence<br>(Onsite/ Remote)</th><th class="th c9" rowspan="2">Activity Description<br>(Define Activity / Deliverable)</th></tr>
        <tr><th class="th c2">From</th><th class="th c3">To</th><th class="th c4">Total</th><th class="th c5">ID Ticket</th><th class="th c6">Customer</th><th class="th c7">IO Number</th></tr>
    </thead>
    <tbody>
    @forelse($form['rows'] as $r)
        <tr class="r">
            <td class="ctr c1">{{ $r['label'] }}</td>
            <td class="ctr c2">{{ $r['from'] }}</td>
            <td class="ctr c3">{{ $r['to'] }}</td>
            <td class="ctr c4">{{ $r['total'] }}</td>
            <td class="c5">{{ $r['ticket'] }}</td>
            <td class="c6">{{ $r['customer'] }}</td>
            <td class="c7">{{ $r['io'] }}</td>
            <td class="ctr c8">{{ $r['presence'] }}</td>
            <td class="c9">{{ $r['activity'] }}</td>
        </tr>
    @empty
        <tr class="r"><td colspan="9" class="ctr" style="height:8mm">No support timesheet entries in this period.</td></tr>
    @endforelse
        <tr class="tot"><td colspan="5">Total Days &amp; Hours</td><td colspan="4">{{ $form['total_days'] }} Days / {{ $form['total_hours'] }} Hours</td></tr>
    </tbody>
</table>
<table class="sig">
    <tr><td style="width:50%">Prepared By</td><td style="width:50%">Approved By</td></tr>
    <tr>@foreach(['prepared', 'approved'] as $role)<td style="height:9.5mm; vertical-align:bottom">@if($img = $form['signature_images'][$role] ?? null)<img src="{{ $img['uri'] }}" style="width:{{ $img['w'] }}mm; height:{{ $img['h'] }}mm" alt="">@endif</td>@endforeach</tr>
    <tr><td class="name">{{ $form['prepared_by'] }}</td><td class="name">{{ $form['approved_by'] }}</td></tr>
    <tr><td style="font-size:7pt">{{ $form['prepared_title'] ?? '' }}</td><td style="font-size:7pt">{{ $form['approved_title'] ?? '' }}</td></tr>
</table>
</body>
</html>
