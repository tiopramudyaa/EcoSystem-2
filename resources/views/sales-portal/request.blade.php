@extends('sales-portal.layout')
@section('title', $deal->request_no)
@section('content')
<a href="{{ route('sales.dashboard') }}">{{ __('sales_portal.requests') }}</a>
<h1>{{ $deal->request_no }} · {{ $deal->project_name ?: __('sales_portal.untitled') }}</h1>
<p>{{ __('sales_portal.statuses.' . $deal->status) }}</p>

@if($deal->isEditable())
<form class="card" method="post" action="{{ route('sales.requests.save', $deal) }}">
    @csrf
    @foreach(['project_name', 'customer_name', 'pic_name', 'has_meeting', 'meeting_location', 'has_hospitality', 'hospitality_detail', 'documents_received', 'final_price', 'mrp_price', 'price_justification', 'payment_method', 'contract_value', 'contract_date'] as $field)
        <label>{{ __('sales_portal.fields.' . $field) }}
            @if(in_array($field, ['has_meeting', 'has_hospitality'], true))
                <select name="{{ $field }}"><option value="0">{{ __('sales_portal.no') }}</option><option value="1" @selected(old($field, $deal->$field))>{{ __('sales_portal.yes') }}</option></select>
            @elseif(in_array($field, ['hospitality_detail', 'documents_received', 'price_justification'], true))
                <textarea name="{{ $field }}" rows="3">{{ old($field, $field === 'documents_received' ? implode("\n", $deal->documents_received ?? []) : $deal->$field) }}</textarea>
            @else
                <input name="{{ $field }}" type="{{ $field === 'contract_date' ? 'date' : 'text' }}" value="{{ old($field, $field === 'contract_date' ? $deal->contract_date?->format('Y-m-d') : $deal->$field) }}">
            @endif
        </label>
    @endforeach
    <h2>{{ __('sales_portal.questions') }}</h2>
    @foreach($questions->groupBy('section') as $section => $items)
        <fieldset>
            <legend>{{ $section }}</legend>
            @foreach($items as $question)
                @php
                    $label = app()->getLocale() === 'id' ? ($question->text_id ?: $question->text_en) : $question->text_en;
                    $value = old("answers.{$question->id}", $answers[$question->id]->answer ?? '');
                @endphp
                <div class="sales-question">
                    <label for="question-{{ $question->id }}">{{ $label }}@if($question->is_required) * @endif</label>
                    @if($question->type === 'radio')
                        <select id="question-{{ $question->id }}" name="answers[{{ $question->id }}]">
                            <option value="">—</option>
                            @foreach($question->options ?? [] as $option)
                                <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @elseif($question->type === 'checkbox')
                        @php
                            $selected = is_array($value) ? $value : (json_decode($value ?? '', true) ?: []);
                        @endphp
                        @foreach($question->options ?? [] as $option)
                            <label><input type="checkbox" name="answers[{{ $question->id }}][]" value="{{ $option }}" @checked(in_array($option, (array) $selected, true))> {{ $option }}</label>
                        @endforeach
                    @elseif($question->type === 'textarea')
                        <textarea id="question-{{ $question->id }}" name="answers[{{ $question->id }}]" rows="3">{{ $value }}</textarea>
                    @else
                        <input id="question-{{ $question->id }}" name="answers[{{ $question->id }}]" value="{{ $value }}">
                    @endif
                </div>
            @endforeach
        </fieldset>
    @endforeach
    <button class="primary">{{ __('sales_portal.save') }}</button>
</form>
@else
<section class="card">
    <dl>
        @foreach(['project_name', 'customer_name', 'pic_name', 'has_meeting', 'meeting_location', 'has_hospitality', 'hospitality_detail', 'documents_received', 'final_price', 'mrp_price', 'price_justification', 'payment_method', 'contract_value', 'contract_date'] as $field)
            <dt>{{ __('sales_portal.fields.' . $field) }}</dt>
            <dd>{{ match ($field) {
                'has_meeting', 'has_hospitality' => __('sales_portal.' . ($deal->$field ? 'yes' : 'no')),
                'documents_received' => implode(', ', $deal->documents_received ?? []) ?: '—',
                'contract_date' => $deal->contract_date?->format('Y-m-d') ?: '—',
                default => $deal->$field ?? '—',
            } }}</dd>
        @endforeach
    </dl>
    <h2>{{ __('sales_portal.questions') }}</h2>
    <dl>
        @foreach($answers as $answer)
            @php
                $question = $answer->question_snapshot ?? $answer->question?->toArray() ?? [];
                $value = ($question['type'] ?? '') === 'checkbox' ? json_decode($answer->answer ?? '', true) : null;
            @endphp
            <dt>{{ app()->getLocale() === 'id' ? ($question['text_id'] ?? $question['text_en'] ?? '—') : ($question['text_en'] ?? '—') }}</dt>
            <dd>{{ is_array($value) ? implode(', ', $value) : ($answer->answer ?? '—') }}</dd>
        @endforeach
    </dl>
</section>
@endif

<section class="card">
    <h2>{{ __('sales_portal.documents') }}</h2>
    @forelse($deal->attachments as $file)
        <div class="sales-file">
            @if($file->path)
                <a href="{{ route('sales.requests.download', [$deal, $file]) }}">{{ $file->original_name }}</a>
            @else
                <span>{{ $file->original_name }} · {{ __('sales_portal.file_missing') }}</span>
            @endif
            <span>{{ __('sales_portal.types.' . $file->file_type) }}@if($file->verified_at) · {{ __('sales_portal.verified_email_document') }} @endif</span>
            @if($deal->isEditable())
                <form method="post" action="{{ route('sales.requests.attachment.delete', [$deal, $file]) }}">@csrf<button>{{ __('sales_portal.remove') }}</button></form>
            @endif
        </div>
    @empty
        <p>{{ __('sales_portal.no_documents') }}</p>
    @endforelse
    @if($deal->isEditable())
        <form method="post" enctype="multipart/form-data" action="{{ route('sales.requests.upload', $deal) }}">
            @csrf
            <label>{{ __('sales_portal.document_type') }}<select name="type">@foreach($types as $type)<option value="{{ $type }}">{{ __('sales_portal.types.' . $type) }}</option>@endforeach</select></label>
            <label>{{ __('sales_portal.file') }}<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label>
            <button>{{ __('sales_portal.upload') }}</button>
        </form>
    @endif
</section>
@if($deal->isEditable())
    <form method="post" action="{{ route('sales.requests.submit', $deal) }}">@csrf<button class="primary">{{ __('sales_portal.submit') }}</button></form>
@elseif($deal->status === 'rejected')
    <form method="post" action="{{ route('sales.requests.reopen', $deal) }}">@csrf<button class="primary">{{ __('sales_portal.reopen') }}</button></form>
@endif
<section class="card">
    <h2>{{ __('sales_portal.history') }}</h2>
    @foreach($deal->logs as $log)
        <p><time>{{ $log->created_at?->format('d M Y H:i') }}</time> · {{ \Illuminate\Support\Facades\Lang::has('sales_portal.statuses.' . $log->to_status) ? __('sales_portal.statuses.' . $log->to_status) : $log->to_status }}@if($log->note) · {{ $log->note }} @endif</p>
    @endforeach
</section>
@endsection
