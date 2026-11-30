<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $deal->request_no }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #172923; font-size: 10pt; }
    h1 { font-size: 18pt; margin-bottom: 6pt; }
    h2 { font-size: 12pt; margin-top: 16pt; }
    header { border-bottom: 2px solid #2b6655; padding-bottom: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; vertical-align: top; padding: 5pt; border-bottom: 1px solid #d4e1db; }
    th { width: 33%; }
</style>
</head>
<body>
<header><strong>PT Eclectic Consulting</strong><h1>Sales Approval / Lembar Persetujuan</h1>{{ $deal->request_no }} · Approved · {{ $deal->completed_at?->format('d M Y') }}</header>
<h2>Project and pricing</h2>
<table>
@foreach(['project_name', 'customer_name', 'pic_name', 'has_meeting', 'meeting_location', 'has_hospitality', 'hospitality_detail', 'documents_received', 'final_price', 'mrp_price', 'price_justification', 'payment_method', 'contract_value', 'contract_date'] as $field)
    <tr><th>{{ __('sales_portal.fields.' . $field, [], 'en') }}</th><td>{{ match ($field) {
        'has_meeting', 'has_hospitality' => $deal->$field ? 'Yes' : 'No',
        'documents_received' => implode(', ', $deal->documents_received ?? []) ?: '—',
        'contract_date' => $deal->contract_date?->format('d M Y') ?: '—',
        default => $deal->$field ?? ($deal->legacy_details[$field] ?? '—'),
    } }}</td></tr>
@endforeach
</table>
<h2>Compliance declarations</h2>
<table>
@foreach($questions as $question)
    @php
        $answer = $answers[$question->id] ?? '';
        $options = $question->type === 'checkbox' ? json_decode($answer ?: '[]', true) : null;
    @endphp
    <tr><th>{{ $question->text_en }}</th><td>{{ is_array($options) ? implode(', ', $options) : $answer }}</td></tr>
@endforeach
</table>
<h2>Supporting documents</h2>
<ul>
@foreach($deal->attachments as $file)
    <li>{{ $file->original_name }} · {{ $file->verified_at ? 'Verified by ' . $file->verified_by : 'Verification pending' }}</li>
@endforeach
</ul>
<h2>Approval record</h2>
<p>Sales · {{ $deal->legacy_details['sales_name'] ?? $deal->requesterName() }} {{ $deal->legacy_details['sales_title'] ?? '' }}</p>
@foreach($deal->approvals->where('status', 'approved') as $step)
    <p>{{ $step->step_name }} · {{ $step->actor?->fullNameLabel() ?? '—' }} · {{ $step->acted_at?->format('d M Y') }} @if($step->notes) · {{ $step->notes }} @endif</p>
@endforeach
@if(!empty($deal->legacy_details['compliance_name']))
    <p>Compliance · {{ $deal->legacy_details['compliance_name'] }} {{ $deal->legacy_details['compliance_title'] ?? '' }} · {{ $deal->legacy_details['sign_date'] ?? '' }}</p>
@endif
@if(!empty($deal->legacy_details['compliance_note']))<p>{{ $deal->legacy_details['compliance_note'] }}</p>@endif
</body>
</html>
