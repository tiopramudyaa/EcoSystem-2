@extends('dashboard')

@section('title', 'My Signature')
@section('page-title', 'My Signature')
@section('page-subtitle', 'Draw or upload the signature used on your timesheets')

@section('content')
<div class="bg-white rounded-xl border border-gray-200 p-6">
    @include('master.employee.sections.signature', ['isOwn' => true, 'signatureEmployeeId' => (int) (session('user')['id'] ?? 0), 'canManage' => false])
</div>
@endsection
