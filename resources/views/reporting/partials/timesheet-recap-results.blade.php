@php
    $noType   = $rows->filter(fn ($r) => $r['type_id'] === null)->count();
    $noRate   = $rows->filter(fn ($r) => $r['type_id'] !== null && $r['rate'] === null)->count();
    $money    = fn ($v) => \App\Services\TimesheetRecapSettings::money($v, $settings);
@endphp

<div class="tr-stats">
    <div class="tr-stat"><span>Rows</span><strong>{{ $rows->count() }}</strong></div>
    <div class="tr-stat {{ $noType ? 'tr-warn' : '' }}"><span>Without Type</span><strong>{{ $noType }}</strong></div>
    <div class="tr-stat {{ $noRate ? 'tr-warn' : '' }}"><span>Without rate</span><strong>{{ $noRate }}</strong></div>
    <div class="tr-stat tr-total"><span>Grand total</span><strong>{{ $money((float) $grandTotal) }}</strong></div>
</div>

<div class="tr-table-wrap">
    <table class="tr-table">
        <thead>
            <tr>
                <th style="width:3rem">No</th>
                <th>Name</th>
                <th>Grading</th>
                <th>Project</th>
                <th>Presence</th>
                <th class="tr-r">Days</th>
                <th style="min-width:16rem">Type</th>
                <th class="tr-r">Rate</th>
                <th class="tr-r">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
            <tr>
                <td class="tr-muted">{{ $loop->iteration }}</td>
                <td>{{ $r['name'] }}<span class="tr-sub">{{ $r['eci'] }}</span></td>
                <td>
                    {{ $r['grade'] ?? '' }}
                    @if(!$r['grade'])
                        <span class="tr-badge tr-red" title="Set the grade in the HR profile, or add a Certification Level in Employee Qualification">not set</span>
                    @elseif($r['grade_source'] === 'qualification')
                        <span class="tr-badge tr-amber" title="Taken from the highest Certification Level in Employee Qualification. Confirm it in the HR profile.">from qualification</span>
                    @endif
                </td>
                <td>{{ $r['project'] }}</td>
                <td>{{ ucfirst($r['presence'] ?: '-') }}</td>
                <td class="tr-r tr-num">{{ $r['days'] }}</td>
                <td>
                    @if($canEdit)
                        <select class="recap-type" style="width:100%"
                                data-employee="{{ $r['employee_id'] }}" data-project="{{ $r['project_id'] }}" data-presence="{{ $r['presence'] }}"
                                aria-label="Type for {{ $r['name'] }}">
                            <option value="">Choose type</option>
                            @foreach($typeList as $t)
                                <option value="{{ $t->id }}" @selected($r['type_id'] === $t->id)>{{ $t->name }}</option>
                            @endforeach
                        </select>
                    @else
                        {{ $r['type'] ?? '' }}
                    @endif
                    @if($r['type_id'] === null)
                        <span class="tr-badge tr-amber">empty</span>
                    @elseif($r['inherited'])
                        <span class="tr-badge tr-blue" title="Copied from {{ $r['inherited_from'] }}">from {{ $r['inherited_from'] }}</span>
                    @endif
                </td>
                <td class="tr-r tr-num">
                    @if($r['rate'] !== null)
                        {{ $money($r['rate']) }}
                    @elseif($r['flag'] === 'no_grade')
                        <span class="tr-badge tr-red">grade not set</span>
                    @elseif($r['flag'] === 'no_rate')
                        <span class="tr-badge tr-amber">no rate</span>
                    @endif
                </td>
                <td class="tr-r tr-num">{{ $r['total'] !== null ? $money($r['total']) : '' }}</td>
            </tr>
            @empty
            <tr><td colspan="9" class="tr-empty">No approved project timesheets for this period and filter.</td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
        <tfoot>
            <tr>
                <td colspan="8" class="tr-r">Grand total</td>
                <td class="tr-r tr-num">{{ $money((float) $grandTotal) }}</td>
            </tr>
        </tfoot>
        @endif
    </table>
</div>
<p class="tr-note">Rows without a Type, a grade or a rate are not counted in the total. A Type marked "from" was copied from the earlier period and can be changed.</p>
