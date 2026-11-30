@extends('dashboard')

@section('title', app()->isLocale('id') ? 'Integrasi EcoSlip' : 'EcoSlip Integration')
@section('page-title', app()->isLocale('id') ? 'Integrasi EcoSlip' : 'EcoSlip Integration')

@section('content')
@php
    $t = fn ($en, $id) => app()->isLocale('id') ? $id : $en;
    $datasets = [
        'employees' => $t('Employee data', 'Data karyawan'),
        'attendance' => $t('Attendance', 'Presensi'),
        'internal-timesheets' => $t('Internal timesheets', 'Timesheet internal'),
    ];
@endphp
<div class="mx-auto max-w-5xl space-y-4">
    <a href="{{ route('settings.index') }}" class="text-sm text-red-700">← {{ $t('Settings', 'Pengaturan') }}</a>
    @if (session('success'))
        <p role="status" class="rounded-lg bg-green-50 p-3 text-green-800">{{ session('success') }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section class="space-y-4 rounded-xl border bg-white p-5">
        <h2 class="font-semibold">{{ $t('Connection', 'Koneksi') }}</h2>
        <form method="POST" action="{{ route('settings.ecoslip.save') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <label class="block text-sm">{{ $t('EcoSlip base URL', 'URL dasar EcoSlip') }}
                <input class="mt-1 block w-full rounded-lg border-gray-300" name="ecoslip_origin" type="url" value="{{ $url }}" required>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($datasets as $key => $label)
                    <label class="block text-sm">{{ $label }} · {{ $t('API token', 'Token API') }}
                        <input class="mt-1 block w-full rounded-lg border-gray-300" name="{{ $key }}" type="password" maxlength="1024"
                               autocomplete="new-password" placeholder="{{ $configured[$key] ? $t('Configured', 'Terkonfigurasi') : '' }}">
                    </label>
                @endforeach
                <label class="block text-sm">{{ $t('Webhook secret', 'Secret webhook') }}
                    <input class="mt-1 block w-full rounded-lg border-gray-300" name="webhook" type="password" minlength="32" maxlength="1024"
                           autocomplete="new-password" placeholder="{{ $secretSaved ? $t('Saved', 'Tersimpan') : '' }}">
                </label>
            </div>
            <p class="text-sm text-gray-600">{{ $t('Enter the same API tokens and webhook secret in EcoSlip Settings. The API tokens stay with HCM when the callback domain changes.', 'Masukkan token API dan secret webhook yang sama di Pengaturan EcoSlip. Token API tetap tersimpan di HCM saat domain callback berubah.') }}</p>
            <label class="block text-sm"><input type="checkbox" name="reuse" value="1"> {{ $t('Reuse the saved webhook secret when changing the domain', 'Pakai secret webhook tersimpan saat mengganti domain') }}</label>
            <label class="block text-sm"><input type="checkbox" name="enabled" value="1" @checked($enabled)> {{ $t('Enable automatic delivery', 'Aktifkan pengiriman otomatis') }}</label>
            <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 text-white">{{ $t('Save', 'Simpan') }}</button>
        </form>
        <p class="break-all text-sm"><code>{{ $url.\App\Support\EcoSlipIntegration::CALLBACK }}</code></p>
        <form method="POST" action="{{ route('settings.ecoslip.test') }}">
            @csrf
            <button type="submit" class="rounded-lg border px-4 py-2" @disabled(!$secretSaved)>{{ $t('Send test webhook', 'Kirim webhook uji') }}</button>
        </form>
    </section>

    <section class="space-y-4 rounded-xl border bg-white p-5">
        <h2 class="font-semibold">{{ $t('Delivery history', 'Riwayat pengiriman') }}</h2>
        @if ($history->isEmpty())
            <p class="text-sm text-gray-600">{{ $t('No webhooks sent yet.', 'Belum ada webhook yang dikirim.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="p-2">{{ $t('Created', 'Dibuat') }}</th><th class="p-2">{{ $t('Data', 'Data') }}</th><th class="p-2">{{ $t('Month', 'Bulan') }}</th><th class="p-2">{{ $t('Status', 'Status') }}</th><th class="p-2">{{ $t('Attempts', 'Percobaan') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($history as $event)
                        @php
                            $status = match (true) {
                                $event->finished_at !== null && $event->error === null => $t('Accepted by EcoSlip', 'Diterima EcoSlip'),
                                $event->finished_at !== null => $t('Failed', 'Gagal'),
                                $event->revision !== $revision => $t('Superseded', 'Konfigurasi Diganti'),
                                $event->error !== null => $t('Waiting to retry', 'Menunggu Percobaan Ulang'),
                                default => $t('Queued', 'Dalam Antrean'),
                            };
                        @endphp
                        <tr class="border-b">
                            <td class="p-2">{{ $event->created_at }}</td><td class="p-2">{{ $datasets[$event->dataset] }}</td>
                            <td class="p-2">{{ $event->month }}</td><td class="p-2">{{ $status }} @if($event->error)<span class="block text-gray-600">{{ $event->error }}</span>@endif</td>
                            <td class="p-2">{{ $event->attempts }}</td>
                            <td class="p-2">
                                @if ($enabled && $event->revision === $revision && $event->finished_at && $event->error)
                                    <form method="POST" action="{{ route('settings.ecoslip.retry', ['event' => $event->id]) }}">
                                        @csrf
                                        <button type="submit" class="rounded-lg border px-3 py-1">{{ $t('Retry', 'Coba Lagi') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
