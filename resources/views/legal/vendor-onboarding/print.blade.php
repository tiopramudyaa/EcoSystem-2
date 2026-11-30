<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vendor Due Diligence · {{ $reg->reference_no }}</title>
    <style>
        body{max-width:900px;margin:30px auto;padding:0 20px;color:#172a3a;font:14px/1.45 system-ui,sans-serif}
        header{display:flex;justify-content:space-between;align-items:start;gap:16px;border-bottom:3px solid #087266;padding-bottom:10px}
        h1,h2,h3,p{margin:.45rem 0}table{width:100%;border-collapse:collapse;margin-bottom:1rem}th,td{border:1px solid #ccd2da;padding:.4rem .6rem;text-align:left;vertical-align:top;overflow-wrap:anywhere}
        th{width:34%;background:#f0f3f5}td{white-space:pre-line}small{display:block;color:#4b5b67}
        tr{break-inside:avoid}h3{break-after:avoid}button{padding:.45rem .8rem;cursor:pointer}@media print{body{margin:0;padding:0}button{display:none}@page{margin:14mm}}
    </style>
</head>
<body>
<header>
    <div>
        <img src="{{ asset('images/eclectic_logo_nobg.png') }}" width="112" alt="Eclectic">
        <h1>Vendor Due Diligence</h1>
        <p>{{ $reg->reference_no }} · {{ $reg->company_name }} · {{ $reg->statusLabel() }}</p>
    </div>
    <button type="button" onclick="window.print()">Print / Save PDF</button>
</header>
<h2>Vendor profile</h2>
<table>
    <tbody>
    @foreach($profile as $column => $label)
        <tr><th scope="row">{{ $label }}</th><td>{{ $reg->{$column} ?: '—' }}</td></tr>
    @endforeach
    <tr><th scope="row">Submitted</th><td>{{ $reg->submitted_at?->format('d M Y H:i') ?? '—' }}</td></tr>
    <tr><th scope="row">Review completed</th><td>{{ $reg->completed_at?->format('d M Y H:i') ?? '—' }}</td></tr>
    </tbody>
</table>
<h2>Due diligence questionnaire</h2>
@foreach($questions->groupBy(fn ($q) => $q->category_id ?? 0) as $group)
    @php $category = $group->first()->category; @endphp
    <h3>{{ $category?->name_en ?: ($category?->name ?? 'General questions') }}</h3>
    @if($category?->name_en && $category->name_en !== $category->name)<small>{{ $category->name }}</small>@endif
    <table>
        <tbody>
        @foreach($group as $q)
            @php
                $answer = $answers[$q->id] ?? '';
                $choices = $q->type === 'checkbox' ? json_decode($answer, true) : null;
                $answer = is_array($choices) ? implode(', ', array_map(fn ($item) => $q->optionLabel($item, 'en'), $choices)) : $q->optionLabel($answer, 'en');
            @endphp
            <tr><th scope="row">{{ $q->text_en }}@if($q->text_id && $q->text_id !== $q->text_en)<small>{{ $q->text_id }}</small>@endif</th><td>{{ $answer ?: '—' }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endforeach
<h2>Document validation</h2>
<table>
    <tbody>
    @forelse($reg->documents as $document)
        <tr><th scope="row">{{ $document->field?->label_en ?? 'Document' }}<small>{{ $document->original_name }}</small></th><td>{{ ucfirst($document->review_status) }}@unless($document->path) · File unavailable @endunless @if($document->review_note)<small>{{ $document->review_note }}</small>@endif</td></tr>
    @empty
        <tr><td>No documents.</td></tr>
    @endforelse
    </tbody>
</table>
@if($reg->approvals->isNotEmpty())
    <h2>Approval record</h2>
    <table>
        <tbody>
        @foreach($reg->approvals as $approval)
            <tr><th scope="row">{{ $approval->step_name }} · Round {{ $approval->round }}</th><td>{{ ucfirst($approval->status) }} · {{ $approval->actor?->fullNameLabel() ?? '—' }} · {{ $approval->acted_at?->format('d M Y H:i') ?? '—' }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
<section style="break-inside:avoid;margin-top:22px">
    <p>Jakarta, {{ ($reg->submitted_at ?? $reg->created_at)?->format('d M Y') }}</p>
    <div style="width:220px;height:45px;border-bottom:1px solid #ccd2da"></div>
    <strong>{{ $reg->pic_name ?: $reg->company_name }}</strong>
    <small>{{ $reg->pic_name ? 'Vendor representative' : 'Vendor' }}</small>
</section>
</body>
</html>
