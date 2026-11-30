@extends('dashboard')

@section('title', 'Stats')
@section('page-title', 'Stats')
@section('page-subtitle', '')

@push('styles')
    <link rel="stylesheet" href="{{ asset('stats/report.css') }}">
@endpush

@section('content')
    <article class="stx-report">
        @if($report === null)
            <p class="stx-panel" role="alert">Data Stats HCM sedang tidak tersedia. Muat ulang halaman untuk mencoba lagi.</p>
        @else
            @php
                $format = fn ($value) => number_format($value, 0, ',', '.');
                $percent = fn ($value) => number_format($value, 1, ',', '.') . '%';
                $largest = $report['largestDivision'];
                $smallest = $report['smallestDivision'];
                $locations = $report['locations'];
                $modules = $report['modules'];
                $topLocation = $locations[0] ?? ['label' => '–', 'value' => 0];
                $topModule = $modules[0] ?? ['label' => '–', 'value' => 0];
            @endphp

            <dl class="stx-summary">
                <div class="stx-panel"><dt>Headcount Saat Ini</dt><dd>{{ $format($report['activeCount']) }}</dd><dd class="stx-muted">Per {{ $report['asOf']->format('d/m/Y') }}</dd></div>
                <div class="stx-panel"><dt>Divisi Terbesar</dt><dd>{{ $largest['label'] }}</dd><dd class="stx-muted">{{ $format($largest['value']) }} orang</dd></div>
                <div class="stx-panel"><dt>Lokasi Terbesar</dt><dd>{{ $topLocation['label'] }}</dd><dd class="stx-muted">{{ $format($topLocation['value']) }} orang</dd></div>
            </dl>

            <section class="stx-panel">
                <h2>Stats 3 Divisi</h2>
                <div class="stx-split">
                    <div>
                        <div class="stx-chart"><canvas id="stats-divisions" role="img" aria-label="Proporsi headcount tiga divisi"></canvas></div>
                        <ul class="stx-legend">
                            @foreach($report['divisions'] as $division)
                                <li><span class="stx-key"><i style="--stx-swatch: {{ $division['color'] }}" aria-hidden="true"></i>{{ $division['label'] }}</span>
                                    <strong>{{ $format($division['value']) }} ({{ $percent($division['percent']) }})</strong></li>
                            @endforeach
                        </ul>
                    </div>
                    <dl class="stx-insights">
                        <div><dt>Divisi Dominan</dt><dd>{{ $largest['label'] }}</dd><dd class="stx-muted">{{ $format($largest['value']) }} orang ({{ $percent($largest['percent']) }})</dd></div>
                        <div><dt>Divisi Terkecil</dt><dd>{{ $smallest['label'] }}</dd><dd class="stx-muted">{{ $format($smallest['value']) }} orang ({{ $percent($smallest['percent']) }})</dd></div>
                        <div><dt>Total Tiga Divisi</dt><dd>{{ $format($report['divisionTotal']) }} orang</dd></div>
                    </dl>
                </div>
            </section>

            <section class="stx-panel">
                <h2>Grade per Divisi</h2>
                <div class="stx-grades">
                    @foreach($report['gradePanels'] as $panel)
                        <section class="stx-grade">
                            @php($topGrade = $panel['details'][0] ?? ['label' => '–', 'value' => 0, 'percent' => 0])
                            <h3>{{ $panel['label'] }}</h3>
                            @if($panel['grades'] === [])
                                <p class="stx-muted">Belum ada data grade.</p>
                            @else
                                <div class="stx-chart stx-chart-grade"><canvas id="stats-grade-{{ $loop->index }}" role="img" aria-label="Distribusi grade {{ $panel['label'] }}"></canvas></div>
                                <ul class="stx-legend">
                                    @foreach($panel['grades'] as $grade)
                                        <li><span class="stx-key"><i style="--stx-swatch: {{ $grade['color'] }}" aria-hidden="true"></i>{{ $grade['label'] }}</span>
                                            <strong>{{ $format($grade['value']) }} ({{ $percent($grade['percent']) }})</strong></li>
                                    @endforeach
                                </ul>
                                <h4>Rincian jabatan</h4>
                                <ul class="stx-legend">
                                    @foreach($panel['details'] as $row)
                                        <li><span>{{ $row['label'] }}</span><strong>{{ $format($row['value']) }} ({{ $percent($row['percent']) }})</strong></li>
                                    @endforeach
                                </ul>
                            @endif
                            <dl class="stx-insights stx-grade-insight">
                                <div><dt>Jabatan Terbanyak</dt><dd>{{ $topGrade['label'] }}</dd>
                                    <dd class="stx-muted">{{ $format($topGrade['value']) }} orang ({{ $percent($topGrade['percent']) }}) dari total {{ $format($panel['total']) }} orang</dd></div>
                            </dl>
                        </section>
                    @endforeach
                </div>
            </section>

            <section class="stx-panel">
                <h2>Divisi Project &amp; Operational per Module</h2>
                <p class="stx-muted">Berdasarkan kualifikasi module di HCM. Satu karyawan dapat tercatat di beberapa module.</p>
                <div class="stx-split">
                    <div>
                        @if($modules === [])
                            <p class="stx-muted">Belum ada data module.</p>
                        @else
                            <div class="stx-chart" style="--stx-chart-height: {{ max(300, count($modules) * 34) }}px"><canvas id="stats-modules" role="img" aria-label="Headcount per module Project dan Operations"></canvas></div>
                            <ul class="stx-legend">
                                @foreach($modules as $module)
                                    <li><span>{{ $module['label'] }}</span><strong>{{ $format($module['value']) }} ({{ $percent($module['percent']) }})</strong></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <dl class="stx-insights">
                        <div><dt>Module Terbesar</dt><dd>{{ $topModule['label'] }}</dd><dd class="stx-muted">{{ $format($topModule['value']) }} orang</dd></div>
                        <div><dt>Jumlah Module Aktif</dt><dd>{{ $format(count($modules)) }}</dd></div>
                        <div><dt>Total Tim Project &amp; Operations</dt><dd>{{ $format($report['moduleTeamCount']) }} orang</dd><dd class="stx-muted">{{ $format($report['moduleUnmappedCount']) }} belum memiliki module</dd></div>
                    </dl>
                </div>
            </section>

            <section class="stx-panel">
                <h2>Distribusi Lokasi</h2>
                <p class="stx-muted">Berdasarkan Home Base di HCM.</p>
                <div class="stx-split">
                    <div>
                        @if($locations === [])
                            <p class="stx-muted">Belum ada data lokasi.</p>
                        @else
                            <div class="stx-chart" style="--stx-chart-height: {{ max(260, count($locations) * 34) }}px"><canvas id="stats-locations" role="img" aria-label="Headcount menurut lokasi"></canvas></div>
                        @endif
                    </div>
                    <dl class="stx-insights">
                        <div><dt>Lokasi Terbesar</dt><dd>{{ $topLocation['label'] }}</dd><dd class="stx-muted">{{ $format($topLocation['value']) }} orang</dd></div>
                        <div><dt>Jumlah Lokasi Terpetakan</dt><dd>{{ $format(count($locations)) }}</dd></div>
                        <div><dt>Konsentrasi Teratas</dt><dd>{{ $percent($topLocation['value'] / max(1, $report['activeCount']) * 100) }}</dd></div>
                    </dl>
                </div>
                <div class="stx-locations">
                    @foreach($locations as $location)
                        <details>
                            <summary><span>{{ $location['label'] }}</span><span class="stx-muted">{{ $format($location['value']) }} orang</span></summary>
                            <ul>
                                @forelse($report['locationEmployees'][$location['label']] ?? [] as $employee)
                                    <li><strong>{{ $employee['employee_name'] ?: '–' }}</strong><span class="stx-muted">{{ $employee['employee_code'] ?: '–' }}</span></li>
                                @empty
                                    <li>Belum ada data nama.</li>
                                @endforelse
                            </ul>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
    </article>
@endsection

@if($report !== null)
    @push('scripts')
        <script type="application/json" id="stats-chart-data">{!! \Illuminate\Support\Js::encode([
            'divisions' => $report['divisions'],
            'grades' => array_column($report['gradePanels'], 'grades'),
            'modules' => $report['modules'],
            'locations' => $report['locations'],
        ]) !!}</script>
        <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
        <script defer src="{{ asset('stats/report.js') }}"></script>
    @endpush
@endif
