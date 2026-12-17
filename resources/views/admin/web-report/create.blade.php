@extends('dashboard')
@section('title', 'Add Report')
@section('page-title', 'Add Report')
@section('page-subtitle', 'Record a report received outside the public form.')

@section('content')
<div class="w-full max-w-2xl space-y-6 px-1 lg:px-2">
    <div>
        <a href="{{ route('admin.web-reports.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all">Back</a>
    </div>
    @include('hr-general.recruitment.components.form-errors')
    <form method="POST" action="{{ route('admin.web-reports.store') }}" enctype="multipart/form-data" autocomplete="off" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
        @csrf
        <div>
            <label for="reporter_name" class="block text-sm font-semibold mb-1">Reporter name</label>
            <input id="reporter_name" name="reporter_name" type="text" required maxlength="100" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="reporter_contact" class="block text-sm font-semibold mb-1">Contact (optional)</label>
            <input id="reporter_contact" name="reporter_contact" type="text" maxlength="150" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="reported_name" class="block text-sm font-semibold mb-1">Reported person</label>
            <input id="reported_name" name="reported_name" type="text" required maxlength="150" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="chronology" class="block text-sm font-semibold mb-1">Chronology</label>
            <textarea id="chronology" name="chronology" rows="6" required maxlength="20000" class="w-full rounded-lg border border-gray-300 px-3 py-2"></textarea>
        </div>
        <div>
            <label for="evidence" class="block text-sm font-semibold mb-1">Evidence (optional)</label>
            <input id="evidence" name="evidence" type="file" accept=".jpg,.jpeg,.png,.gif,.pdf,.webp" class="block max-w-full">
            <p class="text-xs text-gray-500 mt-1">JPG, PNG, GIF, PDF or WebP. Maximum 15 MB.</p>
        </div>
        <button type="submit" class="px-4 py-2 primary-gradient text-white rounded-lg text-sm font-semibold">Save Report</button>
    </form>
</div>
@endsection
