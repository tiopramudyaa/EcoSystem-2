@extends('dashboard')
@section('title', 'Delivery Support')
@section('page-title', 'Delivery Support')
@section('page-subtitle', 'Manage all support delivery items')

@push('styles')
<style>
    .primary-focus:focus { border-color: var(--primary-color) !important; box-shadow: 0 0 0 3px rgba(var(--primary-rgb), 0.15) !important; outline: none !important; }

    /* Summary tiles - clickable, men-drive filter tabel yang sama dengan header kolom */
    .stat-tile {
        display: block; width: 100%; text-align: left;
        padding: 0.875rem 1rem;
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 0.75rem;
        box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        transition: box-shadow 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
        cursor: pointer;
    }
    .stat-tile:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.08); transform: translateY(-1px); }
    .stat-tile.is-active { border-color: var(--primary-color); box-shadow: 0 0 0 2px rgba(var(--primary-rgb), 0.18); }
    .stat-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2rem; height: 2rem; border-radius: 0.5rem; font-size: 0.875rem;
    }

    /* ── Per-column header sort + filter (sejajar Delivery Project list) ──────── */
    .sup-th { padding: 0; }
    .sup-th-btn { width: 100%; display: flex; align-items: center; gap: 0.375rem; padding: 0.75rem 1.5rem; cursor: pointer; background: transparent; text-align: left; font-size: 0.75rem; font-weight: 500; color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em; }
    .sup-th-btn:hover { background: #f3f4f6; }
    .sup-sort-icon { color: #d1d5db; font-weight: 400; text-transform: none; letter-spacing: normal; font-size: 0.8rem; }
    .sup-sort-icon.active { color: #ef4444; font-weight: 700; }
    .sup-funnel { width: 0.8rem; height: 0.8rem; color: #d1d5db; margin-left: auto; flex-shrink: 0; }
    .sup-funnel.active { color: #ef4444; }
    .sup-panel { background: #fff; border: 1px solid #f3f4f6; border-radius: 0.75rem; box-shadow: 0 10px 25px rgba(0,0,0,0.15); padding: 0.75rem; min-width: 220px; text-transform: none; letter-spacing: normal; }
    .sup-panel-label { display: block; font-size: 11px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: 0.03em; margin-bottom: 0.25rem; }
    .sup-panel-input { width: 100%; padding: 0.375rem 0.5rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font-size: 0.875rem; font-weight: 400; text-transform: none; color: #374151; background: #fff; }
    .sup-panel-input:focus { outline: none; border-color: #f87171; box-shadow: 0 0 0 3px rgba(254,202,202,0.5); }
    .sup-sort-btn { flex: 1; padding: 0.375rem 0.5rem; font-size: 0.75rem; color: #4b5563; border: 1px solid #e5e7eb; border-radius: 0.375rem; background: #fff; cursor: pointer; }
    .sup-sort-btn:hover { background: #f9fafb; }
    .sup-clear-btn { margin-top: 0.75rem; width: 100%; padding: 0.375rem 0.5rem; font-size: 0.75rem; color: #4b5563; border: 1px solid #e5e7eb; border-radius: 0.375rem; background: #fff; cursor: pointer; }
    .sup-clear-btn:hover { background: #f9fafb; }
    /* Filter checklist (ala Excel) */
    /* Panel = kolom flex: daftar centang menyusut dan scroll sendiri bila layar sempit,
       sedangkan Sort, Search, Apply, dan Clear tetap terlihat. */
    .sup-panel:not(.hidden) { display: flex; flex-direction: column; overflow: hidden; }
    .sup-panel > * { flex-shrink: 0; }
    .sup-panel > .sup-check { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
    .sup-check > :not(.sup-check-list) { flex-shrink: 0; }
    .sup-check > .sup-check-list { flex: 1 1 auto; min-height: 96px; }
    .sup-check-list { margin-top: 0.5rem; max-height: 260px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 0.375rem; padding: 0.25rem 0; }
    .sup-check-item { display: flex; align-items: center; gap: 0.5rem; padding: 0.25rem 0.5rem; font-size: 0.8125rem; font-weight: 400; color: #374151; text-transform: none; letter-spacing: normal; cursor: pointer; }
    .sup-check-item:hover { background: #f9fafb; }
    .sup-check-item.hidden { display: none; }
    .sup-check-item input { accent-color: #ef4444; flex-shrink: 0; }
    .sup-check-item span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sup-apply-btn { flex: 1; padding: 0.375rem 0.5rem; font-size: 0.75rem; font-weight: 600; color: #fff; border: 1px solid #ef4444; border-radius: 0.375rem; background: #ef4444; cursor: pointer; }
    .sup-apply-btn:hover { background: #dc2626; }
    .sup-apply-btn:disabled { opacity: 0.5; cursor: not-allowed; }
    .sup-clear-inline { margin-top: 0; flex: 1; }
</style>
@endpush

@section('content')
<div class="min-h-screen bg-gray-50">
    {{-- Flash success/error toast sudah ditampilkan layout dashboard.blade.php.
         Jangan diulang di sini: toast jadi dobel. --}}

    @if($errors->any())
        <script>document.addEventListener('DOMContentLoaded',()=>showNotification(@json($errors->first()),'error'));</script>
    @endif

    {{-- Sub Navigation Tabs --}}
    <div class="mb-6 bg-white rounded-lg shadow-sm border border-gray-200">
        <nav class="flex space-x-1 p-1" aria-label="Tabs">
            <a href="{{ route('delivery.support.index') }}"
               class="flex-1 sm:flex-none px-4 py-2.5 text-sm font-medium text-center rounded-lg transition-all
                      {{ Request::routeIs('delivery.support.index') ? 'primary-gradient text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100' }}">
                <i class="fas fa-headset mr-2"></i>
                <span>Support</span>
            </a>
            <a href="{{ route('delivery.support.planning-list') }}"
               class="flex-1 sm:flex-none px-4 py-2.5 text-sm font-medium text-center rounded-lg transition-all
                      {{ Request::routeIs('delivery.support.planning-list') ? 'primary-gradient text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100' }}">
                <i class="fas fa-tasks mr-2"></i>
                <span>Planning</span>
            </a>
        </nav>
    </div>

    {{-- ── Data turunan untuk summary, opsi filter, dan penanda baris ───────────
         Semuanya dihitung dari koleksi $supports yang memang sudah dimuat penuh
         untuk tabel, jadi tidak ada query tambahan. --}}
    @php
        $today     = \Illuminate\Support\Carbon::today();
        $soonLimit = $today->copy()->addDays(30);

        $progressOf = fn($s) => (float) ($s->calculated_progress ?? 0);

        // Bucket progress - nilai ini juga dipakai sebagai data-bucket & value filter.
        $bucketOf = function ($s) use ($progressOf) {
            $p = $progressOf($s);
            if ($p >= 100) return 'completed';
            return $p > 0 ? 'in progress' : 'not started';
        };

        // Timeline flag - eksklusif (tepat satu label per baris) supaya angka tile
        // tidak saling tumpang tindih. Support yang sudah Completed tidak dihitung
        // sebagai overdue/ending soon karena pekerjaannya memang sudah selesai.
        $timelineOf = function ($s) use ($today, $soonLimit, $progressOf) {
            if (!$s->end_date)                 return 'none';
            if ($progressOf($s) >= 100)        return '';
            if ($s->end_date->lt($today))      return 'overdue';
            if ($s->end_date->lte($soonLimit)) return 'soon';
            if ($s->start_date && $s->start_date->gt($today)) return 'upcoming';
            return 'active';
        };

        $statTotal       = $supports->count();
        $statInProgress  = $supports->filter(fn($s) => $bucketOf($s) === 'in progress')->count();
        $statCompleted   = $supports->filter(fn($s) => $bucketOf($s) === 'completed')->count();
        $statNotStarted  = $supports->filter(fn($s) => $bucketOf($s) === 'not started')->count();
        $statSoon        = $supports->filter(fn($s) => $timelineOf($s) === 'soon')->count();
        $statOverdue     = $supports->filter(fn($s) => $timelineOf($s) === 'overdue')->count();
        $statUpcoming    = $supports->filter(fn($s) => $timelineOf($s) === 'upcoming')->count();
        $statNoTimeline  = $supports->filter(fn($s) => $timelineOf($s) === 'none')->count();
        $statClients     = $supports->map(fn($s) => $s->client->basicData->name_1 ?? null)->filter()->unique()->count();

        $statPct = fn($n) => $statTotal > 0 ? round($n / $statTotal * 100) : 0;

        // Opsi distinct untuk filter per-kolom (desktop)
        $clientOptions = $supports->map(fn($s) => $s->client->basicData->name_1 ?? null)->filter()->unique()->sort()->values();
        $typeOptions   = $supports->pluck('type')->filter()->unique()->sort()->values();
        $methodOptions = $supports->pluck('support_method')->filter()->unique()->sort()->values();

        // Opsi checklist: nilai (sama dengan atribut data-* baris, huruf kecil) => label.
        // unique() tanpa pembeda huruf besar-kecil supaya "Foo" dan "foo" jadi satu opsi.
        $checkOptions = fn($labels) => $labels->unique(fn($v) => strtolower($v))
            ->mapWithKeys(fn($v) => [strtolower($v) => $v])->all();
        $clientChecks   = $checkOptions($clientOptions);
        $typeChecks     = $checkOptions($typeOptions);
        $methodChecks   = $checkOptions($methodOptions);
        $bucketChecks   = ['not started' => 'Not Started', 'in progress' => 'In Progress', 'completed' => 'Completed'];
        $timelineChecks = ['active' => 'Running', 'soon' => 'Ending ≤ 30 days', 'overdue' => 'Past end date', 'upcoming' => 'Upcoming', 'none' => 'No timeline'];
        // "(Blanks)" hanya untuk kolom yang memang bisa kosong.
        $blankClient = $supports->contains(fn($s) => blank($s->client->basicData->name_1 ?? null));
        $blankType   = $supports->contains(fn($s) => blank($s->type));
        $blankMethod = $supports->contains(fn($s) => blank($s->support_method));
    @endphp

    {{-- ── Summary ─────────────────────────────────────────────────────────────
         Tiap tile mengklik filter yang sama dengan filter header kolom
         (state supState.filters, lihat supCheckApply), supaya angka tile dan
         isi tabel tidak pernah bercerita beda. --}}
    <div class="mb-6">
        <div class="flex items-baseline justify-between mb-3">
            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Summary</h3>
            <span class="text-xs text-gray-400 hidden sm:inline">Click a card to filter the list</span>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            {{-- Total --}}
            <button type="button" class="stat-tile" data-stat-key="__all__" data-stat-value=""
                    title="Show all support items">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-gray-100 text-gray-600"><i class="fas fa-headset"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statTotal }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Total Delivery Support</p>
                <p class="text-xs text-gray-400">{{ $statClients }} clients</p>
            </button>
            {{-- Progress: In Progress --}}
            <button type="button" class="stat-tile" data-stat-key="bucket" data-stat-value="in progress">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-blue-100 text-blue-700"><i class="fas fa-spinner"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statInProgress }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">In Progress</p>
                <p class="text-xs text-gray-400">{{ $statPct($statInProgress) }}% of total</p>
            </button>
            {{-- Progress: Completed --}}
            <button type="button" class="stat-tile" data-stat-key="bucket" data-stat-value="completed">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-green-100 text-green-700"><i class="fas fa-check-circle"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statCompleted }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Completed</p>
                <p class="text-xs text-gray-400">{{ $statPct($statCompleted) }}% of total</p>
            </button>
            {{-- Progress: Not Started --}}
            <button type="button" class="stat-tile" data-stat-key="bucket" data-stat-value="not started">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-gray-100 text-gray-500"><i class="fas fa-hourglass-start"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statNotStarted }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Not Started</p>
                <p class="text-xs text-gray-400">{{ $statPct($statNotStarted) }}% of total</p>
            </button>
            {{-- Timeline: ending soon --}}
            <button type="button" class="stat-tile" data-stat-key="timeline" data-stat-value="soon"
                    title="End date within 30 days (excluding completed)">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-orange-100 text-orange-700"><i class="fas fa-hourglass-half"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statSoon }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Ending &le; 30 days</p>
                <p class="text-xs text-gray-400">still open</p>
            </button>
            {{-- Timeline: overdue --}}
            <button type="button" class="stat-tile" data-stat-key="timeline" data-stat-value="overdue"
                    title="End date already passed and progress is below 100%">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-red-100 text-red-700"><i class="fas fa-triangle-exclamation"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statOverdue }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Past End Date</p>
                <p class="text-xs {{ $statOverdue > 0 ? 'text-red-600 font-medium' : 'text-gray-400' }}">not completed</p>
            </button>
            {{-- Timeline: upcoming --}}
            <button type="button" class="stat-tile" data-stat-key="timeline" data-stat-value="upcoming"
                    title="Start date is still in the future">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-indigo-100 text-indigo-700"><i class="fas fa-calendar-plus"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statUpcoming }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Upcoming</p>
                <p class="text-xs text-gray-400">not started yet</p>
            </button>
            {{-- Timeline: belum diisi --}}
            <button type="button" class="stat-tile" data-stat-key="timeline" data-stat-value="none"
                    title="End date is not filled in">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-yellow-100 text-yellow-700"><i class="fas fa-calendar-xmark"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statNoTimeline }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">No Timeline</p>
                <p class="text-xs text-gray-400">end date empty</p>
            </button>
        </div>
    </div>

    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        {{-- Card Header --}}
        <div class="px-4 sm:px-6 py-4 bg-gray-50 border-b border-gray-200">
            <div class="flex justify-between items-center flex-wrap gap-4">
                <h3 class="text-lg font-medium text-gray-900">All Support Items</h3>
                <div class="flex items-center gap-2">
                {{-- Export mengikuti filter/sort yang sedang aktif di tabel:
                     id baris yang terlihat dikirim sebagai query `ids`. --}}
                @if($can('delivery-support.export'))
                <button type="button" onclick="supExportExcel(this)"
                        class="inline-flex items-center gap-2 border border-gray-300 bg-white text-gray-700 font-semibold py-2 px-4 rounded-lg hover:bg-gray-50 transition duration-300 text-sm disabled:opacity-60 disabled:cursor-not-allowed">
                    <i class="fas fa-file-excel text-green-600"></i>
                    <span class="hidden sm:inline">Export Excel</span>
                    <span class="sm:hidden">Export</span>
                </button>
                @endif
                @if($can('delivery-support.add-new'))
                <a href="{{ route('delivery.support.create') }}"
                   class="primary-gradient text-white font-bold py-2 px-4 rounded-lg hover:opacity-90 transition duration-300 text-sm">
                    <i class="fas fa-plus mr-2"></i>
                    Add Delivery Support
                </a>
                @endif
                </div>
            </div>
        </div>

        {{-- Search Bar - selaras dengan style input pada Create form (rounded-lg + border eksplisit + padding seragam) --}}
        <div class="p-4">
            <input type="search" id="support-search"
                placeholder="Search by client, ticket ID, or description..."
                class="block w-full border border-gray-300 rounded-lg shadow-sm primary-focus transition text-sm px-4 py-2.5">
        </div>

        {{-- MOBILE VIEW: Card Layout --}}
        <div class="block lg:hidden px-4 pb-4">
            <div id="mobile-support-list" class="space-y-4">
                @forelse($supports as $support)
                    @php
                        $progress = $support->calculated_progress ?? 0;
                        $progressColor = $progress >= 100 ? '#10b981' : ($progress > 50 ? '#3b82f6' : ($progress > 0 ? '#f59e0b' : '#9ca3af'));
                    @endphp
                    <div class="support-card bg-white border border-gray-200 rounded-lg shadow-sm hover:shadow-md transition-shadow cursor-pointer"
                         onclick="window.location.href='{{ route('delivery.support.show', $support->id) }}'"
                         data-client="{{ strtolower($support->client->basicData->name_1 ?? '') }}"
                         data-type="{{ strtolower($support->type ?? '') }}"
                         data-io="{{ strtolower($support->io_number ?? '') }}"
                         data-method="{{ strtolower($support->support_method ?? '') }}"
                         data-bucket="{{ $bucketOf($support) }}"
                         data-timeline="{{ $timelineOf($support) }}"
                         data-searchable="{{ strtolower(($support->client->basicData->name_1 ?? '') . ' ' . ($support->type ?? '') . ' ' . ($support->name ?? '') . ' ' . ($support->io_number ?? '')) }}">
                        <div class="bg-gray-50 px-4 py-3 border-b border-gray-200">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h4 class="text-base font-semibold text-gray-900">
                                        {{ $support->name ?? 'Support #' . $support->id }}
                                    </h4>
                                    <p class="text-sm text-gray-600 mt-1">{{ $support->client->basicData->name_1 ?? 'N/A' }}</p>
                                </div>
                                @if($support->type)
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                        {{ $support->type }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="px-4 py-3 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-500">IO Number</span>
                                <span class="text-sm font-medium {{ $support->io_number ? 'text-gray-900' : 'text-gray-400' }}">
                                    {{ $support->io_number ?: '-' }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-500">Progress</span>
                                <div class="flex items-center space-x-3">
                                    <div class="w-24 bg-gray-200 rounded-full h-2">
                                        <div class="h-2 rounded-full" style="width: {{ $progress }}%; background-color: {{ $progressColor }};"></div>
                                    </div>
                                    <span class="text-sm font-bold" style="color: {{ $progressColor }}">{{ number_format($progress, 1) }}%</span>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <span class="text-gray-500">Start:</span>
                                    <p class="font-medium text-gray-900">{{ $support->start_date ? $support->start_date->format('d M Y') : 'N/A' }}</p>
                                </div>
                                <div>
                                    <span class="text-gray-500">End:</span>
                                    <p class="font-medium text-gray-900">{{ $support->end_date ? $support->end_date->format('d M Y') : 'N/A' }}</p>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-gray-200">
                                <div class="flex justify-between items-center text-sm">
                                    <span class="text-gray-500">Support Method:</span>
                                    <span class="font-medium text-gray-900">{{ $support->support_method ?? 'N/A' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-12">
                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <h3 class="mt-2 text-sm font-medium text-gray-900">No support items</h3>
                        <p class="mt-1 text-sm text-gray-500">Get started by creating a new support item.</p>
                    </div>
                @endforelse
                <div id="mobile-no-results" class="hidden text-center py-8">
                    <p class="text-sm text-gray-500">No support items match your search.</p>
                </div>
            </div>
        </div>

        {{-- DESKTOP VIEW: Table Layout --}}
        <div class="hidden lg:block px-4 pb-4">
            <div class="table-container border border-gray-200 rounded-lg" style="max-height: 600px; overflow-y: auto;">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50 sticky top-0 z-10">
                        <tr class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            {{-- Client: sort + searchable select filter --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-client', this)">
                                    <span>Customer</span>
                                    <span id="sup-sort-client" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'client'])
                                </button>
                                <div id="sup-panel-client" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'client'])
                                    <label class="sup-panel-label">Filter</label>
                                    @include('delivery.support.list.partials.sup-checklist', ['key' => 'client', 'options' => $clientChecks, 'blanks' => $blankClient])
                                </div>
                            </th>
                            {{-- Support Name: sort + keyword filter --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-name', this)">
                                    <span>Support Name</span>
                                    <span id="sup-sort-name" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'name'])
                                </button>
                                <div id="sup-panel-name" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'name'])
                                    <label class="sup-panel-label">Search</label>
                                    <input type="text" oninput="supSetFilter('name', this.value)" placeholder="Type support name..." class="sup-panel-input">
                                    @include('delivery.support.list.partials.sup-clear', ['key' => 'name'])
                                </div>
                            </th>
                            {{-- Type: sort + select filter --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-type', this)">
                                    <span>Support Type</span>
                                    <span id="sup-sort-type" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'type'])
                                </button>
                                <div id="sup-panel-type" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'type'])
                                    <label class="sup-panel-label">Filter</label>
                                    @include('delivery.support.list.partials.sup-checklist', ['key' => 'type', 'options' => $typeChecks, 'blanks' => $blankType])
                                </div>
                            </th>
                            {{-- IO Number: sort + keyword filter --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-io', this)">
                                    <span>IO Number</span>
                                    <span id="sup-sort-io" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'io'])
                                </button>
                                <div id="sup-panel-io" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'io'])
                                    <label class="sup-panel-label">Search</label>
                                    <input type="text" oninput="supSetFilter('io', this.value)" placeholder="Type IO number..." class="sup-panel-input">
                                    @include('delivery.support.list.partials.sup-clear', ['key' => 'io'])
                                </div>
                            </th>
                            {{-- Progress: sort (numerik) + filter bucket --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-bucket', this)">
                                    <span>Progress</span>
                                    <span id="sup-sort-progress" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'bucket'])
                                </button>
                                <div id="sup-panel-bucket" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'progress'])
                                    <label class="sup-panel-label">Filter</label>
                                    @include('delivery.support.list.partials.sup-checklist', ['key' => 'bucket', 'options' => $bucketChecks, 'blanks' => false])
                                </div>
                            </th>
                            {{-- Timeline: sort by end date + filter status timeline --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-timeline', this)">
                                    <span>Timeline</span>
                                    <span id="sup-sort-timeline" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'timeline'])
                                </button>
                                <div id="sup-panel-timeline" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'timeline'])
                                    <label class="sup-panel-label">Filter</label>
                                    @include('delivery.support.list.partials.sup-checklist', ['key' => 'timeline', 'options' => $timelineChecks, 'blanks' => false])
                                </div>
                            </th>
                            {{-- Method: sort + select filter --}}
                            <th class="sup-th relative bg-gray-50 border-b">
                                <button type="button" class="sup-th-btn" onclick="toggleSupPanel('sup-panel-method', this)">
                                    <span>Method</span>
                                    <span id="sup-sort-method" class="sup-sort-icon">⇅</span>
                                    @include('delivery.support.list.partials.sup-funnel', ['key' => 'method'])
                                </button>
                                <div id="sup-panel-method" class="sup-panel hidden">
                                    @include('delivery.support.list.partials.sup-sort-btns', ['key' => 'method'])
                                    <label class="sup-panel-label">Filter</label>
                                    @include('delivery.support.list.partials.sup-checklist', ['key' => 'method', 'options' => $methodChecks, 'blanks' => $blankMethod])
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200" id="desktop-support-table-body">
                        @forelse($supports as $support)
                            @php
                                $progress = $support->calculated_progress ?? 0;
                                $progressColor = $progress >= 100 ? '#10b981' : ($progress > 50 ? '#3b82f6' : ($progress > 0 ? '#f59e0b' : '#9ca3af'));
                            @endphp
                            <tr class="support-row hover:bg-gray-50 transition-colors cursor-pointer"
                                data-id="{{ $support->id }}"
                                onclick="window.location.href='{{ route('delivery.support.show', $support->id) }}'"
                                data-client="{{ strtolower($support->client->basicData->name_1 ?? '') }}"
                                data-name="{{ strtolower($support->name ?? '') }}"
                                data-type="{{ strtolower($support->type ?? '') }}"
                                data-io="{{ strtolower($support->io_number ?? '') }}"
                                data-method="{{ strtolower($support->support_method ?? '') }}"
                                data-bucket="{{ $bucketOf($support) }}"
                                data-timeline="{{ $timelineOf($support) }}"
                                data-progress="{{ $progress }}"
                                data-end="{{ optional($support->end_date)->timestamp ?? 0 }}"
                                data-searchable="{{ strtolower(($support->client->basicData->name_1 ?? '') . ' ' . ($support->type ?? '') . ' ' . ($support->name ?? '') . ' ' . ($support->io_number ?? '')) }}">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-gray-900">{{ $support->client->basicData->name_1 ?? 'N/A' }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    {{ $support->name ?? 'Support #' . $support->id }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($support->type)
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                            {{ $support->type }}
                                        </span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    @if($support->io_number)
                                        <span class="font-medium text-gray-900">{{ $support->io_number }}</span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-24 bg-gray-200 rounded-full h-2">
                                            <div class="h-2 rounded-full" style="width: {{ $progress }}%; background-color: {{ $progressColor }};"></div>
                                        </div>
                                        <span class="text-sm font-bold" style="color: {{ $progressColor }}">{{ number_format($progress, 1) }}%</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    {{ $support->start_date ? $support->start_date->format('d M') : '-' }} - {{ $support->end_date ? $support->end_date->format('d M Y') : '-' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    {{ $support->support_method ?? 'N/A' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                    <h3 class="mt-2 text-sm font-medium text-gray-900">No support items</h3>
                                    <p class="mt-1 text-sm text-gray-500">Get started by creating a new support item.</p>
                                </td>
                            </tr>
                        @endforelse
                        <tr id="desktop-no-results-row" class="hidden">
                            <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">
                                No support items match your search.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    // ── Desktop header: per-column sort + filter, summary tiles, dan search bar
    // berbagi satu state. Fungsi-fungsi ini global karena markup header memakai
    // inline onclick/onchange (pola yang sama dengan Delivery Project list).
    const SUP_TEXT_FILTERS = ['name', 'io'];
    const SUP_SORT_KEYS    = ['client', 'name', 'type', 'io', 'progress', 'timeline', 'method'];
    const supState = { sortKey: null, sortDir: 'asc', filters: {} };
    // Kolom dengan filter checklist: state-nya array nilai yang DIPILIH
    // (kosong / tidak ada = tidak difilter). Kolom teks (name, io) tetap string.
    const SUP_CHECK_FILTERS = ['client', 'type', 'bucket', 'timeline', 'method'];
    const SUP_BLANK = '__blank__';
    const supFilterActive = v => Array.isArray(v) ? v.length > 0 : !!v;
    // Cocok dengan satu nilai tertentu saja? (dipakai summary tile)
    const supFilterIs = (key, val) => {
        const f = supState.filters[key];
        return Array.isArray(f) ? (f.length === 1 && f[0] === val) : f === val;
    };
    function supBuildSets() {
        const sets = {};
        SUP_CHECK_FILTERS.forEach(k => {
            const f = supState.filters[k];
            if (Array.isArray(f) && f.length) sets[k] = new Set(f);
        });
        return sets;
    }

    function supSearchTerm() {
        const input = document.getElementById('support-search');
        return input ? input.value.toLowerCase().trim() : '';
    }

    // Satu baris/card lolos bila cocok search bar DAN semua filter aktif.
    // sets = {key: Set} untuk kolom checklist (dibuat sekali per proses filter).
    function supMatches(el, sets, term) {
        if (!(el.dataset.searchable || '').includes(term)) return false;
        const f = supState.filters;
        for (const key in f) {
            const val = f[key];
            // Card mobile tidak membawa semua data-* milik baris desktop (mis. name);
            // filter untuk key yang tidak ada diabaikan, bukan dianggap tidak cocok.
            if (!supFilterActive(val) || !(key in el.dataset)) continue;
            const data = el.dataset[key] || '';
            if (sets[key]) { if (!sets[key].has(data === '' ? SUP_BLANK : data)) return false; }
            else if (SUP_TEXT_FILTERS.includes(key)) { if (!data.includes(val)) return false; }
            else if (data !== val) return false;
        }
        return true;
    }

    function applySupportView() {
        const sets = supBuildSets();
        const term = supSearchTerm();
        const tbody = document.getElementById('desktop-support-table-body');
        if (tbody) {
            const rows = Array.from(tbody.querySelectorAll('tr.support-row'));
            const visible = [];
            rows.forEach(row => {
                const ok = supMatches(row, sets, term);
                row.style.display = ok ? '' : 'none';
                if (ok) visible.push(row);
            });

            if (supState.sortKey) {
                const k = supState.sortKey;
                const dir = supState.sortDir === 'desc' ? -1 : 1;
                visible.sort((a, b) => {
                    if (k === 'progress') return ((Number(a.dataset.progress) || 0) - (Number(b.dataset.progress) || 0)) * dir;
                    // Timeline diurutkan berdasarkan end date, bukan teks labelnya.
                    if (k === 'timeline') return ((Number(a.dataset.end) || 0) - (Number(b.dataset.end) || 0)) * dir;
                    return (a.dataset[k] || '').localeCompare(b.dataset[k] || '', undefined, { numeric: true, sensitivity: 'base' }) * dir;
                });
                visible.forEach(r => tbody.appendChild(r));
            }

            const noRes = document.getElementById('desktop-no-results-row');
            if (noRes) { tbody.appendChild(noRes); noRes.classList.toggle('hidden', !(visible.length === 0 && rows.length > 0)); }
        }

        applySupportMobileView(sets, term);
        updateSupIcons();
        updateStatTiles();
        const tc = document.querySelector('.table-container');
        if (tc) tc.scrollTop = 0;
    }

    // Export Excel: yang diekspor = baris desktop yang sedang terlihat. Filter
    // kolom, tile, dan search semuanya sudah menyembunyikan baris lewat supMatches.
    function supExportExcel(btn) {
        const rows = Array.from(document.querySelectorAll('#desktop-support-table-body tr.support-row'));

        const ids = rows
            .filter(r => r.style.display !== 'none')
            .map(r => r.dataset.id)
            .filter(Boolean);

        if (!ids.length) {
            if (typeof showToast === 'function') showToast('No support items match the current filter - nothing to export.', 'warning');
            return;
        }

        // Pilih field/template dulu; baris yang terlihat tetap jadi isi export.
        ExportPicker.open({
            type: 'delivery_support',
            title: 'Export Delivery Support',
            onConfirm: (cols) => {
                const url = new URL('{{ route('delivery.support.export') }}', window.location.origin);
                // Semua baris terpilih → biarkan server mengekspor semuanya (hindari URL panjang).
                if (ids.length < rows.length) url.searchParams.set('ids', ids.join(','));
                ExportPicker.appendTo(url.searchParams, cols);

                btn.disabled = true;
                window.location.href = url.toString();
                setTimeout(() => { btn.disabled = false; }, 3000);
            },
        });
    }

    function applySupportMobileView(sets, term) {
        const cards = document.querySelectorAll('.support-card');
        if (!cards.length) return;
        let visible = 0;
        cards.forEach(card => {
            const ok = supMatches(card, sets, term);
            card.style.display = ok ? '' : 'none';
            if (ok) visible++;
        });
        const noRes = document.getElementById('mobile-no-results');
        if (noRes) noRes.classList.toggle('hidden', !(visible === 0 && cards.length > 0));
    }

    function updateSupIcons() {
        SUP_SORT_KEYS.forEach(k => {
            const el = document.getElementById('sup-sort-' + k);
            if (!el) return;
            if (supState.sortKey === k) { el.textContent = supState.sortDir === 'asc' ? '↑' : '↓'; el.classList.add('active'); }
            else { el.textContent = '⇅'; el.classList.remove('active'); }
        });
        ['client', 'name', 'type', 'io', 'bucket', 'timeline', 'method'].forEach(k => {
            const fn = document.getElementById('sup-funnel-' + k);
            if (fn) fn.classList.toggle('active', supFilterActive(supState.filters[k]));
        });
    }

    function supSort(key, dir) { supState.sortKey = key; supState.sortDir = dir; applySupportView(); closeAllSupPanels(); }
    function supSetFilter(key, value) { supState.filters[key] = (value || '').toLowerCase().trim(); applySupportView(); }
    // ── Filter checklist ─────────────────────────────────────────────────────
    // Draft = kondisi checkbox di panel; baru berlaku setelah Apply.
    function supCheckRoot(key) {
        return document.querySelector('#sup-panel-' + key + ' .sup-check');
    }
    // Pasang checkbox sesuai state filter (kosong = semua tercentang) dan
    // kosongkan kotak pencarian opsi.
    function supCheckSync(key) {
        const root = supCheckRoot(key);
        if (!root) return;
        const f = supState.filters[key];
        const selected = Array.isArray(f) && f.length ? new Set(f) : null;
        root.querySelectorAll('.sup-check-opt').forEach(c => { c.checked = selected ? selected.has(c.value) : true; });
        const search = root.querySelector('.sup-check-search');
        if (search) search.value = '';
        root.querySelectorAll('.sup-check-item').forEach(i => i.classList.remove('hidden'));
        supCheckDraft(key);
    }
    // Perbarui status "(Select All)" dan tombol Apply dari checkbox yang terlihat.
    function supCheckDraft(key) {
        const root = supCheckRoot(key);
        if (!root) return;
        const opts = Array.from(root.querySelectorAll('.sup-check-opt'));
        const shown = opts.filter(c => !c.closest('.sup-check-item').classList.contains('hidden'));
        const checkedShown = shown.filter(c => c.checked).length;
        const all = root.querySelector('.sup-check-all');
        if (all) {
            all.checked = shown.length > 0 && checkedShown === shown.length;
            all.indeterminate = checkedShown > 0 && checkedShown < shown.length;
        }
        // Saat pencarian aktif, hanya opsi yang terlihat yang dihitung (seperti Excel).
        const searching = !!(root.querySelector('.sup-check-search')?.value || '').trim();
        const apply = root.querySelector('.sup-apply-btn');
        if (apply) apply.disabled = !(searching ? shown : opts).some(c => c.checked);
    }
    function supCheckAll(key, checked) {
        const root = supCheckRoot(key);
        if (!root) return;
        root.querySelectorAll('.sup-check-item:not(.hidden) .sup-check-opt').forEach(c => { c.checked = checked; });
        supCheckDraft(key);
    }
    function supCheckSearch(key, term) {
        const root = supCheckRoot(key);
        if (!root) return;
        const q = (term || '').toLowerCase().trim();
        root.querySelectorAll('.sup-check-item[data-label]').forEach(i => {
            i.classList.toggle('hidden', q !== '' && !i.dataset.label.includes(q));
        });
        supCheckDraft(key);
        // Tinggi panel berubah mengikuti hasil pencarian: posisikan ulang.
        supSchedulePlace();
    }
    function supCheckApply(key) {
        const root = supCheckRoot(key);
        if (!root) return;
        const opts = Array.from(root.querySelectorAll('.sup-check-opt'));
        // Saat pencarian aktif, hanya opsi yang terlihat dan tercentang yang dipilih.
        const searching = !!(root.querySelector('.sup-check-search')?.value || '').trim();
        const pool = searching ? opts.filter(c => !c.closest('.sup-check-item').classList.contains('hidden')) : opts;
        const picked = pool.filter(c => c.checked).map(c => c.value);
        if (!picked.length) return;
        // Semua opsi tercentang = tidak ada filter.
        supState.filters[key] = picked.length === opts.length ? [] : picked;
        applySupportView();
        closeAllSupPanels();
    }
    function supClearFilter(key) {
        if (SUP_CHECK_FILTERS.includes(key)) {
            supState.filters[key] = [];
            supCheckSync(key);
            applySupportView();
            return;
        }
        supState.filters[key] = '';
        const panel = document.getElementById('sup-panel-' + key);
        if (panel) panel.querySelectorAll('input, select').forEach(el => {
            el.value = '';
            // select-enhance.js merender label tombolnya dari event 'change';
            // tanpa dispatch ini label tetap memperlihatkan pilihan lama.
            if (el.tagName === 'SELECT') el.dispatchEvent(new Event('change', { bubbles: false }));
        });
        applySupportView();
    }

    // Fixed-position popovers so panels are never clipped by the scroll container.
    let supOpenPanel = null; // {panel, btn} milik panel filter yang sedang terbuka
    function closeAllSupPanels() {
        supOpenPanel = null;
        document.querySelectorAll('.sup-panel').forEach(p => p.classList.add('hidden'));
    }
    // Posisikan panel tepat di bawah judul kolomnya. Dipanggil saat dibuka dan setiap kali halaman, tabel,
    // atau jendela di-scroll/diubah ukurannya, supaya panel ikut bergerak bersama
    // judul kolom. Bila judul kolom sudah keluar dari layar atau dari area tabel,
    // panel ditutup.
    function supPlacePanel() {
        if (!supOpenPanel) return;
        const { panel, btn } = supOpenPanel;
        const r   = btn.getBoundingClientRect();
        const box = (document.querySelector('.table-container') || document.body).getBoundingClientRect();
        if (r.bottom < 0 || r.top > window.innerHeight || r.right <= box.left || r.left >= box.right) {
            closeAllSupPanels();
            return;
        }
        // Panel selalu menempel di bawah judul kolomnya. Bila ruang di bawah
        // sempit, tinggi panel dibatasi sebesar sisa layar dan daftar centang
        // yang menyusut dan bisa di-scroll sendiri (Apply dan Clear tetap
        // terlihat), bukan panel yang dipindah ke tempat lain.
        const margin = 8;
        const w = panel.offsetWidth || 250;
        const top = r.bottom + 4;
        panel.style.maxHeight = Math.max(200, window.innerHeight - top - margin) + 'px';
        panel.style.top  = top + 'px';
        panel.style.left = Math.max(margin, Math.min(r.left, window.innerWidth - w - margin)) + 'px';
    }
    let supPlaceFrame = 0;
    function supSchedulePlace(e) {
        if (!supOpenPanel || supPlaceFrame) return;
        // Scroll di dalam daftar centang tidak menggeser panel.
        if (e && e.target instanceof Element && e.target.closest('.sup-panel')) return;
        supPlaceFrame = requestAnimationFrame(() => { supPlaceFrame = 0; supPlacePanel(); });
    }
    window.addEventListener('scroll', supSchedulePlace, true);
    window.addEventListener('resize', supSchedulePlace);
    function toggleSupPanel(id, btn) {
        const panel = document.getElementById(id);
        if (!panel) return;
        const isOpen = !panel.classList.contains('hidden');
        closeAllSupPanels();
        if (isOpen) return;
        // Buang pilihan yang belum di-Apply: panel selalu mulai dari filter aktif.
        const checkKey = id.replace('sup-panel-', '');
        if (SUP_CHECK_FILTERS.includes(checkKey)) supCheckSync(checkKey);
        panel.style.position = 'fixed';
        panel.style.zIndex = 9999;
        panel.classList.remove('hidden');
        supOpenPanel = { panel, btn };
        supPlacePanel();
    }
    document.addEventListener('click', function (e) {
        // .se-panel / .se-wrap: dropdown hasil select-enhance.js. Panelnya di-detach
        // ke <body> (mode fixed) sehingga bukan lagi turunan .sup-panel - tanpa
        // guard ini, klik di dalamnya menutup panel filter.
        if (e.target.closest('.sup-th-btn') || e.target.closest('.sup-panel')
            || e.target.closest('.se-panel') || e.target.closest('.se-wrap')) return;
        closeAllSupPanels();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAllSupPanels(); });

    // ── Summary tiles ────────────────────────────────────────────────────────
    function updateStatTiles() {
        document.querySelectorAll('.stat-tile').forEach(tile => {
            const key = tile.dataset.statKey;
            const val = tile.dataset.statValue || '';
            const active = key === '__all__'
                ? Object.values(supState.filters).every(v => !supFilterActive(v))
                : supFilterIs(key, val);
            tile.classList.toggle('is-active', !!active);
        });
    }

    function supStatTileClick(tile) {
        const key = tile.dataset.statKey;
        const val = tile.dataset.statValue || '';
        if (key === '__all__') {
            Object.keys(supState.filters).forEach(k => supClearFilter(k));
            applySupportView();
            return;
        }
        // Klik ulang tile yang sedang aktif = lepas filter-nya.
        const isCheck = SUP_CHECK_FILTERS.includes(key);
        const on = supFilterIs(key, val);
        supState.filters[key] = isCheck ? (on ? [] : [val]) : (on ? '' : val);
        // Samakan checklist di panel header supaya angka tile dan kontrol kolom
        // tidak menampilkan dua kebenaran berbeda.
        if (isCheck) supCheckSync(key);
        applySupportView();
    }

    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('support-search');
        if (searchInput) {
            searchInput.addEventListener('input', applySupportView);
            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') { this.value = ''; applySupportView(); }
            });
        }

        document.querySelectorAll('.stat-tile').forEach(tile => {
            tile.addEventListener('click', () => supStatTileClick(tile));
        });
        updateStatTiles();
    });
</script>
@endsection
