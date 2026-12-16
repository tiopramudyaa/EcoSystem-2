@extends('dashboard')

@section('title', app()->isLocale('id') ? 'Integrasi EcoSlip' : 'EcoSlip Integration')
@section('page-title', __('ui.settings.title'))
@section('page-subtitle', __('ui.settings.subtitle'))

@section('content')
@php
    $t = fn ($en, $id) => app()->isLocale('id') ? $id : $en;
    $datasets = [
        'employees' => [
            'label' => $t('Employee data', 'Data karyawan'),
            'hint' => $t('Roster of active internal employees.', 'Daftar karyawan internal yang aktif.'),
        ],
        'attendance' => [
            'label' => $t('Attendance', 'Presensi'),
            'hint' => $t('Monthly attendance records per employee.', 'Catatan presensi bulanan per karyawan.'),
        ],
        'internal-timesheets' => [
            'label' => $t('Internal timesheets', 'Timesheet internal'),
            'hint' => $t('Approved timesheet hours of internal employees.', 'Jam timesheet internal yang sudah disetujui.'),
        ],
    ];
    $labels = array_map(fn ($d) => $d['label'], $datasets);
    $sharedCount = count(array_filter($shared));
    $callback = $url.\App\Support\EcoSlipIntegration::CALLBACK;
    $navItems = [
        ['fa-paint-brush', __('ui.settings.nav.appearance')], ['fa-sliders-h', __('ui.settings.nav.preferences')],
        ['fa-bell', __('ui.settings.nav.notifications')], ['fa-shield-alt', __('ui.settings.nav.security')],
        ['fa-globe', __('ui.settings.nav.language')], ['fa-info-circle', __('ui.settings.nav.about')],
    ];
    $input = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 shadow-sm placeholder:text-gray-400 focus:border-red-500 focus:outline-none focus:ring-1 focus:ring-red-500';
    $row = 'px-4 sm:px-8 py-6';
    $rowInner = 'flex flex-col sm:flex-row items-start justify-between gap-4 sm:gap-8';
    $labelBox = 'w-full sm:w-48 flex-shrink-0';
    $control = 'w-full sm:max-w-md sm:flex-1';
@endphp

@if (session('success'))
    <div role="status" class="mb-4 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"><i class="fas fa-check-circle mr-2" aria-hidden="true"></i>{{ session('success') }}</div>
@endif
@if ($errors->any())
    <ul role="alert" class="mb-4 space-y-1 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        @foreach ($errors->all() as $error)
            <li><i class="fas fa-exclamation-circle mr-2" aria-hidden="true"></i>{{ $error }}</li>
        @endforeach
    </ul>
@endif

{{-- Every field below belongs to this form through its form="ecoslip-form" attribute, so rows stay free-form. --}}
<form id="ecoslip-form" method="POST" action="{{ route('settings.ecoslip.save') }}">
    @csrf
    <input type="hidden" name="revision" value="{{ $revision }}">
</form>

<div class="flex gap-0 items-start bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden min-h-[600px]">

    {{-- Left nav, same as Settings --}}
    <aside class="w-48 flex-shrink-0 border-r border-gray-100 py-3 hidden md:block">
        <nav>
            <ul class="space-y-0.5 px-2">
                @foreach ($navItems as [$icon, $text])
                    <li>
                        <a href="{{ route('settings.index') }}" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left transition-all text-sm text-gray-600 font-medium hover:bg-gray-50 hover:text-gray-800">
                            <i class="fas {{ $icon }} w-4 text-center flex-shrink-0 text-xs text-gray-400" aria-hidden="true"></i>
                            <span class="truncate">{{ $text }}</span>
                        </a>
                    </li>
                @endforeach
                <li>
                    <span aria-current="page" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-sm bg-red-50 text-red-700 font-semibold">
                        <i class="fas fa-link w-4 text-center flex-shrink-0 text-xs text-red-600" aria-hidden="true"></i>
                        <span>{{ $t('EcoSlip Integration', 'Integrasi EcoSlip') }}</span>
                    </span>
                </li>
            </ul>
        </nav>
    </aside>

    <div class="flex-1 min-w-0">
        {{-- Top bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-8 py-5 border-b border-gray-100">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">{{ $t('EcoSlip Integration', 'Integrasi EcoSlip') }}</h2>
                <p class="text-xs text-gray-400 mt-0.5">{{ $t('Connect HCM to EcoSlip and choose what it can read.', 'Hubungkan HCM ke EcoSlip dan pilih data yang boleh dibacanya.') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $enabled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $enabled ? $t('Delivery on', 'Pengiriman aktif') : $t('Delivery off', 'Pengiriman nonaktif') }}</span>
                <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $sharedCount > 0 ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-600' }}">{{ $t('Sharing', 'Dibagikan') }} {{ $sharedCount }}/{{ count($datasets) }}</span>
                <button type="submit" form="ecoslip-form" class="px-4 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">{{ $t('Save changes', 'Simpan perubahan') }}</button>
            </div>
        </div>

        <div class="divide-y divide-gray-100">

            {{-- Base URL --}}
            <div class="{{ $row }}">
                <div class="{{ $rowInner }}">
                    <div class="{{ $labelBox }}">
                        <label for="ecoslip_origin" class="text-sm font-medium text-gray-800">{{ $t('EcoSlip base URL', 'URL dasar EcoSlip') }}</label>
                        <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ $t('Where HCM sends change notifications.', 'Tujuan HCM mengirim notifikasi perubahan.') }}</p>
                    </div>
                    <div class="{{ $control }}">
                        <input id="ecoslip_origin" form="ecoslip-form" class="{{ $input }}" name="ecoslip_origin" type="url" autocomplete="off" value="{{ old('ecoslip_origin', $url) }}" required>
                    </div>
                </div>
            </div>

            {{-- Webhook secret --}}
            <div class="{{ $row }}">
                <div class="{{ $rowInner }}">
                    <div class="{{ $labelBox }}">
                        <label for="webhook" class="text-sm font-medium text-gray-800">{{ $t('Webhook secret', 'Secret webhook') }}</label>
                        <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ $t('Signs every notification. Use the same value in EcoSlip Settings.', 'Menandatangani setiap notifikasi. Pakai nilai yang sama di Pengaturan EcoSlip.') }}</p>
                        @if ($secretSaved)
                            <span class="mt-2 inline-block rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">{{ $t('Saved', 'Tersimpan') }}</span>
                        @endif
                    </div>
                    <div class="{{ $control }} space-y-3">
                        <input id="webhook" form="ecoslip-form" class="{{ $input }}" name="webhook" type="password" minlength="32" maxlength="1024" autocomplete="new-password"
                               placeholder="{{ $secretSaved ? $t('Leave blank to keep the saved secret', 'Kosongkan untuk tetap memakai secret tersimpan') : $t('At least 32 characters', 'Minimal 32 karakter') }}">
                        <label class="flex items-start gap-2 text-xs text-gray-600">
                            <input form="ecoslip-form" class="mt-0.5 h-4 w-4 rounded border border-gray-300 text-red-700 focus:ring-red-500" type="checkbox" name="reuse" value="1">
                            <span>{{ $t('Reuse the saved webhook secret when changing the domain', 'Pakai secret webhook tersimpan saat mengganti domain') }}</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Automatic delivery --}}
            <div class="{{ $row }}">
                <div class="{{ $rowInner }}">
                    <div class="{{ $labelBox }}">
                        <p class="text-sm font-medium text-gray-800">{{ $t('Automatic delivery', 'Pengiriman otomatis') }}</p>
                        <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ $t('Notify EcoSlip every few minutes when shared data changes. Needs a saved webhook secret.', 'Beri tahu EcoSlip setiap beberapa menit saat data yang dibagikan berubah. Perlu secret webhook tersimpan.') }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="relative inline-flex cursor-pointer items-center">
                            <input form="ecoslip-form" type="checkbox" name="enabled" value="1" class="peer sr-only" @checked(old('enabled', $enabled)) aria-label="{{ $t('Enable automatic delivery', 'Aktifkan pengiriman otomatis') }}">
                            <span class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-red-700 peer-focus-visible:ring-2 peer-focus-visible:ring-red-400"></span>
                            <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- Shared data: one row per dataset --}}
            <div class="px-4 sm:px-8 pt-6 pb-2">
                <p class="text-sm font-semibold text-gray-900">{{ $t('Data shared with EcoSlip', 'Data yang dibagikan ke EcoSlip') }}</p>
                <p class="text-xs text-gray-400 mt-0.5">{{ $t('Switch a dataset off to stop HCM from serving it to EcoSlip and from sending its notifications. API tokens stay with HCM when the callback domain changes.', 'Matikan sebuah data agar HCM berhenti menyajikannya ke EcoSlip dan berhenti mengirim notifikasinya. Token API tetap tersimpan di HCM saat domain callback berubah.') }}</p>
            </div>
            @foreach ($datasets as $key => $meta)
                <div class="{{ $row }}">
                    <div class="{{ $rowInner }}">
                        <div class="{{ $labelBox }}">
                            <p class="text-sm font-medium text-gray-800">{{ $meta['label'] }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ $meta['hint'] }}</p>
                            <div class="mt-2 flex flex-wrap gap-1.5 text-xs">
                                <span class="rounded-full px-2 py-0.5 {{ $shared[$key] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">{{ $shared[$key] ? $t('Shared', 'Dibagikan') : $t('Off', 'Nonaktif') }}</span>
                                <span class="rounded-full px-2 py-0.5 {{ $configured[$key] ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800' }}">{{ $configured[$key] ? $t('Token set', 'Token terisi') : $t('No token', 'Belum ada token') }}</span>
                            </div>
                        </div>
                        <div class="{{ $control }} flex items-start gap-4">
                            {{-- The hidden 0 makes an unchecked box still submit, so "off" is saved. --}}
                            <input form="ecoslip-form" type="hidden" name="share[{{ $key }}]" value="0">
                            <label class="relative mt-1 inline-flex shrink-0 cursor-pointer items-center">
                                <input form="ecoslip-form" type="checkbox" name="share[{{ $key }}]" value="1" class="peer sr-only" @checked(old("share.$key", $shared[$key]))
                                       aria-label="{{ $t('Share', 'Bagikan') }} {{ $meta['label'] }}">
                                <span class="h-6 w-11 rounded-full bg-gray-300 transition peer-checked:bg-red-700 peer-focus-visible:ring-2 peer-focus-visible:ring-red-400"></span>
                                <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5"></span>
                            </label>
                            <div class="min-w-0 flex-1">
                                <label for="token-{{ $key }}" class="mb-1 block text-xs font-medium text-gray-500">{{ $t('API token', 'Token API') }}</label>
                                <input id="token-{{ $key }}" form="ecoslip-form" class="{{ $input }}" name="{{ $key }}" type="password" maxlength="1024" autocomplete="new-password"
                                       placeholder="{{ $configured[$key] ? $t('Leave blank to keep the saved token', 'Kosongkan untuk tetap memakai token tersimpan') : $t('Paste the token', 'Tempel token') }}">
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
            <div class="px-4 sm:px-8 py-4">
                <p class="flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    <i class="fas fa-shield-alt mt-0.5" aria-hidden="true"></i>
                    <span>{{ $t('Payroll, reimbursement and cash advance amounts are not shared with EcoSlip. Only the datasets above can be turned on.', 'Nominal payroll, reimbursement, dan cash advance tidak dibagikan ke EcoSlip. Hanya data di atas yang dapat diaktifkan.') }}</span>
                </p>
            </div>

            {{-- Callback --}}
            <div class="{{ $row }}">
                <div class="{{ $rowInner }}">
                    <div class="{{ $labelBox }}">
                        <p class="text-sm font-medium text-gray-800">{{ $t('Callback address', 'Alamat callback') }}</p>
                        <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ $t('The address EcoSlip receives notifications on.', 'Alamat tempat EcoSlip menerima notifikasi.') }}</p>
                    </div>
                    <div class="{{ $control }} space-y-3">
                        <div class="flex items-center gap-2">
                            <code id="ecoslip-callback" class="min-w-0 flex-1 break-all rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-700">{{ $callback }}</code>
                            <button type="button" class="px-3 py-2 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition" data-copy="#ecoslip-callback"
                                    data-done="{{ $t('Copied', 'Tersalin') }}">{{ $t('Copy', 'Salin') }}</button>
                        </div>
                        <form method="POST" action="{{ route('settings.ecoslip.test') }}" class="flex flex-wrap items-center gap-3">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition disabled:cursor-not-allowed disabled:opacity-50" @disabled(!$secretSaved)>{{ $t('Send test webhook', 'Kirim webhook uji') }}</button>
                            @unless ($secretSaved)
                                <span class="text-xs text-gray-400">{{ $t('Save a webhook secret first.', 'Simpan secret webhook terlebih dahulu.') }}</span>
                            @endunless
                        </form>
                    </div>
                </div>
            </div>

            {{-- History --}}
            <div class="{{ $row }}">
                <p class="text-sm font-semibold text-gray-900">{{ $t('Delivery history', 'Riwayat pengiriman') }}</p>
                @if ($history->isEmpty())
                    <p class="mt-2 text-xs text-gray-400">{{ $t('No webhooks sent yet.', 'Belum ada webhook yang dikirim.') }}</p>
                @else
                    <div class="mt-3 overflow-x-auto rounded-xl border border-gray-100">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50"><tr class="text-xs uppercase text-gray-500"><th class="px-3 py-2">{{ $t('Created', 'Dibuat') }}</th><th class="px-3 py-2">{{ $t('Data', 'Data') }}</th><th class="px-3 py-2">{{ $t('Month', 'Bulan') }}</th><th class="px-3 py-2">{{ $t('Status', 'Status') }}</th><th class="px-3 py-2">{{ $t('Attempts', 'Percobaan') }}</th><th></th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                            @foreach ($history as $event)
                                @php
                                    [$status, $tone] = match (true) {
                                        $event->finished_at !== null && $event->error === null => [$t('Accepted by EcoSlip', 'Diterima EcoSlip'), 'bg-green-100 text-green-800'],
                                        $event->finished_at !== null => [$t('Failed', 'Gagal'), 'bg-red-100 text-red-800'],
                                        $event->revision !== $revision => [$t('Superseded', 'Konfigurasi Diganti'), 'bg-gray-100 text-gray-600'],
                                        $event->error !== null => [$t('Waiting to retry', 'Menunggu Percobaan Ulang'), 'bg-amber-100 text-amber-800'],
                                        default => [$t('Queued', 'Dalam Antrean'), 'bg-blue-100 text-blue-800'],
                                    };
                                @endphp
                                <tr class="align-top text-gray-700">
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $event->created_at }}</td>
                                    <td class="px-3 py-2">{{ $labels[$event->dataset] ?? $event->dataset }}</td>
                                    <td class="px-3 py-2">{{ $event->month }}</td>
                                    <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs {{ $tone }}">{{ $status }}</span>@if($event->error)<span class="mt-1 block text-xs text-gray-500">{{ $event->error }}</span>@endif</td>
                                    <td class="px-3 py-2">{{ $event->attempts }}</td>
                                    <td class="px-3 py-2">
                                        @if ($enabled && $event->revision === $revision && $event->finished_at && $event->error)
                                            <form method="POST" action="{{ route('settings.ecoslip.retry', ['event' => $event->id]) }}">
                                                @csrf
                                                <button type="submit" class="px-3 py-1 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">{{ $t('Retry', 'Coba Lagi') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
        const text = document.querySelector(button.dataset.copy)?.textContent.trim() ?? '';
        try { await navigator.clipboard.writeText(text); } catch { return; }
        const label = button.textContent;
        button.textContent = button.dataset.done;
        setTimeout(() => { button.textContent = label; }, 1500);
    }));
</script>
@endsection
