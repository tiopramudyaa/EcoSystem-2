@extends('dashboard')
@section('title', 'Tambah Laporan')
@section('page-title', 'Tambah Laporan')

@section('content')
<div class="max-w-2xl space-y-4">
    <a href="{{ route('admin.web-reports.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-sm font-semibold rounded-lg">Kembali ke Web Report Management</a>
    @include('hr-general.recruitment.components.form-errors')
    <form method="POST" action="{{ route('admin.web-reports.store') }}" enctype="multipart/form-data" autocomplete="off" class="bg-white rounded-xl border border-gray-200 p-5 space-y-4">
        @csrf
        <div>
            <label for="reporter_name" class="block text-sm font-semibold mb-1">Nama pelapor</label>
            <input id="reporter_name" name="reporter_name" type="text" required maxlength="100" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="reporter_contact" class="block text-sm font-semibold mb-1">Kontak (opsional)</label>
            <input id="reporter_contact" name="reporter_contact" type="text" maxlength="150" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="reported_name" class="block text-sm font-semibold mb-1">Nama terlapor</label>
            <input id="reported_name" name="reported_name" type="text" required maxlength="150" class="w-full rounded-lg border border-gray-300 px-3 py-2">
        </div>
        <div>
            <label for="chronology" class="block text-sm font-semibold mb-1">Kronologi</label>
            <textarea id="chronology" name="chronology" rows="6" required maxlength="20000" class="w-full rounded-lg border border-gray-300 px-3 py-2"></textarea>
        </div>
        <div>
            <label for="evidence" class="block text-sm font-semibold mb-1">Bukti (opsional)</label>
            <input id="evidence" name="evidence" type="file" accept=".jpg,.jpeg,.png,.gif,.pdf,.webp" class="block max-w-full">
            <p class="text-xs text-gray-500 mt-1">JPG, PNG, GIF, PDF, atau WebP. Maksimal 15 MB.</p>
        </div>
        <button type="submit" class="px-4 py-2 primary-gradient text-white rounded-lg text-sm font-semibold">Simpan Laporan</button>
    </form>
</div>
@endsection
