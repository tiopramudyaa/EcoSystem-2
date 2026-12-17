@extends('dashboard')
@section('title', 'Web Report Management')
@section('page-title', 'Web Report Management')
@section('page-subtitle', 'Confidential reports from the public Web Report form. Every time a report is opened it is logged.')

@section('content')
@php
    $statuses = \App\Models\WebReport::statuses();
    $filterForm = 'webReportFilters';
    $filter = 'hr-general.recruitment.components.header-filter';
    // A filter is on when anything but the sort is set.
    $filtered = collect($filters)->except(['sort', 'dir', 'people_in'])->contains(fn ($v) => $v !== '');
    // Sort links keep every other filter; clicking a sorted column again flips it, a third click clears the sort.
    $sortArgs = function (string $column) use ($filters) {
        $active = $filters['sort'] === $column;
        $next = !$active ? 'asc' : ($filters['dir'] === 'asc' ? 'desc' : null);
        $query = request()->except(['page', 'sort', 'dir']) + ($next ? ['sort' => $column, 'dir' => $next] : []);

        return ['sortUrl' => url()->current() . ($query ? '?' . http_build_query($query) : ''), 'sortMark' => $active ? ($filters['dir'] === 'asc' ? '↑' : '↓') : '⇅'];
    };
    $received = ['from' => $filters['received_from'], 'to' => $filters['received_to']];
@endphp
<div class="w-full space-y-6 px-1 lg:px-2">
    @include('partials.accent-remap')
    @include('hr-general.recruitment.components.form-errors')
    @if(session('success'))<div class="text-xs bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3">{{ session('success') }}</div>@endif

    {{-- Overview: one tile per status (click to filter) and the reports past their follow-up date --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
        @foreach($statuses as $k => $text)
            @php $tone = \App\Models\WebReport::STATUS_COLORS[$k] ?? '#9ca3af'; @endphp
            <a href="{{ route('admin.web-reports.index', ['status' => $k]) }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 hover:border-gray-300 transition-colors" style="box-shadow: inset 0 3px 0 {{ $tone }}{{ $filters['status'] === $k ? ', 0 0 0 2px ' . $tone . '55' : '' }}">
                <p class="text-xs text-gray-500 mb-1">{{ $text }}</p>
                <p class="text-2xl font-bold text-gray-800">{{ $counts[$k] ?? 0 }}</p>
            </a>
        @endforeach
        <a href="{{ route('admin.web-reports.index', ['due' => 'overdue']) }}" title="Past the {{ \App\Models\WebReport::followUpDays() }}-day follow-up" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 hover:border-gray-300 transition-colors" style="box-shadow: inset 0 3px 0 {{ $overdue ? '#dc2626' : '#d1d5db' }}{{ $filters['due'] === 'overdue' ? ', 0 0 0 2px #dc262655' : '' }}">
            <p class="text-xs text-gray-500 mb-1">Overdue</p>
            <p class="text-2xl font-bold {{ $overdue ? 'text-red-600' : 'text-gray-800' }}">{{ $overdue }}</p>
        </a>
    </div>

    {{-- Every header filter and the rows-per-page choice belong to this form through their `form` attribute. --}}
    <form id="{{ $filterForm }}" method="GET" action="{{ route('admin.web-reports.index') }}" data-filter-form data-unsaved-ignore class="hidden">
        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        <input type="hidden" name="dir" value="{{ $filters['dir'] }}">
        @if($filters['people'] !== '')
            <input type="hidden" name="people" value="{{ $filters['people_in'] }}">
        @endif
    </form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 gap-3 flex-wrap">
            <h2 class="text-sm font-semibold text-gray-700">Web Reports <span class="text-xs font-medium text-gray-400">({{ $reports->total() }}{{ $filtered ? ' of ' . $total : '' }})</span></h2>
            <div class="flex items-center gap-2 flex-wrap" data-live-region="toolbar">
                @if($filtered)
                    <a href="{{ route('admin.web-reports.index') }}" class="px-2.5 py-1.5 text-xs font-medium text-red-700 bg-red-50 border border-red-100 rounded-lg hover:bg-red-100 transition-all">Clear</a>
                @endif
                @if($canManageLapor)
                    <a href="{{ route('admin.web-reports.print', request()->only('q', 'status', 'due', 'evidence', 'received_from', 'received_to', 'people', 'sort', 'dir')) }}" target="_blank" rel="noopener" class="px-3 py-1.5 bg-white border border-gray-300 text-gray-700 text-xs font-semibold rounded-lg hover:bg-gray-50 transition-all">Print Summary</a>
                @endif
                @if($canCreateLapor)
                    <a href="{{ route('admin.web-reports.create') }}" class="px-3 py-1.5 primary-gradient text-white rounded-lg text-xs font-semibold">Add Report</a>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="wr-table w-full text-xs text-left">
                <thead class="bg-gray-50 text-gray-500 uppercase tracking-wider text-[10px] font-bold border-b border-gray-200 select-none">
                    <tr>
                        @include($filter, ['form' => $filterForm, 'name' => 'q', 'label' => 'Code', 'type' => 'search', 'value' => $filters['q'], 'placeholder' => 'WR-XXXX-XXXX…', 'note' => 'Reporters stay anonymous, so reports are found by their code.', 'thClass' => 'min-w-40'] + $sortArgs('code'))
                        @if($canManageLapor)
                            @include('admin.web-report.partials.people-filter', ['label' => 'Reporter', 'field' => 'reporter', 'thClass' => 'wr-sm-cell min-w-40'] + $sortArgs('reporter'))
                            @include('admin.web-report.partials.people-filter', ['label' => 'Reported Person', 'field' => 'reported', 'thClass' => 'min-w-48'] + $sortArgs('reported'))
                        @endif
                        @include($filter, ['form' => $filterForm, 'name' => 'received', 'label' => 'Received', 'type' => 'daterange', 'value' => $received, 'thClass' => 'wr-sm-cell min-w-36'] + $sortArgs('received'))
                        @include($filter, ['form' => $filterForm, 'name' => 'due', 'label' => 'Follow-up due', 'type' => 'options', 'value' => $filters['due'], 'options' => ['open' => 'Still open', 'overdue' => 'Past follow-up date'], 'allLabel' => 'Any follow-up', 'thClass' => 'wr-sm-cell min-w-40'] + $sortArgs('due'))
                        @include($filter, ['form' => $filterForm, 'name' => 'status', 'label' => 'Status', 'type' => 'options', 'value' => $filters['status'], 'options' => $statuses, 'allLabel' => 'All statuses', 'thClass' => 'min-w-32'] + $sortArgs('status'))
                        @include($filter, ['form' => $filterForm, 'name' => 'evidence', 'label' => 'Evidence', 'type' => 'options', 'value' => $filters['evidence'], 'options' => ['yes' => 'With evidence', 'no' => 'Without evidence'], 'allLabel' => 'Any', 'thClass' => 'wr-sm-cell min-w-32'] + $sortArgs('evidence'))
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-gray-700" data-live-region="rows">
                    @forelse($reports as $r)
                        <tr class="wr-row align-top {{ $r->isOverdue() ? 'wr-overdue' : '' }}" data-href="{{ route('admin.web-reports.show', $r->id) }}">
                            <td class="px-4 py-3 font-mono text-[11px] font-semibold text-gray-800" style="box-shadow: inset 4px 0 0 {{ $r->statusColor() }}"><a href="{{ route('admin.web-reports.show', $r->id) }}" class="wr-open">{{ $r->tracking_code }}</a>
                                @if($r->lapor_origin)
                                    <span class="block mt-1 text-[10px] font-sans text-gray-500">LAPOR{{ $r->lapor_source_id ? ' #' . $r->lapor_source_id : '' }}</span>
                                @endif
                                {{-- On a phone the Received, Follow-up due, Reporter and Evidence columns are hidden; the essentials move under the code. --}}
                                <span class="wr-sm-only mt-1 text-[10px] font-sans font-normal {{ $r->isOverdue() ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ $r->created_at->format('d M Y') }}@unless($r->isFinal())<span class="block">Due {{ $r->due_at?->format('d M') ?? '-' }}</span>@endunless</span>
                            </td>
                            @if($canManageLapor)
                                <td class="wr-sm-cell px-4 py-3">{{ $r->reporter_name ?: 'Anonymous' }}</td>
                                <td class="px-4 py-3">{{ $r->reported_name }}<span class="wr-sm-only mt-0.5 text-[10px] text-gray-500">{{ $r->reporter_name ?: 'Anonymous' }}</span></td>
                            @endif
                            <td class="wr-sm-cell px-4 py-3 whitespace-nowrap">{{ $r->created_at->format('d M Y H:i') }}</td>
                            <td class="wr-sm-cell px-4 py-3 whitespace-nowrap {{ $r->isOverdue() ? 'text-red-600 font-semibold' : '' }}">{{ $r->isFinal() ? '-' : ($r->due_at?->format('d M Y') ?? '-') }}</td>
                            <td class="px-4 py-3"><span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $r->statusTone() }}"><span class="inline-block rounded-full" style="width: 6px; height: 6px; background: {{ $r->statusColor() }}"></span>{{ $r->statusLabel() }}</span></td>
                            <td class="wr-sm-cell px-4 py-3">{!! $r->evidence_path ? 'Yes' : '<span class="text-gray-300">-</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManageLapor ? 7 : 5 }}" class="px-6 py-12 text-center text-sm text-gray-500">{{ $filtered ? 'No report matches these filters.' : 'No web report has been sent yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div data-live-region="pagination">
            @include('hr-general.recruitment.components.pagination', ['paginator' => $reports, 'form' => $filterForm, 'perPage' => $reports->perPage(), 'perPageOptions' => [10, 25, 50]])
        </div>
    </div>
</div>

<style>
    .wr-row { cursor: pointer; }
    .wr-row:hover { background: #f9fafb; }
    .wr-row.wr-overdue { background: #fef2f2; }
    .wr-row.wr-overdue:hover { background: #fee2e2; }
    /* Phone: only Code, Reported Person and Status stay as columns; the rest moves under them (the static Tailwind build has no sm:table-cell). */
    .wr-sm-cell { display: none; }
    .wr-sm-only { display: block; }
    @media (min-width: 768px) { .wr-sm-cell { display: table-cell; } .wr-sm-only { display: none; } }
    @media (max-width: 767px) { .wr-table th { min-width: 0 !important; } .wr-table th, .wr-table td { padding-left: 10px; padding-right: 10px; } }
    .wr-open { white-space: nowrap; }
    .wr-open:hover { text-decoration: underline; }
    .wr-open:focus-visible { outline: 2px solid #dc2626; outline-offset: 2px; border-radius: 2px; }
</style>
<script>
    // A whole row opens its report (the code is a real link too, so keyboard, middle click and open in new tab still work).
    document.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-href]');
        if (!row || e.target.closest('a, button, input, select, label')) return;
        if (e.ctrlKey || e.metaKey) { window.open(row.dataset.href, '_blank', 'noopener'); return; }
        window.location.href = row.dataset.href;
    });
</script>

@include('hr-general.inventory.components.modal-helpers', ['dates' => true])
@endsection
