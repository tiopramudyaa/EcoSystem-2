@php
    $cls = ['approved' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-800', 'pending' => 'bg-amber-100 text-amber-800', 'cancelled' => 'bg-gray-100 text-gray-700'];
@endphp
@if($tab === 'queue')
    @if($queuePager && count($queue))
    <p class="text-xs text-gray-500 mb-2">{{ $queuePager['total'] }} package(s){{ $filtered ? ' match your filters' : ' waiting for you' }}@if($queuePager['pages'] > 1), page {{ $queuePager['page'] }} of {{ $queuePager['pages'] }}@endif</p>
    <div class="overflow-x-auto border border-gray-200 rounded-lg">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left"><input type="checkbox" id="tpaAll" title="Select all"></th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Employee</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Project</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Period</th>
                    <th class="px-3 py-2 text-right font-semibold text-gray-700">Days</th>
                    <th class="px-3 py-2 text-right font-semibold text-gray-700">Hours</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Progress</th>
                    <th class="px-3 py-2 text-right font-semibold text-gray-700">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
            @foreach($queue as $r)
                <tr data-id="{{ $r['id'] }}">
                    <td class="px-3 py-2"><input type="checkbox" class="tpaPick" value="{{ $r['id'] }}"></td>
                    <td class="px-3 py-2 text-gray-900">{{ $r['employee'] }}</td>
                    <td class="px-3 py-2 text-gray-700">{{ $r['project'] }}</td>
                    <td class="px-3 py-2 text-gray-700 whitespace-nowrap" style="white-space:nowrap">{{ $r['period'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $r['days'] }}</td>
                    <td class="px-3 py-2 text-right">{{ rtrim(rtrim(number_format($r['hours'], 1), '0'), '.') }}</td>
                    <td class="px-3 py-2">@include('calendar.partials.approval-steps', ['steps' => $r['steps'], 'current' => $r['level']])</td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">
                        <button type="button" class="tpaView h-8 px-2 text-xs border border-gray-300 rounded-md hover:bg-gray-50" data-id="{{ $r['id'] }}" data-title="{{ $r['employee'] }}, {{ $r['project'] }}">Details</button>
                        <button type="button" class="tpaApprove h-8 px-3 text-xs font-medium text-white rounded-md" style="background:var(--primary-color)" data-id="{{ $r['id'] }}">Approve</button>
                        <button type="button" class="tpaReject h-8 px-3 text-xs border border-red-300 text-red-700 rounded-md hover:bg-red-50" data-id="{{ $r['id'] }}">Reject</button>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if($queuePager['pages'] > 1)
    <div class="flex items-center justify-end gap-2 mt-3 text-sm">
        <button type="button" class="tpaPage h-8 px-3 border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-40" data-page="{{ $queuePager['page'] - 1 }}" {{ $queuePager['page'] <= 1 ? 'disabled' : '' }}>Previous</button>
        <button type="button" class="tpaPage h-8 px-3 border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-40" data-page="{{ $queuePager['page'] + 1 }}" {{ $queuePager['page'] >= $queuePager['pages'] ? 'disabled' : '' }}>Next</button>
    </div>
    @endif
    @else
        <div class="text-center py-12 text-gray-500">
            <i class="fas fa-check-circle text-3xl mb-2" style="color:#16a34a"></i>
            <p class="text-sm">{{ $filtered ? 'No package matches your filters.' : 'No package is waiting for your approval.' }}</p>
        </div>
    @endif
@else
    @if(count($history['rows']))
    <p class="text-xs text-gray-500 mb-2">{{ $history['total'] }} package(s){{ $filtered ? ' match your filters' : '' }}, page {{ $history['page'] }} of {{ $history['pages'] }}</p>
    <div class="overflow-x-auto border border-gray-200 rounded-lg">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-3 py-2 text-left font-semibold text-gray-700">Employee</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700">Project</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700">Period</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700">Result</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700">Progress</th>
                <th class="px-3 py-2"></th>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
            @foreach($history['rows'] as $r)
                <tr>
                    <td class="px-3 py-2">{{ $r['employee'] }}</td>
                    <td class="px-3 py-2 text-gray-700">{{ $r['project'] }}</td>
                    <td class="px-3 py-2 text-gray-700 whitespace-nowrap" style="white-space:nowrap">{{ $r['period'] }}</td>
                    <td class="px-3 py-2">
                        <span class="text-xs font-medium rounded-full px-2 py-0.5 {{ $cls[$r['status']] ?? 'bg-gray-100 text-gray-700' }}">{{ ucfirst($r['status']) }}</span>
                        @if($r['status'] === 'rejected' && $r['reject_reason'])<span class="block text-xs text-gray-500 mt-1">{{ $r['reject_reason'] }}</span>@endif
                    </td>
                    <td class="px-3 py-2">@include('calendar.partials.approval-steps', ['steps' => $r['steps'], 'current' => null])</td>
                    <td class="px-3 py-2 text-right"><button type="button" class="tpaView h-8 px-2 text-xs border border-gray-300 rounded-md hover:bg-gray-50" data-id="{{ $r['id'] }}" data-title="{{ $r['employee'] }}, {{ $r['project'] }}">Details</button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if($history['pages'] > 1)
    <div class="flex items-center justify-end gap-2 mt-3 text-sm">
        <button type="button" class="tpaPage h-8 px-3 border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-40" data-page="{{ $history['page'] - 1 }}" {{ $history['page'] <= 1 ? 'disabled' : '' }}>Previous</button>
        <button type="button" class="tpaPage h-8 px-3 border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-40" data-page="{{ $history['page'] + 1 }}" {{ $history['page'] >= $history['pages'] ? 'disabled' : '' }}>Next</button>
    </div>
    @endif
    @else
        <p class="text-center py-12 text-sm text-gray-500">{{ $filtered ? 'No package matches your filters.' : 'Nothing here yet. Packages you approved or rejected will appear here.' }}</p>
    @endif
@endif
