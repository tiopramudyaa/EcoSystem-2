@extends('dashboard')

@section('title', 'HRM Import')
@section('page-title', 'HRM Import')

@section('content')
<div class="space-y-4">
    <a href="{{ route('master.employee.detail', $id) }}" class="inline-flex items-center gap-2 text-sm font-semibold primary-text hover:underline">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> Employee detail
    </a>
    <h1 class="text-2xl font-bold text-gray-900">{{ trim($employee->first_name . ' ' . $employee->last_name) }}</h1>
    @foreach($sections as $key => $section)
        <details class="rounded-xl border border-gray-200 bg-white p-4">
            <summary class="cursor-pointer font-semibold text-gray-900">{{ $section['label'] }}</summary>
            @if($section['files'])
                <ul class="mt-3 space-y-2">
                    @foreach($section['files'] as $file)
                        <li><a class="text-sm primary-text underline" href="{{ route('master.employee.orangehrm.download', [$id, $key, $file['index']]) }}">{{ $file['name'] }}</a></li>
                    @endforeach
                </ul>
            @endif
            <dl class="mt-3 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                @foreach($section['values'] as $field => $value)
                    @if($value !== null && $value !== '' && !is_array($value))
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold text-gray-500">{{ str_replace(['_', '.'], [' ', ' · '], $field) }}</dt>
                            <dd class="break-words text-sm text-gray-900">{{ is_bool($value) ? ($value ? 'Yes' : 'No') : $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </details>
    @endforeach
</div>
@endsection
