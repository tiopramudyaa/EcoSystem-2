@extends('dashboard')
@section('title', 'Project Delivery')
@section('page-title', 'Project Delivery')
@section('page-subtitle', 'Manage all delivery projects')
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
</style>
@endpush

@section('content')
    {{-- Sub Navigation Tabs --}}
    <div class="mb-6 bg-white rounded-lg shadow-sm border border-gray-200">
        <nav class="flex space-x-1 p-1" aria-label="Tabs">
            <a href="{{ route('projects.index') }}"
               class="flex-1 sm:flex-none px-4 py-2.5 text-sm font-medium text-center rounded-lg transition-all
                      {{ Request::routeIs('projects.index') ? 'primary-gradient text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100' }}">
                <i class="fas fa-project-diagram mr-2"></i>
                <span>Project</span>
            </a>
            <a href="{{ route('issues.index') }}"
               class="flex-1 sm:flex-none px-4 py-2.5 text-sm font-medium text-center rounded-lg transition-all
                      {{ Request::routeIs('issues.*') ? 'primary-gradient text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100' }}">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span>Issues</span>
            </a>
            <a href="{{ route('planning.index') }}"
               class="flex-1 sm:flex-none px-4 py-2.5 text-sm font-medium text-center rounded-lg transition-all
                      {{ Request::routeIs('planning.*') ? 'primary-gradient text-white shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-gray-100' }}">
                <i class="fas fa-tasks mr-2"></i>
                <span>Planning</span>
            </a>
        </nav>
    </div>

    {{-- Flash success/error toast sudah ditampilkan layout dashboard.blade.php.
         Jangan diulang di sini: toast jadi dobel. --}}
    {{-- ── Summary ──────────────────────────────────────────────────────────────
         Dihitung dari koleksi $projects yang memang sudah dimuat penuh untuk
         tabel, jadi tidak ada query tambahan. Setiap tile mengklik filter yang
         sama dengan filter header kolom (projSetFilter), supaya angka dan isi
         tabel tidak pernah bercerita beda. --}}
    @php
        $today     = \Illuminate\Support\Carbon::today();
        $soonLimit = $today->copy()->addDays(30);

        $statTotal      = $projects->count();
        $statOpen       = $projects->where('category', 'Open')->count();
        $statInProcess  = $projects->where('category', 'In Process')->count();
        $statClosed     = $projects->where('category', 'Closed')->count();
        $statOnTrack    = $projects->where('status', 'On Track')->count();
        $statAtRisk     = $projects->where('status', 'At Risk')->count();
        $statAtCritical = $projects->where('status', 'At Critical')->count();
        $statCustomers  = $projects->map(fn($p) => $p->client->basicData->name_1 ?? null)->filter()->unique()->count();

        // Deadline kontrak - hanya untuk project yang belum Closed.
        $statEndingSoon = $projects->filter(fn($p) => ($p->category ?? '') !== 'Closed' && $p->contract_end_date
                            && $p->contract_end_date->gte($today) && $p->contract_end_date->lte($soonLimit))->count();
        $statOverdue    = $projects->filter(fn($p) => ($p->category ?? '') !== 'Closed' && $p->contract_end_date
                            && $p->contract_end_date->lt($today))->count();

        $statPct = fn($n) => $statTotal > 0 ? round($n / $statTotal * 100) : 0;

        // Dipakai baris tabel & card mobile sebagai data-deadline, supaya tile
        // "Ending <= 30 days" bisa memakai mesin filter generik yang sama.
        $projectDeadlineFlag = function ($p) use ($today, $soonLimit) {
            if (($p->category ?? '') === 'Closed' || !$p->contract_end_date) return '';
            if ($p->contract_end_date->lt($today)) return 'overdue';
            return $p->contract_end_date->lte($soonLimit) ? 'soon' : '';
        };
    @endphp
    <div class="mb-6">
        <div class="flex items-baseline justify-between mb-3">
            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Summary</h3>
            <span class="text-xs text-gray-400 hidden sm:inline">Click a card to filter the list</span>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            {{-- Total --}}
            <button type="button" class="stat-tile" data-stat-key="__all__" data-stat-value=""
                    title="Show all projects">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-gray-100 text-gray-600"><i class="fas fa-project-diagram"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statTotal }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Total Projects</p>
                <p class="text-xs text-gray-400">{{ $statCustomers }} customers</p>
            </button>
            {{-- Category: Open --}}
            <button type="button" class="stat-tile" data-stat-key="category" data-stat-value="open">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-yellow-100 text-yellow-700"><i class="fas fa-folder-open"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statOpen }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Open</p>
                <p class="text-xs text-gray-400">{{ $statPct($statOpen) }}% of total</p>
            </button>
            {{-- Category: In Process --}}
            <button type="button" class="stat-tile" data-stat-key="category" data-stat-value="in process">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-blue-100 text-blue-700"><i class="fas fa-spinner"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statInProcess }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">In Process</p>
                <p class="text-xs text-gray-400">{{ $statPct($statInProcess) }}% of total</p>
            </button>
            {{-- Category: Closed --}}
            <button type="button" class="stat-tile" data-stat-key="category" data-stat-value="closed">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-green-100 text-green-700"><i class="fas fa-check-circle"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statClosed }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Closed</p>
                <p class="text-xs text-gray-400">{{ $statTotal - $statClosed }} still active</p>
            </button>
            {{-- Status (SPI): On Track --}}
            <button type="button" class="stat-tile" data-stat-key="status" data-stat-value="on track">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-green-100 text-green-700"><i class="fas fa-thumbs-up"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statOnTrack }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">On Track</p>
                <p class="text-xs text-gray-400">{{ $statPct($statOnTrack) }}% of total</p>
            </button>
            {{-- Status (SPI): At Risk --}}
            <button type="button" class="stat-tile" data-stat-key="status" data-stat-value="at risk">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-yellow-100 text-yellow-700"><i class="fas fa-exclamation-triangle"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statAtRisk }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">At Risk</p>
                <p class="text-xs text-gray-400">{{ $statPct($statAtRisk) }}% of total</p>
            </button>
            {{-- Status (SPI): At Critical --}}
            <button type="button" class="stat-tile" data-stat-key="status" data-stat-value="at critical">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-red-100 text-red-700"><i class="fas fa-fire"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statAtCritical }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">At Critical</p>
                <p class="text-xs text-gray-400">{{ $statPct($statAtCritical) }}% of total</p>
            </button>
            {{-- Deadline kontrak --}}
            <button type="button" class="stat-tile" data-stat-key="deadline" data-stat-value="soon"
                    title="Contract ends within 30 days (excluding Closed)">
                <div class="flex items-center justify-between">
                    <span class="stat-icon bg-orange-100 text-orange-700"><i class="fas fa-hourglass-half"></i></span>
                    <span class="text-2xl font-bold text-gray-900">{{ $statEndingSoon }}</span>
                </div>
                <p class="mt-2 text-sm font-medium text-gray-700">Ending &le; 30 days</p>
                <p class="text-xs {{ $statOverdue > 0 ? 'text-red-600 font-medium' : 'text-gray-400' }}">
                    {{ $statOverdue }} past contract end
                </p>
            </button>
        </div>
    </div>

    <div class="bg-white shadow-sm rounded-lg overflow-hidden">
        {{-- Card Header --}}
        <div class="px-4 sm:px-6 py-4 bg-gray-50 border-b border-gray-200">
            <div class="flex justify-between items-center flex-wrap gap-4">
                <h3 class="text-lg font-medium text-gray-900">
                    All Delivery Projects
                </h3>
                <div class="flex items-center gap-2">
                {{-- Menu export: daftar project (ikut filter tabel) atau TOP
                     ber-Invoice No dari seluruh project (global). --}}
                <div class="relative" id="projExportMenuWrap">
                    <button type="button" id="projExportBtn" onclick="toggleProjExportMenu()"
                            class="inline-flex items-center gap-2 border border-gray-300 bg-white text-gray-700 font-semibold py-2 px-4 rounded-lg hover:bg-gray-50 transition duration-300 text-sm sm:text-base disabled:opacity-60 disabled:cursor-not-allowed">
                        <i class="fas fa-file-excel text-green-600"></i>
                        <span class="hidden sm:inline">Export Excel</span>
                        <span class="sm:hidden">Export</span>
                        <i class="fas fa-chevron-down text-[10px] text-gray-400"></i>
                    </button>
                    <div id="projExportMenu"
                         class="hidden absolute right-0 mt-2 w-72 bg-white border border-gray-200 rounded-lg shadow-lg z-30 py-1">
                        {{-- Export mengikuti filter/sort yang sedang aktif di tabel:
                             id baris yang terlihat dikirim sebagai query `ids`. --}}
                        <button type="button" onclick="projExportExcel(document.getElementById('projExportBtn'))"
                                class="w-full text-left px-4 py-2.5 hover:bg-gray-50 transition">
                            <span class="block text-sm font-semibold text-gray-800">Project List</span>
                            <span class="block text-xs text-gray-500">Projects currently shown in the table (follows filters)</span>
                        </button>
                        @if($can('delivery-project.delivery-info.view'))
                        <a href="{{ route('projects.exportRevenue') }}" onclick="closeProjExportMenu()"
                           class="block px-4 py-2.5 hover:bg-gray-50 transition border-t border-gray-100">
                            <span class="block text-sm font-semibold text-gray-800">Project Revenue</span>
                            <span class="block text-xs text-gray-500">All delivery projects - revenue, cost, gross profit &amp; billing status</span>
                        </a>
                        <a href="{{ route('projects.paymentTerms.exportInvoiced') }}" onclick="closeProjExportMenu()"
                           class="block px-4 py-2.5 hover:bg-gray-50 transition border-t border-gray-100">
                            <span class="block text-sm font-semibold text-gray-800">Invoiced Terms of Payment</span>
                            <span class="block text-xs text-gray-500">All delivery projects - every payment term that has an Invoice No</span>
                        </a>
                        @endif
                    </div>
                </div>
                @if($can('delivery-project.add-new'))
                <button type="button" onclick="openProjectImportModal()"
                        class="inline-flex items-center gap-2 border border-gray-300 bg-white text-gray-700 font-semibold py-2 px-4 rounded-lg hover:bg-gray-50 transition duration-300 text-sm sm:text-base">
                    <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span class="hidden sm:inline">Import Excel</span>
                    <span class="sm:hidden">Import</span>
                </button>
                <a href="{{ route('projects.create') }}"
                   class="primary-gradient text-white font-bold py-2 px-4 rounded-lg hover:opacity-90 transition duration-300 text-sm sm:text-base">
                    <span class="hidden sm:inline">Add New</span>
                    <span class="sm:hidden">+ Add</span>
                </a>
                @endif
                </div>
            </div>
        </div>
        {{-- Distinct option lists for the per-column header filters (desktop) --}}
        @php
            $typeOptions     = $projects->pluck('project_type')->filter()->unique()->sort()->values();
            $aeOptions       = $projects->pluck('ae_name')->filter()->unique()->sort()->values();
            $ownerOptions    = $projects->pluck('project_owner')->filter()->unique()->sort()->values();
            $customerOptions = $projects->map(fn($p) => $p->client->basicData->name_1 ?? null)->filter()->unique()->sort()->values();
            $pmOptions       = collect($projectManagers)->flatten()->filter()->unique(fn($n) => mb_strtolower($n))->sort()->values();
            // Opsi Method / Category / Status diambil dari data (bukan daftar tetap)
            // supaya nilai yang ada di tabel selalu bisa dipilih di filter.
            $distinct        = fn($col) => $projects->pluck($col)->filter(fn($v) => filled($v))->unique(fn($v) => mb_strtolower($v))->sort()->values();
            $methodOptions   = $distinct('delivery_method');
            $categoryOptions = $distinct('category');
            $statusOptions   = $distinct('status');
            // Ada baris kosong di kolom itu? Kalau ya, checklist menampilkan "(Blanks)".
            $hasBlank        = fn($col) => $projects->contains(fn($p) => blank($p->{$col}));
            $blankCustomer   = $projects->contains(fn($p) => blank($p->client->basicData->name_1 ?? null));
            $blankPm         = $projects->contains(fn($p) => empty($projectManagers[$p->id] ?? []));
            // Nilai pencocokan di checkbox harus sama dengan atribut data-* pada baris.
            $lowerAscii      = fn($v) => strtolower($v);
            $lowerMb         = fn($v) => mb_strtolower($v);

            // Kolom teks, tanggal, dan progress: pilihannya adalah nilai yang tampil di sel.
            $ioOptions       = $distinct('io_number');
            $nameOptions     = $distinct('name');
            $dateText        = fn($d) => optional($d)->format('d M Y') ?? '';
            $lastUpdateOptions = $projects->sortByDesc(fn($p) => optional($p->last_update_date)->timestamp ?? 0)
                ->map(fn($p) => $dateText($p->last_update_date))->filter()->unique()->values();
            $contractText    = fn($p) => ($p->contract_start_date || $p->contract_end_date)
                ? ($dateText($p->contract_start_date) ?: '-') . ' to ' . ($dateText($p->contract_end_date) ?: '-')
                : '';
            $contractOptions = $projects->sortBy(fn($p) => optional($p->contract_start_date)->timestamp ?? 0)
                ->map($contractText)->filter()->unique()->values();
            $pctOptions      = $projects->map(fn($p) => (float) ($progress[$p->id] ?? 0))->unique()->sort()->values()
                ->map(fn($v) => $v . '%');
            $pctValue        = fn($v) => rtrim($v, '%');

            // Helper per project untuk kolom baru (dipakai tabel desktop & card mobile).
            $projPmNames  = fn($p) => $projectManagers[$p->id] ?? [];
            // data-pm: nama PM dipisah "|" supaya filter bisa mencocokkan salah satu
            // PM secara utuh (project bisa punya lebih dari satu PM).
            $projPmData   = fn($p) => mb_strtolower(implode('|', $projPmNames($p)));
            $projProgress = fn($p) => (float) ($progress[$p->id] ?? 0);
            $projContract = function ($p) {
                $start = optional($p->contract_start_date)->format('d M Y') ?? '-';
                $end   = optional($p->contract_end_date)->format('d M Y') ?? '-';
                return [$start, $end];
            };
        @endphp
        {{-- Mobile-only search. On desktop, filtering & sorting live in the table
             header (like the Support Tickets list). --}}
        <div class="p-4 lg:hidden">
            <input type="search" id="project-search"
                placeholder="Search by IO, customer, type, project name, AE, owner, PM, or method..."
                class="block w-full border border-gray-300 rounded-lg shadow-sm primary-focus transition text-sm px-4 py-2.5">
        </div>
        {{-- MOBILE VIEW: Card Layout --}}
        <div class="block lg:hidden px-4 pb-4">
            <div id="mobile-project-list" class="space-y-4">
                @forelse($projects as $project)
                    @php $deadlineFlag = $projectDeadlineFlag($project); @endphp
                    <div class="project-card bg-white border border-gray-200 rounded-lg shadow-sm hover:shadow-md transition-shadow cursor-pointer"
                         onclick="window.location.href='{{ route('projects.show', $project->id) }}'"
                         data-type="{{ strtolower($project->project_type ?? '') }}"
                         data-category="{{ strtolower($project->category ?? '') }}"
                         data-status="{{ strtolower($project->status ?? '') }}"
                         data-deadline="{{ $deadlineFlag }}"
                         data-io="{{ strtolower($project->io_number ?? '') }}"
                         data-name="{{ strtolower($project->name ?? '') }}"
                         data-lastupdate="{{ strtolower($dateText($project->last_update_date)) }}"
                         data-contract="{{ strtolower($contractText($project)) }}"
                         data-pct="{{ $projProgress($project) }}"
                         data-ae="{{ strtolower($project->ae_name ?? '') }}"
                         data-owner="{{ strtolower($project->project_owner ?? '') }}"
                         data-pm="{{ $projPmData($project) }}"
                         data-method="{{ strtolower($project->delivery_method ?? '') }}"
                         data-customer="{{ strtolower($project->client->basicData->name_1 ?? '') }}"
                         data-searchable-content="{{ mb_strtolower(($project->io_number ?? '') . ' ' . ($project->client->basicData->name_1 ?? '') . ' ' . $project->project_type . ' ' . $project->name . ' ' . ($project->ae_name ?? '') . ' ' . $project->project_owner . ' ' . implode(' ', $projPmNames($project)) . ' ' . ($project->delivery_method ?? '') . ' ' . $project->status . ' ' . $project->category) }}">
                        {{-- Card Header --}}
                        <div class="bg-gray-50 px-4 py-3 border-b border-gray-200">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h4 class="text-base font-semibold text-gray-900">
                                        {{ $project->client->basicData->name_1 ?? 'N/A' }}
                                    </h4>
                                    <p class="text-sm text-gray-600 mt-1">{{ $project->project_type }}</p>
                                </div>
                            </div>
                        </div>
                        {{-- Card Body --}}
                        <div class="px-4 py-3 space-y-3">
                            {{-- IO Number --}}
                            <div>
                                <p class="text-sm text-gray-500">IO Number:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ $project->io_number ?? 'N/A' }}</p>
                            </div>
                            {{-- Project Name --}}
                            <div>
                                <p class="text-sm text-gray-500">Project Name:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ $project->name }}</p>
                            </div>
                            {{-- Account Executive --}}
                            <div>
                                <p class="text-sm text-gray-500">AE:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ $project->ae_name ?? 'N/A' }}</p>
                            </div>
                            {{-- Contract Start & End Date --}}
                            @php [$cStart, $cEnd] = $projContract($project); @endphp
                            <div>
                                <p class="text-sm text-gray-500">Contract Start &amp; End Date:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ $cStart }} to {{ $cEnd }}</p>
                            </div>
                            {{-- Delivery Owner (dulu "Project Owner") --}}
                            <div>
                                <p class="text-sm text-gray-500">Delivery Owner:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ $project->project_owner ?? 'N/A' }}</p>
                            </div>
                            {{-- Project Manager (Team Members) --}}
                            <div>
                                <p class="text-sm text-gray-500">Project Manager:</p>
                                <p class="text-sm font-medium text-gray-900 mt-1">{{ implode(', ', $projPmNames($project)) ?: '-' }}</p>
                            </div>
                            {{-- Progress & Method --}}
                            @php $pct = $projProgress($project); @endphp
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <p class="text-sm text-gray-500">Progress:</p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <div class="flex-1 bg-gray-200 rounded-full h-1.5 overflow-hidden">
                                            <div class="h-1.5 rounded-full bg-gradient-to-r from-blue-500 to-indigo-600" style="width: {{ min(100, max(0, $pct)) }}%"></div>
                                        </div>
                                        <span class="text-sm font-medium text-gray-900">{{ $pct }}%</span>
                                    </div>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Method:</p>
                                    <p class="text-sm font-medium text-gray-900 mt-1">{{ $project->delivery_method ?: '-' }}</p>
                                </div>
                            </div>
                            {{-- Status Badges --}}
                            <div class="flex flex-wrap gap-2">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                    {{ $project->category === 'Open' ? 'bg-yellow-100 text-yellow-800' :
                                       ($project->category === 'In Process' ? 'bg-blue-100 text-blue-800' : 
                                       ($project->category === 'Closed' ? 'bg-green-100 text-green-800' :'bg-blue-100 text-blue-800')) }}">
                                    {{ $project->category ?? 'N/A' }}
                                </span>
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                    {{ $project->status === 'On Track' ? 'bg-green-100 text-green-800' :
                                       ($project->status === 'At Risk' ? 'bg-yellow-100 text-yellow-800' :
                                       ($project->status === 'At Critical' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800')) }}">
                                    {{ $project->status ?? 'N/A' }}
                                </span>
                            </div>
                            {{-- Last Update --}}
                            <div class="pt-2 border-t border-gray-200">
                                <div class="flex justify-between items-center text-sm">
                                    <span class="text-gray-500">Last Update:</span>
                                    <span class="font-medium text-gray-900">{{ optional($project->last_update_date)->format('d M Y') ?? '-' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-12">
                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <h3 class="mt-2 text-sm font-medium text-gray-900">No project data</h3>
                        <p class="mt-1 text-sm text-gray-500">Start by adding a new project.</p>
                    </div>
                @endforelse
                {{-- No Results Message --}}
                <div id="mobile-no-results" class="hidden text-center py-8">
                    <p class="text-sm text-gray-500">No projects match your search.</p>
                </div>
            </div>
        </div>
        
        {{-- DESKTOP VIEW: Table Layout dengan Fixed Height dan Scroll --}}
        <div class="hidden lg:block px-4 pb-4">
            {{-- Table Container dengan scroll --}}
            <div class="table-container border border-gray-200 rounded-lg" 
                 style="height: 500px; max-height: 500px; overflow-y: scroll; overflow-x: auto;">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50 sticky top-0 z-10">
                        <tr class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            {{-- Last Update: sort + checklist tanggal --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-lastupdate', this)">
                                    <span>Last Update</span>
                                    <span id="proj-sort-updated" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'lastupdate'])
                                </button>
                                <div id="proj-panel-lastupdate" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'updated'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'lastupdate', 'options' => $lastUpdateOptions, 'blanks' => $hasBlank('last_update_date'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- IO Number: sort + checklist --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-io', this)">
                                    <span>IO Number</span>
                                    <span id="proj-sort-io" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'io'])
                                </button>
                                <div id="proj-panel-io" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'io'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'io', 'options' => $ioOptions, 'blanks' => $hasBlank('io_number'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Customer: sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-customer', this)">
                                    <span>Customer</span>
                                    <span id="proj-sort-customer" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'customer'])
                                </button>
                                <div id="proj-panel-customer" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'customer'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'customer', 'options' => $customerOptions, 'blanks' => $blankCustomer, 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Contract Start & End Date: sort by start or end --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-contract', this)">
                                    <span class="whitespace-nowrap">Contract Start &amp; End Date</span>
                                    <span id="proj-sort-contract" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'contract'])
                                </button>
                                <div id="proj-panel-contract" class="proj-panel hidden">
                                    <label class="proj-panel-label">Sort by Start Date</label>
                                    <div class="flex gap-2 mb-2">
                                        <button type="button" onclick="projSort('start','asc')" class="proj-sort-btn">&uarr; Asc</button>
                                        <button type="button" onclick="projSort('start','desc')" class="proj-sort-btn">&darr; Desc</button>
                                    </div>
                                    <label class="proj-panel-label">Sort by End Date</label>
                                    <div class="flex gap-2">
                                        <button type="button" onclick="projSort('end','asc')" class="proj-sort-btn">&uarr; Asc</button>
                                        <button type="button" onclick="projSort('end','desc')" class="proj-sort-btn">&darr; Desc</button>
                                    </div>
                                    <label class="proj-panel-label mt-2">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'contract', 'options' => $contractOptions, 'blanks' => $projects->contains(fn($p) => $contractText($p) === ''), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Project Type: sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-type', this)">
                                    <span>Project Type</span>
                                    <span id="proj-sort-type" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'type'])
                                </button>
                                <div id="proj-panel-type" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'type'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'type', 'options' => $typeOptions, 'blanks' => $hasBlank('project_type'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Project Name: sort + checklist --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-name', this)">
                                    <span>Project Name</span>
                                    <span id="proj-sort-name" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'name'])
                                </button>
                                <div id="proj-panel-name" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'name'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'name', 'options' => $nameOptions, 'blanks' => $hasBlank('name'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- AE: sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-ae', this)">
                                    <span>AE</span>
                                    <span id="proj-sort-ae" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'ae'])
                                </button>
                                <div id="proj-panel-ae" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'ae'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'ae', 'options' => $aeOptions, 'blanks' => $hasBlank('ae_name'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Delivery Owner (dulu berlabel "Project Owner"; isinya tetap
                                 kolom project_owner dari General Information). Key filter
                                 tetap 'owner' supaya filter tersimpan user tidak hilang. --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-owner', this)">
                                    <span>Delivery Owner</span>
                                    <span id="proj-sort-owner" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'owner'])
                                </button>
                                <div id="proj-panel-owner" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'owner'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'owner', 'options' => $ownerOptions, 'blanks' => $hasBlank('project_owner'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Project Manager (dari Team Members): sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-pm', this)">
                                    <span>Project Manager</span>
                                    <span id="proj-sort-pm" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'pm'])
                                </button>
                                <div id="proj-panel-pm" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'pm'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'pm', 'options' => $pmOptions, 'blanks' => $blankPm, 'lower' => $lowerMb])
                                </div>
                            </th>
                            {{-- Progress (Overall Project Progress dari Project Planning): sort + checklist --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-pct', this)">
                                    <span>Progress</span>
                                    <span id="proj-sort-progress" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'pct'])
                                </button>
                                <div id="proj-panel-pct" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'progress'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'pct', 'options' => $pctOptions, 'blanks' => false, 'lower' => $pctValue])
                                </div>
                            </th>
                            {{-- Method (Delivery Method dari General Information): sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-method', this)">
                                    <span>Method</span>
                                    <span id="proj-sort-method" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'method'])
                                </button>
                                <div id="proj-panel-method" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'method'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'method', 'options' => $methodOptions, 'blanks' => $hasBlank('delivery_method'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Category: sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-category', this)">
                                    <span>Category</span>
                                    <span id="proj-sort-category" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'category'])
                                </button>
                                <div id="proj-panel-category" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'category'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'category', 'options' => $categoryOptions, 'blanks' => $hasBlank('category'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                            {{-- Project Status: sort + select filter --}}
                            <th class="proj-th relative bg-gray-50 border-b">
                                <button type="button" class="proj-th-btn" onclick="toggleProjPanel('proj-panel-status', this)">
                                    <span>Project Status</span>
                                    <span id="proj-sort-status" class="proj-sort-icon">⇅</span>
                                    @include('delivery.project.projects.partials.proj-funnel', ['key' => 'status'])
                                </button>
                                <div id="proj-panel-status" class="proj-panel hidden">
                                    @include('delivery.project.projects.partials.proj-sort-btns', ['key' => 'status'])
                                    <label class="proj-panel-label">Filter</label>
                                    @include('delivery.project.projects.partials.proj-checklist', ['key' => 'status', 'options' => $statusOptions, 'blanks' => $hasBlank('status'), 'lower' => $lowerAscii])
                                </div>
                            </th>
                        </tr>
                    </thead>
                        <tbody id="desktop-project-table-body" class="bg-white divide-y divide-gray-200">
                            @forelse($projects as $project)
                                @php $deadlineFlag = $projectDeadlineFlag($project); @endphp
                                <tr class="project-row hover:bg-gray-50 transition-colors cursor-pointer"
                                    onclick="window.location.href='{{ route('projects.show', $project->id) }}'"
                                    data-id="{{ $project->id }}"
                                    data-deadline="{{ $deadlineFlag }}"
                                    data-io="{{ strtolower($project->io_number ?? '') }}"
                                    data-name="{{ strtolower($project->name ?? '') }}"
                                    data-lastupdate="{{ strtolower($dateText($project->last_update_date)) }}"
                                    data-contract="{{ strtolower($contractText($project)) }}"
                                    data-pct="{{ $projProgress($project) }}"
                                    data-type="{{ strtolower($project->project_type ?? '') }}"
                                    data-category="{{ strtolower($project->category ?? '') }}"
                                    data-status="{{ strtolower($project->status ?? '') }}"
                                    data-ae="{{ strtolower($project->ae_name ?? '') }}"
                                    data-owner="{{ strtolower($project->project_owner ?? '') }}"
                                    data-pm="{{ $projPmData($project) }}"
                                    data-method="{{ strtolower($project->delivery_method ?? '') }}"
                                    data-progress="{{ $projProgress($project) }}"
                                    data-start="{{ optional($project->contract_start_date)->timestamp ?? 0 }}"
                                    data-end="{{ optional($project->contract_end_date)->timestamp ?? 0 }}"
                                    data-customer="{{ strtolower($project->client->basicData->name_1 ?? '') }}"
                                    data-updated="{{ optional($project->last_update_date)->timestamp ?? 0 }}"
                                    data-searchable-content="{{ mb_strtolower(($project->io_number ?? '') . ' ' . ($project->client->basicData->name_1 ?? '') . ' ' . $project->project_type . ' ' . $project->name . ' ' . ($project->ae_name ?? '') . ' ' . $project->project_owner . ' ' . implode(' ', $projPmNames($project)) . ' ' . ($project->delivery_method ?? '') . ' ' . $project->status . ' ' . $project->category) }}">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ optional($project->last_update_date)->format('d M Y') ?? '-' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ $project->io_number ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-gray-900">
                                            {{ $project->client->basicData->name_1 ?? 'N/A' }}
                                        </div>
                                    </td>
                                    @php [$cStart, $cEnd] = $projContract($project); @endphp
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <div class="text-gray-700">{{ $cStart }}</div>
                                        <div class="text-xs text-gray-400">to {{ $cEnd }}</div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ $project->project_type }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        <div class="max-w-xs truncate" title="{{ $project->name }}">
                                            {{ $project->name }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ $project->ae_name ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ $project->project_owner ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        @forelse($projPmNames($project) as $pmName)
                                            <div class="whitespace-nowrap">{{ $pmName }}</div>
                                        @empty
                                            <span class="text-gray-400">-</span>
                                        @endforelse
                                    </td>
                                    @php $pct = $projProgress($project); @endphp
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <div class="flex items-center gap-2" title="Overall Project Progress">
                                            <div class="w-16 bg-gray-200 rounded-full h-1.5 overflow-hidden">
                                                <div class="h-1.5 rounded-full bg-gradient-to-r from-blue-500 to-indigo-600" style="width: {{ min(100, max(0, $pct)) }}%"></div>
                                            </div>
                                            <span class="font-medium text-gray-700">{{ $pct }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        {{ $project->delivery_method ?: '-' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                            {{ $project->category === 'Open' ? 'bg-yellow-100 text-yellow-800' :
                                               ($project->category === 'In Process' ? 'bg-blue-100 text-blue-800' :
                                               ($project->category === 'Closed' ? 'bg-green-100 text-green-800' :'bg-blue-100 text-blue-800')) }}">
                                            {{ $project->category ?? 'N/A' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full
                                            {{ $project->status === 'On Track' ? 'bg-green-100 text-green-800' :
                                               ($project->status === 'At Risk' ? 'bg-yellow-100 text-yellow-800' :
                                               ($project->status === 'At Critical' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800')) }}">
                                            {{ $project->status ?? 'N/A' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="13" class="px-6 py-12 text-center">
                                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                        </svg>
                                        <h3 class="mt-2 text-sm font-medium text-gray-900">No project data</h3>
                                        <p class="mt-1 text-sm text-gray-500">Start by adding a new project.</p>
                                    </td>
                                </tr>
                            @endforelse
                            {{-- No Results Row --}}
                            <tr id="desktop-no-results-row" class="hidden">
                                <td colspan="13" class="px-6 py-4 text-center text-sm text-gray-500">
                                    No projects match your search.
                                </td>
                            </tr>
                        </tbody>
                </table>
            </div>
        </div>
    </div>

    @if($can('delivery-project.add-new'))
        @include('delivery.project.projects.partials.import-projects-modal')
    @endif

    <style>
        /* Smooth scroll behavior */
        html {
            scroll-behavior: smooth;
        }

        /* Fixed Table Container Styles untuk Desktop */
        @media (min-width: 1024px) {
            /* Pastikan container table memiliki scrollbar */
            .table-container {
                position: relative;
                max-height: 600px !important;
                height: 600px !important;
                overflow-y: auto !important;
                overflow-x: auto !important;
            }

            /* Sticky header */
            .table-container thead th {
                position: sticky;
                top: 0;
                z-index: 20;
                background-color: #f9fafb;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }

            /* Custom scrollbar untuk table container */
            .table-container::-webkit-scrollbar {
                width: 12px;
                height: 12px;
            }

            .table-container::-webkit-scrollbar-track {
                background: #f3f4f6;
                border-radius: 6px;
            }

            .table-container::-webkit-scrollbar-thumb {
                background: #9ca3af;
                border-radius: 6px;
                border: 2px solid #f3f4f6;
            }

            .table-container::-webkit-scrollbar-thumb:hover {
                background: #6b7280;
            }

            .table-container::-webkit-scrollbar-corner {
                background: #f3f4f6;
            }

            /* Ensure table takes full width */
            .table-container table {
                width: 100%;
                min-width: 100%;
            }

            /* Firefox scrollbar */
            .table-container {
                scrollbar-width: thin;
                scrollbar-color: #9ca3af #f3f4f6;
            }
        }

        /* Card animation on mobile */
        @media (max-width: 1023px) {
            .project-card {
                animation: fadeIn 0.3s ease-in;
            }
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Mobile view specific styles */
        @media (max-width: 1023px) {
            .project-card {
                touch-action: manipulation;
            }
        }

        /* Status badges styling */
        .inline-flex {
            width: fit-content;
        }

        /* Row hover effect */
        .table-container tbody tr:hover {
            background-color: #f9fafb;
        }

        /* Ensure the table container is visible */
        .table-container {
            display: block !important;
            visibility: visible !important;
        }

        /* ── Per-column header sort + filter (ticket-list style) ─────────────── */
        .proj-th { padding: 0; }
        .proj-th-btn { width: 100%; display: flex; align-items: center; gap: 0.375rem; padding: 0.75rem 1.5rem; cursor: pointer; background: transparent; text-align: left; }
        .proj-th-btn:hover { background: #f3f4f6; }
        .proj-sort-icon { color: #d1d5db; font-weight: 400; text-transform: none; letter-spacing: normal; font-size: 0.8rem; }
        .proj-sort-icon.active { color: #ef4444; font-weight: 700; }
        .proj-funnel { width: 0.8rem; height: 0.8rem; color: #d1d5db; margin-left: auto; flex-shrink: 0; }
        .proj-funnel.active { color: #ef4444; }
        .proj-panel { background: #fff; border: 1px solid #f3f4f6; border-radius: 0.75rem; box-shadow: 0 10px 25px rgba(0,0,0,0.15); padding: 0.75rem; min-width: 220px; text-transform: none; letter-spacing: normal; }
        .proj-panel-label { display: block; font-size: 11px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: 0.03em; margin-bottom: 0.25rem; }
        .proj-panel-input { width: 100%; padding: 0.375rem 0.5rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font-size: 0.875rem; font-weight: 400; text-transform: none; color: #374151; background: #fff; }
        .proj-panel-input:focus { outline: none; border-color: #f87171; box-shadow: 0 0 0 3px rgba(254,202,202,0.5); }
        .proj-sort-btn { flex: 1; padding: 0.375rem 0.5rem; font-size: 0.75rem; color: #4b5563; border: 1px solid #e5e7eb; border-radius: 0.375rem; background: #fff; cursor: pointer; }
        .proj-sort-btn:hover { background: #f9fafb; }
        .proj-clear-btn { margin-top: 0.75rem; width: 100%; padding: 0.375rem 0.5rem; font-size: 0.75rem; color: #4b5563; border: 1px solid #e5e7eb; border-radius: 0.375rem; background: #fff; cursor: pointer; }
        .proj-clear-btn:hover { background: #f9fafb; }
        /* Filter checklist (ala Excel) */
        /* Panel = kolom flex: daftar centang menyusut dan scroll sendiri bila layar sempit,
           sedangkan Sort, Search, Apply, dan Clear tetap terlihat. */
        .proj-panel:not(.hidden) { display: flex; flex-direction: column; overflow: hidden; }
        .proj-panel > * { flex-shrink: 0; }
        .proj-panel > .proj-check { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
        .proj-check > :not(.proj-check-list) { flex-shrink: 0; }
        .proj-check > .proj-check-list { flex: 1 1 auto; min-height: 96px; }
        .proj-check-list { margin-top: 0.5rem; max-height: 260px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 0.375rem; padding: 0.25rem 0; }
        .proj-check-item { display: flex; align-items: center; gap: 0.5rem; padding: 0.25rem 0.5rem; font-size: 0.8125rem; font-weight: 400; color: #374151; text-transform: none; letter-spacing: normal; cursor: pointer; }
        .proj-check-item:hover { background: #f9fafb; }
        .proj-check-item.hidden { display: none; }
        .proj-check-item input { accent-color: #ef4444; flex-shrink: 0; }
        .proj-check-item span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .proj-apply-btn { flex: 1; padding: 0.375rem 0.5rem; font-size: 0.75rem; font-weight: 600; color: #fff; border: 1px solid #ef4444; border-radius: 0.375rem; background: #ef4444; cursor: pointer; }
        .proj-apply-btn:hover { background: #dc2626; }
        .proj-apply-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .proj-clear-inline { margin-top: 0; flex: 1; }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('project-search');
            const tableContainer = document.querySelector('.table-container');
            
            // Adjust table container height based on viewport (optional)
            function adjustTableHeight() {
                if (window.innerWidth >= 1024 && tableContainer) {
                    // Calculate available height
                    const windowHeight = window.innerHeight;
                    const containerTop = tableContainer.getBoundingClientRect().top;
                    const footerSpace = 50; // Space for footer/padding
                    const calculatedHeight = windowHeight - containerTop - footerSpace;
                    
                    // Set height between 400px and 700px
                    const finalHeight = Math.min(700, Math.max(400, calculatedHeight));
                    tableContainer.style.height = finalHeight + 'px';
                    tableContainer.style.maxHeight = finalHeight + 'px';
                }
            }

            // Call on load and resize
            adjustTableHeight();
            window.addEventListener('resize', adjustTableHeight);

            // Mobile-only search (filters the cards). Desktop uses the per-column
            // header sort/filter controls (see global functions below).
            if (searchInput) {
                searchInput.addEventListener('input', applyMobileView);
                searchInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') { searchInput.value = ''; applyMobileView(); }
                });
            }
            
            // Prevent double-tap zoom on mobile for buttons
            let lastTouchEnd = 0;
            document.addEventListener('touchend', function(event) {
                const now = Date.now();
                if (now - lastTouchEnd <= 300) {
                    event.preventDefault();
                }
                lastTouchEnd = now;
            }, false);

            // Add scroll to top on double-click header
            const tableHeader = document.querySelector('.table-container thead');
            if (tableHeader) {
                tableHeader.addEventListener('dblclick', function() {
                    if (tableContainer) {
                        tableContainer.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    }
                });
            }

            // Debug: Check if container has correct styles
            if (tableContainer) {
            }
        });

        // ── Desktop header: per-column sort + filter (Support-Tickets style) ──────
        // Operates on the already-rendered rows. Functions are global because the
        // header markup wires them via inline onclick/onchange handlers.
        // Filter "salah satu dari daftar": data-* berisi beberapa nilai dipisah "|"
        // (project bisa punya lebih dari satu Project Manager).
        const PROJ_LIST_FILTERS = ['pm'];
        // Kolom dengan filter checklist: state-nya array nilai yang DIPILIH
        // (kosong / tidak ada = tidak difilter). Kolom lain tetap string.
        const PROJ_CHECK_FILTERS = ['lastupdate', 'io', 'customer', 'contract', 'type', 'name', 'ae', 'owner', 'pm', 'pct', 'method', 'category', 'status'];
        const PROJ_BLANK = '__blank__';
        const projFilterActive = v => Array.isArray(v) ? v.length > 0 : !!v;
        // Cocok dengan satu nilai tertentu saja? (dipakai summary tile)
        const projFilterIs = (key, val) => {
            const f = projState.filters[key];
            return Array.isArray(f) ? (f.length === 1 && f[0] === val) : f === val;
        };
        // Satu baris/card lolos semua filter aktif? sets = {key: Set} untuk kolom checklist.
        function projMatches(data, key, val, sets) {
            const raw = data[key] || '';
            if (sets[key]) {
                if (PROJ_LIST_FILTERS.includes(key)) {
                    if (raw === '') return sets[key].has(PROJ_BLANK);
                    return raw.split('|').some(x => sets[key].has(x));
                }
                return sets[key].has(raw === '' ? PROJ_BLANK : raw);
            }
            if (PROJ_LIST_FILTERS.includes(key)) return raw.split('|').includes(val);
            return raw === val;
        }
        function projBuildSets(f) {
            const sets = {};
            PROJ_CHECK_FILTERS.forEach(k => { if (Array.isArray(f[k]) && f[k].length) sets[k] = new Set(f[k]); });
            return sets;
        }
        // Sort numerik (timestamp / persen); key lain diurutkan sebagai teks.
        const PROJ_NUMERIC_SORT = ['updated', 'start', 'end', 'progress'];
        const PROJ_SORT_KEYS    = ['io', 'customer', 'type', 'name', 'ae', 'owner', 'pm', 'method', 'progress', 'category', 'status', 'updated'];
        const projState = { sortKey: null, sortDir: 'asc', filters: {} };

        // ── Filter tersimpan ─────────────────────────────────────────────────────
        // Filter kolom, summary tile, dan kotak search mobile disimpan di
        // localStorage (per user, per browser) dan dipasang lagi saat halaman ini
        // dibuka kembali; hilang hanya kalau user sendiri yang meng-clear-nya.
        // Sort sengaja tidak ikut disimpan: tidak ada kontrol untuk melepasnya.
        const PROJ_FILTER_KEYS  = [...PROJ_CHECK_FILTERS, 'deadline'];
        const PROJ_FILTER_STORE ='deliveryProjects.index.filters.u{{ auth()->id() }}';
        let projFiltersRestored = false;

        function projSaveFilters() {
            // Jangan menimpa simpanan dengan state kosong sebelum sempat di-restore.
            if (!projFiltersRestored) return;
            const filters = {};
            for (const key in projState.filters) {
                if (projFilterActive(projState.filters[key])) filters[key] = projState.filters[key];
            }
            const input  = document.getElementById('project-search');
            const search = input ? input.value.trim() : '';
            try {
                if (!Object.keys(filters).length && !search) localStorage.removeItem(PROJ_FILTER_STORE);
                else localStorage.setItem(PROJ_FILTER_STORE, JSON.stringify({ filters, search }));
            } catch (e) { /* storage diblokir / penuh → filter tetap jalan, hanya tidak tersimpan */ }
        }

        function projRestoreFilters() {
            let saved = null;
            try { saved = JSON.parse(localStorage.getItem(PROJ_FILTER_STORE) || 'null'); } catch (e) { saved = null; }

            const filters = (saved && typeof saved.filters === 'object' && saved.filters) || {};
            for (const key in filters) {
                if (!PROJ_FILTER_KEYS.includes(key)) continue;

                if (PROJ_CHECK_FILTERS.includes(key)) {
                    // Simpanan lama berupa satu string; yang baru berupa array.
                    const wanted = (Array.isArray(filters[key]) ? filters[key] : [filters[key]])
                        .map(v => String(v || '')).filter(Boolean);
                    const panel  = document.getElementById('proj-panel-' + key);
                    const known  = panel ? Array.from(panel.querySelectorAll('.proj-check-opt')).map(c => c.value) : [];
                    // Nilai yang sudah tidak ada di data dibuang. Kalau semuanya
                    // hilang, atau yang tersisa = semua opsi, filter tidak dipasang.
                    const valid = wanted.filter(v => known.includes(v));
                    if (!valid.length || valid.length === known.length) continue;
                    projState.filters[key] = valid;
                    projCheckSync(key);
                    continue;
                }

                const val = String(filters[key] || '');
                if (!val) continue;
                const panel   = document.getElementById('proj-panel-' + key);
                const control = panel ? panel.querySelector('select, input[type="text"]') : null;

                if (control && control.tagName === 'SELECT') {
                    if (!Array.from(control.options).some(o => o.value === val)) continue;
                    projState.filters[key] = val;
                    control.value = val;
                    control.dispatchEvent(new Event('change', { bubbles: false }));
                } else {
                    // Input teks, atau filter tanpa panel (tile "Ending <= 30 days").
                    projState.filters[key] = val;
                    if (control) control.value = val;
                }
            }

            const input = document.getElementById('project-search');
            if (input && saved && typeof saved.search === 'string') input.value = saved.search;

            projFiltersRestored = true;
            applyProjectView();
        }

        function applyProjectView() {
            const tbody = document.getElementById('desktop-project-table-body');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr.project-row'));
            const f = projState.filters;
            const visible = [];
            const sets = projBuildSets(f);

            rows.forEach(row => {
                let ok = true;
                for (const key in f) {
                    const val = f[key];
                    if (!projFilterActive(val)) continue;
                    if (!projMatches(row.dataset, key, val, sets)) { ok = false; break; }
                }
                row.style.display = ok ? '' : 'none';
                if (ok) visible.push(row);
            });

            if (projState.sortKey) {
                const k = projState.sortKey;
                const dir = projState.sortDir === 'desc' ? -1 : 1;
                visible.sort((a, b) => {
                    if (PROJ_NUMERIC_SORT.includes(k)) return ((Number(a.dataset[k]) || 0) - (Number(b.dataset[k]) || 0)) * dir;
                    return (a.dataset[k] || '').localeCompare(b.dataset[k] || '', undefined, { numeric: true, sensitivity: 'base' }) * dir;
                });
                visible.forEach(r => tbody.appendChild(r));
            }

            const noRes = document.getElementById('desktop-no-results-row');
            if (noRes) { tbody.appendChild(noRes); noRes.classList.toggle('hidden', !(visible.length === 0 && rows.length > 0)); }

            updateProjIcons();
            updateStatTiles();
            applyMobileView();
            const tc = document.querySelector('.table-container');
            if (tc) tc.scrollTop = 0;
        }

        // Card mobile memakai state filter yang sama + kotak search mobile, supaya
        // klik summary tile ikut berlaku di layar kecil.
        function applyMobileView() {
            const cards = document.querySelectorAll('.project-card');
            if (!cards.length) return;
            const input = document.getElementById('project-search');
            const term  = input ? input.value.toLowerCase().trim() : '';
            const f = projState.filters;
            let visible = 0;
            const sets = projBuildSets(f);

            cards.forEach(card => {
                let ok = (card.dataset.searchableContent || '').includes(term);
                if (ok) {
                    for (const key in f) {
                        const val = f[key];
                        // Card mobile tidak membawa semua data-* milik baris desktop
                        // (mis. io/name/owner) - filter untuk key yang tidak ada
                        // diabaikan, bukan dianggap tidak cocok.
                        if (!projFilterActive(val) || !(key in card.dataset)) continue;
                        if (!projMatches(card.dataset, key, val, sets)) { ok = false; break; }
                    }
                }
                card.style.display = ok ? '' : 'none';
                if (ok) visible++;
            });

            const noRes = document.getElementById('mobile-no-results');
            if (noRes) noRes.classList.toggle('hidden', !(visible === 0 && cards.length > 0));
            // Dijalankan untuk setiap perubahan filter (lewat applyProjectView)
            // maupun search mobile → satu titik simpan untuk keduanya.
            projSaveFilters();
        }

        // ── Summary tiles ────────────────────────────────────────────────────────
        function updateStatTiles() {
            document.querySelectorAll('.stat-tile').forEach(tile => {
                const key = tile.dataset.statKey;
                const val = tile.dataset.statValue || '';
                const active = key === '__all__'
                    ? Object.values(projState.filters).every(v => !projFilterActive(v))
                    : projFilterIs(key, val);
                tile.classList.toggle('is-active', !!active);
            });
        }

        function projStatTileClick(tile) {
            const key = tile.dataset.statKey;
            const val = tile.dataset.statValue || '';
            if (key === '__all__') {
                Object.keys(projState.filters).forEach(k => projClearFilter(k));
                applyProjectView();
                return;
            }
            // Klik ulang tile yang sedang aktif = lepas filter-nya.
            const isCheck = PROJ_CHECK_FILTERS.includes(key);
            const on = projFilterIs(key, val);
            projState.filters[key] = isCheck ? (on ? [] : [val]) : (on ? '' : val);
            // Samakan checklist di panel header supaya angka tile dan kontrol kolom
            // tidak menampilkan dua kebenaran berbeda.
            if (isCheck) projCheckSync(key);
            applyProjectView();
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.stat-tile').forEach(tile => {
                tile.addEventListener('click', () => projStatTileClick(tile));
            });
            updateStatTiles();
            projRestoreFilters();
        });

        function updateProjIcons() {
            PROJ_SORT_KEYS.forEach(k => {
                const el = document.getElementById('proj-sort-' + k);
                if (!el) return;
                if (projState.sortKey === k) { el.textContent = projState.sortDir === 'asc' ? '↑' : '↓'; el.classList.add('active'); }
                else { el.textContent = '⇅'; el.classList.remove('active'); }
            });
            // Kolom Contract punya dua sort (start / end) dengan satu ikon.
            const contractIcon = document.getElementById('proj-sort-contract');
            if (contractIcon) {
                const onContract = ['start', 'end'].includes(projState.sortKey);
                contractIcon.textContent = onContract ? (projState.sortDir === 'asc' ? '↑' : '↓') : '⇅';
                contractIcon.classList.toggle('active', onContract);
                contractIcon.title = onContract ? ('Sorted by ' + projState.sortKey + ' date') : '';
            }
            PROJ_CHECK_FILTERS.forEach(k => {
                const fn = document.getElementById('proj-funnel-' + k);
                if (fn) fn.classList.toggle('active', projFilterActive(projState.filters[k]));
            });
        }

        function projSort(key, dir) { projState.sortKey = key; projState.sortDir = dir; applyProjectView(); closeAllProjPanels(); }
        // ── Filter checklist ─────────────────────────────────────────────────────
        // Draft = kondisi checkbox di panel; baru berlaku setelah Apply.
        function projCheckRoot(key) {
            return document.querySelector('#proj-panel-' + key + ' .proj-check');
        }
        // Pasang checkbox sesuai state filter (kosong = semua tercentang) dan
        // kosongkan kotak pencarian opsi.
        function projCheckSync(key) {
            const root = projCheckRoot(key);
            if (!root) return;
            const f = projState.filters[key];
            const selected = Array.isArray(f) && f.length ? new Set(f) : null;
            root.querySelectorAll('.proj-check-opt').forEach(c => { c.checked = selected ? selected.has(c.value) : true; });
            const search = root.querySelector('.proj-check-search');
            if (search) search.value = '';
            root.querySelectorAll('.proj-check-item').forEach(i => i.classList.remove('hidden'));
            projCheckDraft(key);
        }
        // Perbarui status "(Select All)" dan tombol Apply dari checkbox yang terlihat.
        function projCheckDraft(key) {
            const root = projCheckRoot(key);
            if (!root) return;
            const opts = Array.from(root.querySelectorAll('.proj-check-opt'));
            const shown = opts.filter(c => !c.closest('.proj-check-item').classList.contains('hidden'));
            const checkedShown = shown.filter(c => c.checked).length;
            const all = root.querySelector('.proj-check-all');
            if (all) {
                all.checked = shown.length > 0 && checkedShown === shown.length;
                all.indeterminate = checkedShown > 0 && checkedShown < shown.length;
            }
            // Saat pencarian aktif, hanya opsi yang terlihat yang dihitung (seperti Excel).
            const searching = !!(root.querySelector('.proj-check-search')?.value || '').trim();
            const apply = root.querySelector('.proj-apply-btn');
            if (apply) apply.disabled = !(searching ? shown : opts).some(c => c.checked);
        }
        function projCheckAll(key, checked) {
            const root = projCheckRoot(key);
            if (!root) return;
            root.querySelectorAll('.proj-check-item:not(.hidden) .proj-check-opt').forEach(c => { c.checked = checked; });
            projCheckDraft(key);
        }
        function projCheckSearch(key, term) {
            const root = projCheckRoot(key);
            if (!root) return;
            const q = (term || '').toLowerCase().trim();
            root.querySelectorAll('.proj-check-item[data-label]').forEach(i => {
                i.classList.toggle('hidden', q !== '' && !i.dataset.label.includes(q));
            });
            projCheckDraft(key);
            // Tinggi panel berubah mengikuti hasil pencarian: posisikan ulang.
            projSchedulePlace();
        }
        function projCheckApply(key) {
            const root = projCheckRoot(key);
            if (!root) return;
            const opts = Array.from(root.querySelectorAll('.proj-check-opt'));
            // Saat pencarian aktif, hanya opsi yang terlihat dan tercentang yang dipilih.
            const searching = !!(root.querySelector('.proj-check-search')?.value || '').trim();
            const pool = searching ? opts.filter(c => !c.closest('.proj-check-item').classList.contains('hidden')) : opts;
            const picked = pool.filter(c => c.checked).map(c => c.value);
            if (!picked.length) return;
            // Semua opsi tercentang = tidak ada filter.
            projState.filters[key] = picked.length === opts.length ? [] : picked;
            applyProjectView();
            closeAllProjPanels();
        }
        function projClearFilter(key) {
            if (PROJ_CHECK_FILTERS.includes(key)) {
                projState.filters[key] = [];
                projCheckSync(key);
                applyProjectView();
                return;
            }
            projState.filters[key] = '';
            const panel = document.getElementById('proj-panel-' + key);
            if (panel) panel.querySelectorAll('input, select').forEach(el => {
                el.value = '';
                // select-enhance.js merender label tombolnya dari event 'change';
                // tanpa dispatch ini label tetap memperlihatkan pilihan lama.
                if (el.tagName === 'SELECT') el.dispatchEvent(new Event('change', { bubbles: false }));
            });
            applyProjectView();
        }
        // ── Export Excel ─────────────────────────────────────────────────────────
        // Yang diekspor = persis baris yang sedang terlihat; id-nya dikirim lewat
        // query `ids`. Filter kolom sudah menyembunyikan baris desktop, sedangkan
        // kotak search mobile hanya menyaring card - jadi term-nya diterapkan lagi
        // di sini supaya hasil di layar kecil juga ikut menyempit.
        function toggleProjExportMenu() {
            document.getElementById('projExportMenu')?.classList.toggle('hidden');
        }
        function closeProjExportMenu() {
            document.getElementById('projExportMenu')?.classList.add('hidden');
        }
        document.addEventListener('click', function (e) {
            if (!e.target.closest('#projExportMenuWrap')) closeProjExportMenu();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeProjExportMenu();
        });

        function projExportExcel(btn) {
            closeProjExportMenu();
            const rows  = Array.from(document.querySelectorAll('#desktop-project-table-body tr.project-row'));
            const input = document.getElementById('project-search');
            const term  = input ? input.value.toLowerCase().trim() : '';

            const ids = rows
                .filter(r => r.style.display !== 'none' && (!term || (r.dataset.searchableContent || '').includes(term)))
                .map(r => r.dataset.id)
                .filter(Boolean);

            if (!ids.length) {
                if (typeof showToast === 'function') showToast('No projects match the current filter - nothing to export.', 'warning');
                return;
            }

            // Pilih field/template dulu; baris yang terlihat tetap jadi isi export.
            ExportPicker.open({
                type: 'delivery_project',
                title: 'Export Delivery Projects',
                onConfirm: (cols) => {
                    const url = new URL('{{ route('projects.export') }}', window.location.origin);
                    // Kalau semua baris terpilih, biarkan server mengekspor semuanya -
                    // tak perlu mengirim daftar id panjang yang bisa menabrak batas URL.
                    if (ids.length < rows.length) url.searchParams.set('ids', ids.join(','));
                    ExportPicker.appendTo(url.searchParams, cols);

                    btn.disabled = true;
                    window.location.href = url.toString();
                    setTimeout(() => { btn.disabled = false; }, 3000);
                },
            });
        }

        // Fixed-position popovers so panels are never clipped by the scroll container.
        let projOpenPanel = null; // {panel, btn} milik panel filter yang sedang terbuka
        function closeAllProjPanels() {
            projOpenPanel = null;
            document.querySelectorAll('.proj-panel').forEach(p => p.classList.add('hidden'));
        }
        // Posisikan panel tepat di bawah judul kolomnya. Dipanggil saat dibuka dan setiap kali halaman, tabel,
        // atau jendela di-scroll/diubah ukurannya, supaya panel ikut bergerak bersama
        // judul kolom. Bila judul kolom sudah keluar dari layar atau dari area tabel,
        // panel ditutup.
        function projPlacePanel() {
            if (!projOpenPanel) return;
            const { panel, btn } = projOpenPanel;
            const r   = btn.getBoundingClientRect();
            const box = (document.querySelector('.table-container') || document.body).getBoundingClientRect();
            if (r.bottom < 0 || r.top > window.innerHeight || r.right <= box.left || r.left >= box.right) {
                closeAllProjPanels();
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
        let projPlaceFrame = 0;
        function projSchedulePlace(e) {
            if (!projOpenPanel || projPlaceFrame) return;
            // Scroll di dalam daftar centang tidak menggeser panel.
            if (e && e.target instanceof Element && e.target.closest('.proj-panel')) return;
            projPlaceFrame = requestAnimationFrame(() => { projPlaceFrame = 0; projPlacePanel(); });
        }
        window.addEventListener('scroll', projSchedulePlace, true);
        window.addEventListener('resize', projSchedulePlace);
        function toggleProjPanel(id, btn) {
            const panel = document.getElementById(id);
            if (!panel) return;
            const isOpen = !panel.classList.contains('hidden');
            closeAllProjPanels();
            if (isOpen) return;
            // Buang pilihan yang belum di-Apply: panel selalu mulai dari filter aktif.
            const checkKey = id.replace('proj-panel-', '');
            if (PROJ_CHECK_FILTERS.includes(checkKey)) projCheckSync(checkKey);
            panel.style.position = 'fixed';
            panel.style.zIndex = 9999;
            panel.classList.remove('hidden');
            projOpenPanel = { panel, btn };
            projPlacePanel();
        }
        document.addEventListener('click', function (e) {
            // .se-panel / .se-wrap: dropdown hasil select-enhance.js. Panel-nya
            // di-detach ke <body> (mode fixed) sehingga bukan lagi turunan
            // .proj-panel - tanpa guard ini, klik di dalamnya menutup panel filter.
            if (e.target.closest('.proj-th-btn') || e.target.closest('.proj-panel')
                || e.target.closest('.se-panel') || e.target.closest('.se-wrap')) return;
            closeAllProjPanels();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAllProjPanels(); });
    </script>
@endsection