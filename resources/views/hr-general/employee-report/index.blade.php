@extends('dashboard')

@section('title', 'Laporan Karyawan')
@section('page-title', 'Laporan Karyawan')
@section('page-subtitle', '')

@push('styles')
    <link rel="stylesheet" href="{{ asset('employee-report/report.css') }}">
@endpush

@section('content')
    <div class="employee-report">
        @if($unavailable ?? false)
            <p class="erp-panel" role="alert">Data Laporan Karyawan sedang tidak tersedia. Muat ulang halaman untuk mencoba lagi.</p>
        @else
            @php
                $scopes = \App\Services\EmployeeReport::SCOPES;
                $selectedOrganizations = $filters['subunit'] ?? [];
                $exportFilters = array_diff_key($filters, ['subunit' => true]);
                $searchExample = isset($columns['ktp']) ? 'Nama, ECI, NIK, atau posisi' : 'Nama, ECI, atau posisi';
            @endphp

            @if(isset($issues))
                <div class="erp-panel erp-error" role="alert">
                    <strong>Periksa filter laporan.</strong>
                    <ul>
                        @foreach($issues->all() as $issue)
                            <li>{{ $issue }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="{{ route('general.employee-report.index') }}" class="erp-panel">
                @csrf
                <div class="erp-fields">
                    <div class="erp-field">
                        <label for="erp-scope">Status Karyawan</label>
                        <select id="erp-scope" name="scope">
                            @foreach($scopes as $value => $label)
                                <option value="{{ $value }}" @selected($filters['scope'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="erp-field">
                        <label for="erp-search">Cari</label>
                        <input id="erp-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ $searchExample }}" maxlength="150" autocomplete="off">
                    </div>
                    @foreach([
                        'month' => ['Bulan Bergabung', 'month'],
                        'start_date' => ['Tanggal Bergabung Dari', 'date'],
                        'end_date' => ['Tanggal Bergabung Sampai', 'date'],
                        'period_start' => ['Masa Kerja Dari', 'date'],
                        'period_end' => ['Masa Kerja Sampai', 'date'],
                    ] as $key => [$label, $type])
                        <div class="erp-field">
                            <label for="erp-{{ $key }}">{{ $label }}</label>
                            <input id="erp-{{ $key }}" type="{{ $type }}" name="{{ $key }}" value="{{ $filters[$key] ?? '' }}">
                        </div>
                    @endforeach
                    @foreach(['location' => ['Home Base', 'locations'], 'position_filter' => ['Posisi', 'positions']] as $key => [$label, $list])
                        <div class="erp-field">
                            <label for="erp-{{ $key }}">{{ $label }}</label>
                            <select id="erp-{{ $key }}" name="{{ $key }}">
                                <option value="">Semua {{ $label }}</option>
                                @foreach($options[$list] as $option)
                                    <option value="{{ $option }}" @selected(($filters[$key] ?? '') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>

                @foreach($options['organizations'] as $group => $items)
                    @if($items)
                        <fieldset class="erp-organizations">
                            <legend>{{ $group }}</legend>
                            <div>
                                @foreach($items as $item)
                                    <label><input type="checkbox" name="subunit[]" value="{{ $item['key'] }}" @checked(in_array($item['key'], $selectedOrganizations, true))>
                                        {{ $item['name'] }} ({{ $item['count'] }})
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                @endforeach

                <div class="erp-filter-actions">
                    <p>Filter Masa Kerja menemukan karyawan yang masih bekerja di sebagian atau seluruh rentang tersebut, termasuk yang bergabung lebih awal.</p>
                    <div>
                        <button type="submit" class="erp-button erp-primary">Tampilkan</button>
                        <a href="{{ route('general.employee-report.index') }}" class="erp-button">Reset</a>
                    </div>
                </div>
            </form>

            @if($rows !== null)
                <dl class="erp-summary">
                    <div class="erp-panel"><dt>Total Data</dt><dd>{{ $rows->count() }}</dd></div>
                    <div class="erp-panel"><dt>Current Employee</dt><dd>{{ $currentCount }}</dd></div>
                    <div class="erp-panel"><dt>Past Employee</dt><dd>{{ $rows->count() - $currentCount }}</dd></div>
                </dl>

                <section class="erp-panel erp-results" aria-labelledby="erp-results-heading">
                    <header>
                        <h2 id="erp-results-heading">Hasil Laporan</h2>
                        @if($canExport)
                            <form method="post" action="{{ route('general.employee-report.export') }}">
                                @csrf
                                @foreach($exportFilters as $key => $value)
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endforeach
                                @foreach($selectedOrganizations as $value)
                                    <input type="hidden" name="subunit[]" value="{{ $value }}">
                                @endforeach
                                <button type="submit" class="erp-button"><i class="fas fa-file-excel" aria-hidden="true"></i> Export XLSX</button>
                            </form>
                        @endif
                    </header>
                    @if($rows->isEmpty())
                        <p class="erp-empty">Tidak ada data karyawan yang cocok dengan filter tersebut.</p>
                    @else
                        <div class="erp-table" tabindex="0" role="region" aria-label="Tabel Laporan Karyawan">
                            <table>
                                <thead>
                                    <tr>
                                        @foreach($columns as $heading)
                                            <th scope="col">{{ $heading }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($rows as $row)
                                        <tr>
                                            @foreach(array_keys($columns) as $key)
                                                <td @class(['erp-address' => $key === 'address'])>
                                                    @if($key === 'scope')
                                                        <span @class(['erp-status', 'erp-past' => $row[$key] === 'Past'])>{{ $row[$key] }}</span>
                                                    @else
                                                        {{ $row[$key] }}
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif
        @endif
    </div>
@endsection
