@extends('dashboard')

@section('title', 'Headcount')
@section('page-title', 'Headcount')
@section('page-subtitle', '')

@push('styles')
    <link rel="stylesheet" href="{{ asset('headcount/report.css') }}">
@endpush

@section('content')
    <article class="headcount-report">
        <div class="hc-heading">
            <div>
                <h2>Headcount</h2>
                <p>Distribusi karyawan aktif berdasarkan fungsi organisasi utama.</p>
            </div>
            @if($report !== null)
                <button type="button" class="hc-print" onclick="window.print()">
                    <i class="fas fa-print" aria-hidden="true"></i> Print A4
                </button>
            @endif
        </div>

        @if($report === null)
            <p class="hc-panel hc-message" role="alert">Data Headcount ADM sedang tidak tersedia. Muat ulang halaman untuk mencoba lagi.</p>
        @else
            <dl class="hc-metrics">
                <div class="hc-panel"><dt>Total Headcount</dt><dd>{{ $report['total'] }}</dd></div>
                <div class="hc-panel"><dt>Unit Terisi</dt><dd>{{ $report['filled'] }} / {{ $report['groupCount'] }}</dd></div>
                <div class="hc-panel"><dt>Unit Terbesar</dt><dd>{{ $report['largest'] }}</dd></div>
            </dl>

            <section class="hc-panel hc-chart">
                <h3>Headcount per Divisi</h3>
                <div class="hc-chart-content">
                    <div class="hc-bars" aria-hidden="true">
                        <div class="hc-axis">
                            @for($tick = $report['axisMax']; $tick >= 0; $tick -= $report['axisMax'] / 4)
                                <span>{{ $tick }}</span>
                            @endfor
                        </div>
                        <div class="hc-bar-grid">
                            @foreach($report['divisions'] as $division)
                                <div class="hc-bar-column">
                                    <div class="hc-bar" style="height: {{ $division['value'] / $report['axisMax'] * 100 }}%"></div>
                                    <span>{{ $division['short'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <dl class="hc-legend">
                        @foreach($report['divisions'] as $division)
                            <div>
                                <dt><span class="hc-dot" aria-hidden="true"></span>{{ $division['label'] }}</dt>
                                <dd><strong>{{ $division['value'] }}</strong> {{ number_format($division['percent'], 1, ',', '.') }}%</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </section>

            <div class="hc-groups">
                @foreach($report['cards'] as $card)
                    @include('hr-general.headcount.group', ['card' => $card, 'showSubunit' => false])
                @endforeach
            </div>

            @if($report['unmapped'])
                <section class="hc-panel hc-unmapped">
                    <div class="hc-group-heading">
                        <div>
                            <h3>Belum Masuk Kategori</h3>
                            <p>Subunit atau jabatan karyawan ini belum cocok dengan pemetaan Headcount.</p>
                        </div>
                        <strong>{{ count($report['unmapped']) }} karyawan</strong>
                    </div>
                    @include('hr-general.headcount.people', ['employees' => $report['unmapped'], 'showSubunit' => true])
                </section>
            @endif

            @if($report['internship']['count'])
                @include('hr-general.headcount.group', ['card' => $report['internship'], 'showSubunit' => true])
            @endif
        @endif
    </article>
@endsection
