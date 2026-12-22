<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Timesheets</title>
<style>
    @page { margin: 22px 24px 30px 24px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #111827; }
    h1 { font-size: 15px; margin: 0 0 2px 0; }
    .meta { color: #6b7280; font-size: 8.5px; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    th { background: #b91c1c; color: #fff; text-align: left; padding: 5px 5px; font-size: 8px; }
    td { padding: 4px 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; word-wrap: break-word; }
    tr:nth-child(even) td { background: #f9fafb; }
    .num { text-align: right; white-space: nowrap; }
    .nowrap { white-space: nowrap; }
    .sub { color: #6b7280; font-size: 7.5px; }
    .total td { font-weight: bold; border-top: 2px solid #111827; border-bottom: 0; background: #fff !important; }
    .note { margin-top: 8px; color: #b45309; font-size: 8px; }
</style>
</head>
<body>
@php
    $fmt = fn (int $m) => intdiv($m, 60) . 'h ' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . 'm';
    $typeOf = function ($t) {
        if ($t->is_non_project) return 'Non Project';
        if ($t->delivery_projects_id) return 'Project';
        if ($t->ticket_id) return 'Support';
        return 'Office';
    };
@endphp

<h1>Timesheets</h1>
<div class="meta">
    @if($from)
        Submit date {{ \Carbon\Carbon::parse($from)->format('d M Y') }}@if($to && $to !== $from) to {{ \Carbon\Carbon::parse($to)->format('d M Y') }}@endif
        &nbsp;|&nbsp;
    @endif
    {{ $rows->count() }} {{ $rows->count() === 1 ? 'entry' : 'entries' }}
    &nbsp;|&nbsp; Printed {{ $printedAt->format('d M Y H:i') }}@if($printedBy) by {{ $printedBy }}@endif
</div>

<table>
    <thead>
        <tr>
            <th style="width:3%">No</th>
            <th style="width:{{ $multi ? '9%' : '10%' }}">Date</th>
            @if($multi)<th style="width:12%">Employee</th>@endif
            <th style="width:8%">Time</th>
            <th style="width:6%">Duration</th>
            <th style="width:7%">Type</th>
            <th style="width:{{ $multi ? '17%' : '21%' }}">Project / Ticket</th>
            <th style="width:{{ $multi ? '10%' : '11%' }}">Activity</th>
            <th>Description</th>
            <th style="width:7%">Status</th>
        </tr>
    </thead>
    <tbody>
    @foreach($rows as $i => $t)
        @php
            $day  = $t->activity_date ?? $t->date;
            $type = $typeOf($t);
            if ($t->delivery_projects_id) {
                $main = $t->delivery_project?->name ?? '-';
                $sub  = $t->delivery_project?->io_number;
            } elseif ($t->ticket_id) {
                $main = $t->ticket?->ticket_number ?? '-';
                $sub  = $t->ticket?->customer?->basicData?->name_1;
            } else {
                $main = 'Office';
                $sub  = null;
            }
            $name = trim(($t->employee?->basicData?->first_name ?? '') . ' ' . ($t->employee?->basicData?->last_name ?? ''));
        @endphp
        <tr>
            <td class="nowrap">{{ $i + 1 }}</td>
            <td class="nowrap">{{ $day?->format('D, d M Y') }}</td>
            @if($multi)<td>{{ $name }}</td>@endif
            <td class="nowrap">{{ substr((string) $t->start_time, 0, 5) }} - {{ substr((string) $t->end_time, 0, 5) }}</td>
            <td class="nowrap">{{ $fmt((int) $t->duration_minutes) }}</td>
            <td>{{ $type }}</td>
            <td>{{ $main }}@if($sub)<div class="sub">{{ $sub }}</div>@endif</td>
            <td>{{ $t->activity?->name ?? ucfirst((string) $t->activity_type) }}</td>
            <td>{{ $t->description }}</td>
            <td>{{ ucfirst((string) $t->status) }}</td>
        </tr>
    @endforeach
        <tr class="total">
            <td colspan="{{ $multi ? 4 : 3 }}">Total</td>
            <td class="nowrap">{{ $fmt($totalMins) }}</td>
            <td colspan="5"></td>
        </tr>
    </tbody>
</table>

@if($truncated)
    <div class="note">Only the first {{ number_format($rows->count()) }} entries are printed. Narrow the filters to print the rest.</div>
@endif
</body>
</html>
