@extends('dashboard')

@section('title', 'Struktur Organisasi')
@section('page-title', 'Struktur Organisasi')
@section('page-subtitle', '')

@push('styles')
    <link rel="stylesheet" href="{{ asset('organization-structure/chart.css') }}?v=1">
@endpush

@section('content')
    <div class="org-page-card">
        <div class="org-hero">
            <div class="org-hero-copy">
                <h4>Struktur Organisasi</h4>
                <p>Bagan karyawan aktif berdasarkan relasi atasan langsung di HCM.</p>
            </div>
            <form method="get" action="{{ route('general.organization-structure.index') }}" class="org-filter">
                <select name="department" aria-label="Departemen">
                    <option value="">Semua Departemen</option>
                    @foreach($departments as $key => $name)
                        <option value="{{ $key }}" @selected($department === (string) $key)>{{ $name }}</option>
                    @endforeach
                </select>
                <button type="submit">Filter</button>
            </form>
        </div>
        @error('department')
            <p role="alert" class="mt-3 text-sm text-red-700">{{ $message }}</p>
        @enderror

        <div class="org-canvas"
             data-editable="{{ $canEdit ? 1 : 0 }}"
             data-department="{{ $department }}"
             data-save-url="{{ route('general.organization-structure.layout') }}">
            @if($levels->isEmpty())
                <div class="org-empty"><i class="fas fa-sitemap" aria-hidden="true"></i> Belum ada data struktur organisasi untuk ditampilkan.</div>
            @else
                <div class="org-canvas-help">
                    <span class="org-help-pill"><i class="fas fa-layer-group" aria-hidden="true"></i> Tata letak otomatis berdasarkan level jabatan</span>
                    @if($canEdit)
                        <span class="org-help-pill"><i class="fas fa-mouse" aria-hidden="true"></i> Klik 2× dua kartu untuk buat relasi</span>
                        <span class="org-help-pill"><i class="fas fa-mouse-pointer" aria-hidden="true"></i> Klik garis untuk pilih dan edit</span>
                        <span class="org-help-pill"><i class="fas fa-grip-lines" aria-hidden="true"></i> Klik 2× garis untuk ubah putus-putus</span>
                        <span class="org-help-pill"><i class="fas fa-mouse" aria-hidden="true"></i> Klik 3× garis untuk hapus relasi</span>
                        <button type="button" class="org-reset-layout-btn" data-reset-layout><i class="fas fa-undo" aria-hidden="true"></i> Reset Garis</button>
                        <span class="org-save-indicator is-saved">
                            <span data-save-indicator role="status">Tersimpan</span>
                            <button type="button" data-retry hidden>Coba lagi</button>
                            <button type="button" data-reload hidden>Muat ulang</button>
                        </span>
                    @endif
                </div>
                <svg class="org-lines-svg" aria-hidden="true"><g class="org-lines-layer"></g></svg>
                @if($canEdit)
                    <div class="org-line-toolbar" hidden>
                        <button type="button" data-line-action="dash" aria-label="Ubah garis putus-putus" title="Ubah garis putus-putus">
                            <i class="fas fa-grip-lines" aria-hidden="true"></i>
                        </button>
                        <button type="button" data-line-action="delete" class="is-danger" aria-label="Hapus garis" title="Hapus garis">
                            <i class="fas fa-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                @endif
                <div class="org-level-board">
                    @for($level = 7; $level >= 1; $level--)
                        <section class="org-level-band" aria-label="Level {{ $level }}">
                            <div class="org-level-label">Level {{ $level }}</div>
                            <div class="org-level-row">
                                @foreach($levels->get($level, []) as $card)
                                    <div class="org-person-card tone-{{ $card['tone'] }}"
                                         data-node-id="{{ $card['id'] }}" data-manager-id="{{ $card['manager'] }}"
                                         title="Level {{ $level }}">
                                        <div class="org-photo-ring tone-{{ $card['tone'] }}">
                                            @if($card['photo'])
                                                <img src="{{ route('general.organization-structure.photo', $card['id']) }}"
                                                     alt="" loading="lazy" draggable="false">
                                            @endif
                                            <div class="org-photo-placeholder" @if($card['photo']) hidden @endif>{{ mb_substr($card['name'], 0, 1) }}</div>
                                        </div>
                                        <div class="org-card-copy">
                                            <div class="org-position">{{ $card['position'] }}</div>
                                            <div class="org-name">{{ $card['name'] }}</div>
                                            <div class="org-meta">{{ $card['metadata'] }}</div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endfor
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script>window.organizationChartLayout = {{ Illuminate\Support\Js::from($layout) }};</script>
    <script defer src="{{ asset('organization-structure/chart.js') }}?v=1"></script>
@endpush
