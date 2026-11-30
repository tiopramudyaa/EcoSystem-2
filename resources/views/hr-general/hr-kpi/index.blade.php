@extends('dashboard')

@section('title', 'HR KPI')
@section('page-title', 'HR KPI')
@section('page-subtitle', '')

@push('styles')
    <link rel="stylesheet" href="{{ asset('hr-kpi/report.css') }}">
@endpush

@section('content')
    <article class="hrk-report">
        @if($report === null)
            <p class="hrk-panel" role="alert">Data HR KPI HCM sedang tidak tersedia. Muat ulang halaman untuk mencoba lagi.</p>
        @else
            @php
                $format = fn ($value, $decimals = 0) => number_format($value, $decimals, ',', '.');
                $ageMaximum = max(1, max($report['ageBuckets']));
                $divisionMaximum = max(1, max($report['departmentCounts']));
                $status = $report['statusCounts'];
                $statusColors = ['#963b2d', '#bd8442', '#2f6091', '#477756', '#74549a', '#94a3b8'];
                $statusGradient = [];
                $statusStart = 0;
                foreach (array_values($status) as $index => $count) {
                    $end = $statusStart + 100 * $count / max(1, $report['activeCount']);
                    $statusGradient[] = $statusColors[$index] . " {$statusStart}% {$end}%";
                    $statusStart = $end;
                }
                $gender = $report['genderCounts'];
                $genderTotal = max(1, $report['activeCount']);
            @endphp

            <p class="hrk-as-of">Data karyawan aktif per {{ $report['asOf']->format('d M Y') }}.</p>

            <dl class="hrk-metrics">
                <div class="hrk-panel"><dt>Total Karyawan</dt><dd>{{ $format($report['activeCount']) }}</dd></div>
                <div class="hrk-panel"><dt>Median Age</dt><dd>{{ $report['medianAge'] === null ? '–' : $format(round($report['medianAge'])) . ' Tahun' }}</dd></div>
                <div class="hrk-panel"><dt>Average Age</dt><dd>{{ $report['averageAge'] === null ? '–' : $format(round($report['averageAge'])) . ' Tahun' }}</dd></div>
            </dl>

            <div class="hrk-grid">
                <section class="hrk-panel">
                    <h2>Employee Age Breakdown</h2>
                    <div class="hrk-age-chart">
                        <div class="hrk-age-axis" aria-hidden="true">
                            @foreach([1, .75, .5, .25, 0] as $fraction)
                                <span>{{ (int) floor($ageMaximum * $fraction) }}</span>
                            @endforeach
                        </div>
                        <dl class="hrk-age-bars">
                            @foreach($report['ageBuckets'] as $age => $count)
                                <div class="hrk-age-column">
                                    <dt>{{ $age }}</dt>
                                    <dd class="hrk-age-value" style="--share: {{ 100 * $count / $ageMaximum }}%">
                                        <span>{{ $count }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </section>

                <section class="hrk-panel">
                    <h2>Workforce Movement</h2>
                    <div class="hrk-rates">
                        <div>
                            <h3>Employee Turnover Rate</h3>
                            <strong>{{ $format($report['turnoverRate'], 1) }}%</strong>
                            <p>{{ $report['terminationCount'] }} terminasi tahun ini</p>
                        </div>
                        <div>
                            <h3>Employee Absenteeism Rate</h3>
                            <strong>{{ $format($report['absenceRate'], 1) }}%</strong>
                            <p>{{ $format($report['leaveDays'], 1) }} hari cuti/izin disetujui bulan ini</p>
                        </div>
                    </div>
                </section>

                <section class="hrk-panel">
                    <h2>Employee Department Breakdown</h2>
                    @if($report['activeCount'] === 0)
                        <p class="hrk-muted">Belum ada data departemen.</p>
                    @else
                        <dl class="hrk-division-bars">
                            @foreach($report['departmentCounts'] as $division => $count)
                                <div>
                                    <dt>{{ $division }}</dt>
                                    <dd>
                                        <span class="hrk-track" aria-hidden="true"><span style="width: {{ 100 * $count / $divisionMaximum }}%"></span></span>
                                        <strong>{{ $count }}</strong>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </section>

                <div class="hrk-panel hrk-pies">
                    <section>
                        <h2>Employee Status</h2>
                        <div class="hrk-pie-content">
                            <p class="hrk-pie" style="background: {{ $statusGradient ? 'conic-gradient(' . implode(', ', $statusGradient) . ')' : 'var(--hrk-track)' }}" aria-hidden="true">
                                <span>{{ $report['activeCount'] }}</span>
                            </p>
                            <ul class="hrk-legend">
                                @forelse($status as $label => $count)
                                    <li><i style="background: {{ $statusColors[$loop->index] }}" aria-hidden="true"></i>{{ $label }} {{ $count }}</li>
                                @empty
                                    <li>Belum ada data status.</li>
                                @endforelse
                            </ul>
                        </div>
                    </section>
                    <section>
                        <h2>Employee Gender Split</h2>
                        <div class="hrk-pie-content">
                            <p class="hrk-pie hrk-gender {{ $report['activeCount'] === 0 ? 'hrk-pie-empty' : '' }}" style="--share: {{ 100 * $gender['Pria'] / $genderTotal }}%; --women-end: {{ 100 * ($gender['Pria'] + $gender['Wanita']) / $genderTotal }}%" aria-label="Pria {{ $format($report['genderMalePie']) }}%">
                                <span>{{ $format($report['genderMalePie']) }}%</span>
                            </p>
                            <ul class="hrk-legend hrk-gender">
                                <li>Pria {{ $gender['Pria'] }}</li>
                                <li>Wanita {{ $gender['Wanita'] }}</li>
                                @if($gender['Lainnya'] > 0)
                                    <li>Lainnya {{ $gender['Lainnya'] }}</li>
                                @endif
                            </ul>
                        </div>
                    </section>
                </div>
            </div>

            <div class="hrk-rosters">
                @foreach($report['departmentEmployees'] as $division => $employees)
                    <section class="hrk-panel">
                        <header>
                            <h2>{{ $division }}</h2>
                            <span>{{ count($employees) }} karyawan</span>
                        </header>
                        @if($employees === [])
                            <p class="hrk-muted">Tidak ada karyawan di divisi ini.</p>
                        @else
                            <ol>
                                @foreach($employees as $employee)
                                    @php
                                        $details = array_filter([
                                            $employee['id'] === '' ? '' : 'ID ' . $employee['id'],
                                            $employee['title'] === '-' ? '' : $employee['title'],
                                        ], fn ($detail) => $detail !== '');
                                    @endphp
                                    <li>
                                        {{ $employee['name'] }}
                                        @if($details !== [])
                                            <small>{{ implode(' · ', $details) }}</small>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </section>
                @endforeach
            </div>

            <p class="hrk-muted hrk-note">Divisi mengikuti data Divisi HCM, dengan Departemen dan Jabatan sebagai cadangan. Turnover memakai offboarding efektif. Absenteeism memakai cuti dan izin yang disetujui untuk karyawan aktif.</p>
        @endif
    </article>
@endsection
