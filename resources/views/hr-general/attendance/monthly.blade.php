@extends('dashboard')

@section('title', 'Attendance - Monthly Recap')
@section('page-title', 'Attendance')
@section('page-subtitle', 'Compact monthly attendance matrix with quick filters and export')

@push('styles')
<style>
    /* Kolom No dan Employee tetap terlihat saat matriks 31 kolom digulir. */
    .recap-sticky { position: sticky; background: #fff; z-index: 2; }
    .recap-sticky-no   { left: 0; width: 3rem; min-width: 3rem; max-width: 3rem; }
    .recap-sticky-name { left: 3rem;  min-width: 15rem; }
    thead .recap-sticky { z-index: 3; background: #f9fafb; }

    .recap-day { min-width: 2.25rem; }
    .recap-scroll { overscroll-behavior-inline: contain; }

    @media (max-width: 639px) {
        .monthly-recap .recap-tabs nav a { padding: .625rem .5rem; white-space: nowrap; }
        .monthly-recap .recap-pagination > div { padding-inline: .5rem; }
        .monthly-recap .recap-pagination nav { justify-content: center; }
        .monthly-recap .recap-pagination nav > span:last-child {
            flex-basis: 100%;
            margin-left: 0;
            text-align: center;
        }
        .recap-sticky-no { display: none; }
        .recap-sticky-name {
            left: 0;
            width: clamp(6.25rem, 32vw, 10rem);
            min-width: clamp(6.25rem, 32vw, 10rem);
            max-width: clamp(6.25rem, 32vw, 10rem);
            overflow-wrap: anywhere;
            box-shadow: 1px 0 #e5e7eb;
        }
    }
</style>
@endpush

@section('content')
@php
    $month = $filters['month'];
@endphp

<div class="monthly-recap min-w-0 space-y-4 sm:space-y-5">

    <div class="recap-tabs">
        @include('hr-general.attendance.components.hub-tabs')
    </div>

    <div class="min-w-0 bg-white rounded-xl p-3 shadow-sm sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5 pb-4 border-b-2 border-gray-100">
            <div>
                <h2 class="text-xl font-bold text-gray-900 sm:text-2xl">Monthly Recap</h2>
                <p class="text-sm text-gray-500 mt-0.5">One row per employee, one column per day.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($can('general.attendance.export'))
                <a href="{{ route('general.attendance.monthly.export', request()->query()) }}"
                   class="inline-flex min-h-11 w-full items-center justify-center gap-2 px-4 py-2 bg-green-700 sm:min-h-0 sm:w-auto text-white text-sm font-semibold rounded-lg hover:bg-green-800 transition-all">
                    <i class="fas fa-download"></i> Download Excel
                </a>
                @endif
            </div>
        </div>

        <form id="listFilters" method="GET" action="{{ route('general.attendance.monthly') }}"
              class="bg-gray-50 border border-gray-200 rounded-lg p-3 sm:p-4">
            <div class="grid grid-cols-1 gap-3 items-end sm:grid-cols-2 xl:grid-cols-12">
                <div class="min-w-0 sm:col-span-2 xl:col-span-5">
                    <label for="recap-search" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Employee Name</label>
                    <input type="search" id="recap-search" name="search" value="{{ $filters['search'] }}" placeholder="Search name or employee code..."
                           class="min-h-11 w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-base sm:min-h-0 sm:text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                </div>
                <div class="min-w-0 xl:col-span-3">
                    <label for="recap-month" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Month</label>
                    <input type="month" id="recap-month" name="month" value="{{ $month->format('Y-m') }}"
                           class="min-h-11 w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-base sm:min-h-0 sm:text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                </div>
                <div class="min-w-0 xl:col-span-2">
                    <label for="recap-branch" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Location</label>
                    <select id="recap-branch" name="branch"
                            class="min-h-11 w-full min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-base sm:min-h-0 sm:text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white">
                        <option value="">All Locations</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $filters['branch'] === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2 sm:col-span-2">
                    <button type="submit" class="min-h-11 flex-1 px-4 py-2 primary-gradient sm:min-h-0 text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Search</button>
                    <a href="{{ route('general.attendance.monthly') }}"
                       class="inline-flex min-h-11 flex-1 items-center justify-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all sm:min-h-0 xl:flex-none">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-2 gap-2 sm:gap-4 xl:grid-cols-4">
        @foreach([
            ['label' => 'Total Employees', 'value' => $stats['employees'],        'hint' => 'shown on this page'],
            ['label' => 'Work Days',       'value' => $stats['work_days'],        'hint' => 'excluding weekends & holidays'],
            ['label' => 'Average Present', 'value' => $stats['average_present'],  'hint' => 'days per employee'],
            ['label' => 'Complete Days',   'value' => $stats['average_complete'], 'hint' => 'with check-out, per employee'],
        ] as $card)
        <div class="min-w-0 bg-white rounded-xl p-3 shadow-sm sm:p-5">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">{{ $card['label'] }}</p>
            <p class="text-2xl font-bold text-gray-900 mt-1 sm:text-3xl">{{ $card['value'] }}</p>
            <p class="text-xs text-gray-400 mt-0.5">{{ $card['hint'] }}</p>
        </div>
        @endforeach
    </div>

    <div class="min-w-0 bg-white rounded-xl p-3 shadow-sm sm:p-6">

        {{-- Navigasi bulan; filter lain dipertahankan lewat query string --}}
        <div class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 mb-4 sm:gap-4">
            <a href="{{ route('general.attendance.monthly', array_merge(request()->query(), ['month' => $month->copy()->subMonth()->format('Y-m')])) }}"
               class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 px-2 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all sm:min-h-0 sm:px-4">
                <i class="fas fa-arrow-left" aria-hidden="true"></i><span class="sr-only sm:not-sr-only">Previous<span class="sr-only"> month</span></span>
            </a>
            <h3 id="recap-period" class="text-center text-base font-bold text-gray-900 uppercase tracking-wide sm:text-lg">{{ $month->translatedFormat('F Y') }}</h3>
            <a href="{{ route('general.attendance.monthly', array_merge(request()->query(), ['month' => $month->copy()->addMonth()->format('Y-m')])) }}"
               class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 px-2 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all sm:min-h-0 sm:px-4">
                <span class="sr-only sm:not-sr-only">Next<span class="sr-only"> month</span></span><i class="fas fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>

        @if(count($rows) > 0)
        <p class="mb-2 text-xs text-gray-500 sm:hidden">
            Swipe left or right to see more dates.
        </p>
        <div class="recap-scroll relative w-full overflow-x-auto rounded-lg border border-gray-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600"
             role="region" aria-labelledby="recap-period" tabindex="0">
            <table class="text-sm w-full">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr class="text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        <th scope="col" class="px-2 py-3 text-left recap-sticky recap-sticky-no">No</th>
                        <th scope="col" class="px-2 py-3 text-left recap-sticky recap-sticky-name sm:px-3">Employee Name</th>
                        @foreach($days as $day => $meta)
                        <th scope="col" class="recap-day px-1 py-3 text-center {{ $meta['is_workday'] ? 'text-gray-500' : 'text-red-500 bg-red-50' }}"
                            title="{{ $meta['is_holiday'] ? 'Public holiday' : ($meta['is_weekend'] ? 'Weekend' : 'Working day') }}">
                            <span class="block leading-none">{{ $day }}</span>
                            <span class="block leading-none font-normal text-[10px] mt-0.5">{{ $meta['initial'] }}</span>
                        </th>
                        @endforeach
                        <th scope="col" class="px-2 py-3 text-center bg-blue-50 text-blue-700"><span aria-hidden="true">Σ</span><span class="sr-only">Total present</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($rows as $index => $row)
                    @php $basic = $row['employee']->basicData; @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-2 py-3 text-gray-400 recap-sticky recap-sticky-no">
                            {{ method_exists($employees, 'firstItem') ? $employees->firstItem() + $index : $index + 1 }}
                        </td>
                        <th scope="row" class="px-2 py-2 text-left font-normal recap-sticky recap-sticky-name sm:px-3 sm:py-3">
                            <div class="font-medium text-gray-900">{{ $basic?->full_name ?: ($basic?->nick_name ?? '-') }}</div>
                            <div class="text-xs text-gray-400">
                                {{ $row['employee']->eci }}
                                @if($basic?->nick_name && $basic->full_name !== $basic->nick_name) · “{{ $basic->nick_name }}” @endif
                                @if($basic?->department) · {{ $basic->department }} @endif
                            </div>
                        </th>

                        @foreach($days as $day => $meta)
                        @php $cell = $row['cells'][$day] ?? null; @endphp
                        <td class="px-1 py-3 text-center {{ $meta['is_workday'] ? '' : 'bg-red-50/50' }}">
                            @if($cell)
                                <span title="In {{ $cell->check_in_at?->format('H:i') ?? '-' }} · Out {{ $cell->check_out_at?->format('H:i') ?? '-' }}{{ $cell->late_minutes > 0 ? ' · Late ' . $cell->late_minutes . ' m' : '' }}"
                                      class="inline-flex items-center justify-center w-5 h-5 rounded-full text-white text-[10px]
                                             {{ $cell->late_minutes > 0 ? 'bg-amber-500' : 'bg-blue-600' }}">
                                    <i class="fas fa-check"></i>
                                </span>
                                @if($cell->check_out_at)
                                    <span class="block mx-auto mt-0.5 w-3 h-1.5 rounded-sm bg-green-500" title="Check-out recorded"></span>
                                @endif
                            @else
                                <span class="text-gray-300">-</span>
                            @endif
                        </td>
                        @endforeach

                        <td class="px-2 py-3 text-center font-bold text-gray-900 bg-blue-50">{{ $row['present'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @else
        <div class="flex flex-col items-center gap-2 rounded-lg border border-gray-200 px-4 py-12 text-center text-gray-500">
            <i class="fas fa-table-cells text-3xl" aria-hidden="true"></i>
            <p class="text-sm font-medium">No employees match this filter.</p>
        </div>
        @endif

        @if(method_exists($employees, 'total'))
        <div class="recap-pagination">
            @include('hr-general.recruitment.components.pagination', ['paginator' => $employees, 'form' => 'listFilters', 'perPage' => $employees->perPage(), 'perPageOptions' => [10, 15, 25, 50]])
        </div>
        @endif

        <div class="mt-5 grid grid-cols-2 items-center gap-x-3 gap-y-2 text-xs text-gray-500 sm:flex sm:flex-wrap sm:gap-x-6">
            <span class="flex items-center gap-1.5">
                <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-blue-600 text-white text-[10px]"><i class="fas fa-check"></i></span>
                Present
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-amber-500 text-white text-[10px]"><i class="fas fa-check"></i></span>
                Late
            </span>
            <span class="flex items-center gap-1.5">
                <span class="inline-block w-3 h-1.5 rounded-sm bg-green-500"></span>
                Check-out recorded
            </span>
            <span class="flex items-center gap-1.5"><span class="text-gray-300">-</span> No record</span>
            <span class="flex items-center gap-1.5"><span class="inline-block w-3 h-3 rounded-sm bg-red-50 border border-red-200"></span> Weekend / holiday</span>
        </div>

        <div class="mt-3 flex items-start gap-2 text-xs text-gray-600 bg-amber-50 border border-amber-200 rounded-lg p-3">
            <i class="fas fa-triangle-exclamation text-amber-500 mt-0.5"></i>
            <div>
                A dash means <strong class="text-gray-800">no attendance record exists</strong> for that day -
                it does <strong class="text-gray-800">not</strong> mean the employee was absent. Distinguishing
                absence from leave, sick days, and business trips requires the Leave module, which is not built yet.
            </div>
        </div>
    </div>
</div>
@endsection
