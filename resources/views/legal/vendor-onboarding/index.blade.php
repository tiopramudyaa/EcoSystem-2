@extends('dashboard')
@section('title', 'Vendor Onboarding')
@section('page-title', 'Vendor Onboarding')
@section('page-subtitle', 'Register vendors, check their documents and declarations, and turn verified vendors into Business Partners.')

@section('content')
@php
    $tabs = [
        '' => ['All', $counts->sum()],
        'draft' => ['Draft', $counts['draft'] ?? 0],
        'submitted' => ['Submitted', $counts['submitted'] ?? 0],
        'in_review' => ['In Review', $counts['in_review'] ?? 0],
        'verified' => ['Verified', $counts['verified'] ?? 0],
        'rejected' => ['Rejected', $counts['rejected'] ?? 0],
    ];
@endphp

<div class="w-full px-1 lg:px-2">
    @include('legal.vendor-onboarding._tabs')

    @if(count($mine))
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <i class="fas fa-bell mr-1"></i> {{ count($mine) }} registration{{ count($mine) > 1 ? 's are' : ' is' }} waiting for your decision.
        </div>
    @endif

    <div class="mb-4 grid gap-3 grid-cols-2 md:grid-cols-4">
        @foreach([
            ['Company', $types['b2b'] ?? 0, ['type' => 'b2b']],
            ['Individual', $types['personal'] ?? 0, ['type' => 'personal']],
            ['Waiting for review', $counts['submitted'] ?? 0, array_filter(['status' => 'submitted', 'type' => $type])],
            ['In review', $counts['in_review'] ?? 0, array_filter(['status' => 'in_review', 'type' => $type])],
        ] as [$label, $count, $query])
            <a href="{{ route('legal.vendor-onboarding.index', $query) }}" class="rounded-xl border border-gray-200 bg-white p-4 block hover:border-indigo-300">
                <div class="text-xs text-gray-600">{{ $label }}</div>
                <div class="text-2xl font-bold primary-text">{{ $count }}</div>
            </a>
        @endforeach
    </div>

    @if($queue->isNotEmpty() && $status === '' && $search === '')
        <section class="mb-4 rounded-xl border border-gray-200 bg-white p-4">
            <h2 class="text-sm font-bold text-gray-800">Review queue</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach($queue as $item)
                    <li class="flex justify-between items-center gap-2 py-2 text-sm">
                        <a href="{{ route('legal.vendor-onboarding.show', $item) }}" class="primary-text hover:underline">{{ $item->company_name }} · {{ $item->reference_no }}</a>
                        @include('legal.workflow._status', ['status' => $item->status, 'label' => $item->statusLabel()])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1.5">
                @foreach($tabs as $key => [$label, $n])
                    <a href="{{ route('legal.vendor-onboarding.index', array_filter(['status' => $key, 'q' => $search, 'type' => $type])) }}"
                       class="px-3 py-1.5 rounded-lg text-xs font-semibold border {{ $status === $key ? 'primary-gradient text-white border-transparent' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
                        {{ $label }} <span class="opacity-70">{{ $n }}</span>
                    </a>
                @endforeach
            </div>
            <div class="flex items-center gap-2">
                <form method="GET" class="flex items-center gap-2">
                    @if($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
                    <input type="search" name="q" value="{{ $search }}" placeholder="Number, name, NPWP or email" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm w-56 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <select name="type" aria-label="Vendor type" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                        <option value="">All types</option>
                        <option value="b2b" @selected($type === 'b2b')>Company</option>
                        <option value="personal" @selected($type === 'personal')>Individual</option>
                    </select>
                    <button class="px-3 py-1.5 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50">Search</button>
                </form>
                @if($canCreate)
                    <a href="{{ route('legal.vendor-onboarding.create') }}" class="px-3 py-1.5 rounded-lg primary-gradient hover:opacity-90 text-white text-sm font-semibold">Add Company</a>
                    <a href="{{ route('legal.vendor-onboarding.create', ['type' => 'personal']) }}" class="px-3 py-1.5 rounded-lg border primary-border primary-text hover:bg-gray-50 text-sm font-semibold">Add Individual</a>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b border-gray-100">
                        <th class="px-5 py-2.5 font-semibold">Reference</th>
                        <th class="px-3 py-2.5 font-semibold">Vendor</th>
                        <th class="px-3 py-2.5 font-semibold">Type</th>
                        <th class="px-3 py-2.5 font-semibold">Status</th>
                        <th class="px-3 py-2.5 font-semibold">Business Partner</th>
                        <th class="px-3 py-2.5 font-semibold">Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                        <tr class="hover:bg-gray-50">
                            <td class="px-5 py-3 font-medium whitespace-nowrap">
                                <a href="{{ route('legal.vendor-onboarding.show', $row) }}" class="primary-text hover:underline">{{ $row->reference_no }}</a>
                                @if(in_array($row->id, $mine, true))<span class="ml-1.5 text-[10px] font-bold text-amber-700 bg-amber-100 rounded px-1.5 py-0.5">YOUR TURN</span>@endif
                            </td>
                            <td class="px-3 py-3">
                                <p class="text-gray-900">{{ $row->company_name }}</p>
                                <p class="text-xs text-gray-500">{{ $row->account?->email ?? $row->company_email }}</p>
                            </td>
                            <td class="px-3 py-3 text-gray-700">{{ \App\Models\Legal\VendorOnboarding\VendorRegistration::TYPE_LABELS[$row->vendor_type] ?? $row->vendor_type }}</td>
                            <td class="px-3 py-3">@include('legal.workflow._status', ['status' => $row->status, 'label' => $row->statusLabel()])</td>
                            <td class="px-3 py-3 text-gray-700">{{ $row->customer?->customer_code ?? '-' }}</td>
                            <td class="px-3 py-3 text-gray-500 whitespace-nowrap">{{ $row->updated_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">No vendor registrations found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-gray-100">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
