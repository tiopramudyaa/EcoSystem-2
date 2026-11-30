@extends('vendor-portal.layout')
@section('title', __('vendor_portal.application'))
@section('content')
@php
    $t = fn ($key) => __('vendor_portal.' . $key);
    $status = fn ($value) => $t($value === 'submitted' ? 'status_submitted' : $value);
    $local = fn ($id, $en) => app()->getLocale() === 'id' ? ($id ?: $en) : ($en ?: $id);
    $editable = $registration->isEditable();
    $sections = $questions->groupBy(fn ($q) => $q->category_id ?? 0);
@endphp
<header class="page-head">
    <div>
        <div class="eyebrow">{{ $t('application') }} · {{ $registration->reference_no }}</div>
        <h1>{{ $registration->company_name }}</h1>
        <div class="application-meta">
            <span>{{ $registration->isPersonal() ? $t('individual') : $t('company') }}</span>
            <span class="badge {{ $registration->status }}">{{ $status($registration->status) }}</span>
        </div>
    </div>
    <form method="POST" action="{{ route('vendor.logout') }}">@csrf<button>{{ $t('logout') }}</button></form>
</header>
<nav class="workspace-nav" aria-label="{{ $t('application') }}">
    <a href="#profile">{{ $t('profile') }}</a>
    @if($sections->isNotEmpty())<a href="#questions">{{ $t('questions') }}</a>@endif
    <a href="#documents">{{ $t('documents') }}</a>
    <a href="#history">{{ $t('history') }}</a>
</nav>
@if($registration->status === 'submitted')<div class="notice">{{ $t('submitted_hint') }}</div>@endif
@if($registration->status === 'rejected' && $registration->admin_note)<div class="notice danger">{{ $registration->admin_note }}</div>@endif

<div class="dashboard-grid">
    <div class="stack">
        @if($editable)<form class="stack" method="POST" action="{{ route('vendor.application.save') }}">@csrf @endif
        <section class="card" id="profile">
            <h2>{{ $t('profile') }}</h2>
            @if($editable)<p class="muted">* {{ $t('required') }}</p>@endif
            <div class="field-grid">
                @foreach($profile as $column)
                    @php
                        $personalKeys = ['company_name' => 'personal_name', 'nib' => 'personal_nib', 'business_type' => 'personal_business_type'];
                        $label = $t(($registration->isPersonal() ? ($personalKeys[$column] ?? null) : null) ?? 'profile_' . $column);
                    @endphp
                    @if($editable)
                        <label>{{ $label }} *
                            @if(in_array($column, ['company_address', 'product_list'], true))
                                <textarea name="{{ $column }}" rows="2">{{ old($column, $registration->{$column}) }}</textarea>
                            @else
                                <input name="{{ $column }}" type="{{ str_ends_with($column, 'email') ? 'email' : 'text' }}" value="{{ old($column, $registration->{$column}) }}" @required($column === 'company_name')>
                            @endif
                        </label>
                    @else
                        <div><strong>{{ $label }}</strong><div class="multiline">{{ $registration->{$column} ?: '—' }}</div></div>
                    @endif
                @endforeach
            </div>
        </section>
        @if($sections->isNotEmpty())
            <section class="card questions" id="questions">
                <h2>{{ $t('questions') }}</h2>
                @foreach($sections as $group)
                    @php $category = $group->first()->category; @endphp
                    <h3>{{ $category ? $local($category->name, $category->name_en) : $t('general') }}</h3>
                    @foreach($group as $q)
                        @php
                            $key = 'answers.' . $q->id;
                            $stored = $answers[$q->id] ?? '';
                            $value = old($key, $q->type === 'checkbox' ? (json_decode($stored, true) ?: []) : $stored);
                            $question = $local($q->text_id, $q->text_en) . ($q->is_required && $editable ? ' *' : '');
                        @endphp
                        @if(!$editable)
                            <div><strong>{{ $question }}</strong><div class="multiline">{{ $q->type === 'checkbox' ? implode(', ', array_map(fn ($option) => $q->optionLabel($option, app()->getLocale()), (array) $value)) : ($q->optionLabel($value, app()->getLocale()) ?: '—') }}</div></div>
                        @elseif($q->type === 'checkbox')
                            <fieldset>
                                <legend>{{ $question }}</legend>
                                <input type="hidden" name="answers[{{ $q->id }}][]" value="">
                                @foreach($q->options ?? [] as $option)
                                    <label class="check"><input type="checkbox" name="answers[{{ $q->id }}][]" value="{{ $option }}" @checked(in_array($option, (array) $value, true))> {{ $q->optionLabel($option, app()->getLocale()) }}</label>
                                @endforeach
                            </fieldset>
                        @elseif($q->type === 'radio')
                            <label>{{ $question }}
                                <select name="answers[{{ $q->id }}]">
                                    <option value="">{{ $t('choose') }}</option>
                                    @foreach($q->options ?? [] as $option)
                                        <option value="{{ $option }}" @selected($option === $value)>{{ $q->optionLabel($option, app()->getLocale()) }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @else
                            <label>{{ $question }}<textarea name="answers[{{ $q->id }}]" rows="2">{{ $value }}</textarea></label>
                        @endif
                    @endforeach
                @endforeach
            </section>
        @endif
        @if($editable)<div class="save-bar"><button class="primary">{{ $t('save') }}</button></div></form>@endif
    </div>
    <aside class="stack">
        <section class="card" id="documents">
            <h2>{{ $t('documents') }}</h2>
            @php $allFields = $fields->concat($registration->documents->pluck('field')->filter())->unique('id'); @endphp
            @forelse($allFields as $field)
                <div class="document-group">
                    <h3>{{ $local($field->label_id, $field->label_en) }}{{ $field->is_required && $editable && $field->is_active ? ' *' : '' }}</h3>
                    @if($description = $local($field->description_id, $field->description_en))<p class="muted">{{ $description }}</p>@endif
                    @if($field->template_url && in_array(strtolower((string) parse_url($field->template_url, PHP_URL_SCHEME)), ['http', 'https'], true))
                        <p><a href="{{ $field->template_url }}" target="_blank" rel="noopener noreferrer">{{ $t('template') }}</a></p>
                    @endif
                    @foreach($documents[$field->id] ?? [] as $doc)
                        <div class="document">
                            <div class="filename">{{ $doc->original_name }}</div>
                            @if($doc->path)
                                <span class="badge {{ $doc->review_status }}">{{ $status($doc->review_status) }}</span>
                                <a href="{{ route('vendor.documents.download', $doc) }}">{{ $t('download') }}</a>
                                @if($editable)
                                    <form method="POST" action="{{ route('vendor.documents.delete', $doc) }}">@csrf<button class="link danger-text">{{ $t('remove') }}</button></form>
                                @endif
                            @else
                                <span class="muted">{{ $t('file_missing') }}</span>
                            @endif
                            @if($doc->review_status === 'rejected' && $doc->review_note)<div class="muted">{{ $doc->review_note }}</div>@endif
                        </div>
                    @endforeach
                    @if($editable && $fields->contains('id', $field->id))
                        <form method="POST" enctype="multipart/form-data" action="{{ route('vendor.documents.store') }}" class="upload">
                            @csrf
                            <input type="hidden" name="field_id" value="{{ $field->id }}">
                            <input aria-label="{{ $t('upload') }} {{ $local($field->label_id, $field->label_en) }}" type="file" name="files[]" accept=".pdf,.jpg,.jpeg,.png,.webp" multiple required>
                            <button>{{ $t('upload') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="muted">{{ $t('no_documents') }}</p>
            @endforelse
            @if($editable)<p class="muted">{{ $t('file_types') }}</p>@endif
        </section>
        @if($registration->status === 'draft')
            <section class="card submit-card">
                <h2>{{ $t('submit') }}</h2>
                <p>{{ $t('before_submit') }}</p>
                <form method="POST" action="{{ route('vendor.application.submit') }}">@csrf<button class="primary">{{ $t('submit') }}</button></form>
            </section>
        @endif
        <section class="card" id="history">
            <h2>{{ $t('history') }}</h2>
            <ul class="history">
                @forelse($history as $event)
                    <li><span>{{ $status($event->to_status) }}</span><time>{{ $event->created_at?->format('d M Y H:i') }}</time></li>
                @empty
                    <li>{{ $t('no_history') }}</li>
                @endforelse
            </ul>
        </section>
    </aside>
</div>
@endsection
