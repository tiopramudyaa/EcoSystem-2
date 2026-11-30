@extends('dashboard')

@section('title', $rkLang === 'en' ? 'Recruitment Performance' : 'Kinerja Rekrutmen')
@section('page-title', $rkLang === 'en' ? 'Recruitment Performance' : 'Kinerja Rekrutmen')

@section('content')
    @include('hr-general.recruitment.components.hub-tabs')

    @if (!$available)
        <div role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-amber-900">
            {{ $rkLang === 'en' ? 'Recruitment performance is temporarily unavailable.' : 'Laporan kinerja rekrutmen sedang tidak tersedia.' }}
        </div>
    @else
        @include('hr-general.recruitment.performance-report')
    @endif
@endsection
