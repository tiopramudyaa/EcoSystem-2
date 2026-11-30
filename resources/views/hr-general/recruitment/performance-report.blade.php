@php
$rk_fmt_int = static function($value): string
{
    return number_format((int) $value, 0, ',', '.');
};

$rk_fmt_pct = static function($value): string
{
    return number_format((float) $value, 1, ',', '.') . '%';
};

$rk_fmt_date = static function($value): string
{
    $value = trim((string) $value);
    if ($value === '' || $value === '0000-00-00') {
        return '-';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y', $ts) : $value;
};

$rk_tenure_text = static function($start, $end = null): string
{
    $start = trim((string) $start);
    $end = trim((string) ($end ?: date('Y-m-d')));
    if ($start === '' || $start === '0000-00-00') {
        return '-';
    }
    $startDt = date_create($start);
    $endDt = date_create($end);
    if (!$startDt || !$endDt) {
        return '-';
    }
    $diff = date_diff($startDt, $endDt);
    $parts = [];
    if ($diff->y > 0) $parts[] = $diff->y . ' th';
    if ($diff->m > 0) $parts[] = $diff->m . ' bln';
    if ($diff->d > 0 && $diff->y === 0) $parts[] = $diff->d . ' hr';
    return $parts ? implode(' ', $parts) : '0 hr';
};

$rk_t = static fn (string $id, string $en): string => $rkLang === 'en' ? $en : $id;
$rkLangIdUrl = route('general.recruitment.performance.index', ['rk_lang' => 'id']);
$rkLangEnUrl = route('general.recruitment.performance.index', ['rk_lang' => 'en']);
@endphp

@push('styles')
<style>
@verbatim
.rk-wrap {
    --border: #e2e8f0;
    --bg-white: #fff;
    --text-primary: #0f172a;
    --text-secondary: #475569;
    --text-muted: #64748b;
    padding: 6px 0 30px;
}
.rk-hero {
    position: relative;
    overflow: hidden;
    border-radius: 28px;
    padding: 28px 30px;
    margin-bottom: 22px;
    background:
        radial-gradient(circle at top right, rgba(255,255,255,.22), transparent 28%),
        radial-gradient(circle at bottom left, rgba(252, 211, 77, .22), transparent 24%),
        linear-gradient(135deg, #0f4c5c 0%, #1b8a7a 58%, #e7b10a 120%);
    color: #fff;
}
.rk-hero::before {
    content: '';
    position: absolute;
    inset: auto -60px -80px auto;
    width: 220px;
    height: 220px;
    border-radius: 50%;
    background: rgba(255,255,255,.08);
}
.rk-hero-grid {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: 1.2fr .8fr;
    gap: 18px;
    align-items: end;
}
.rk-hero h3 {
    margin: 14px 0 8px;
    font-size: 28px;
    line-height: 1.18;
    font-weight: 800;
}
.rk-hero p {
    margin: 0;
    max-width: 720px;
    color: rgba(255,255,255,.82);
    font-size: 13.5px;
    line-height: 1.7;
}
.rk-snapshot {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}
.rk-snapshot-card {
    padding: 16px 16px 14px;
    border-radius: 18px;
    background: rgba(8, 20, 28, .22);
    border: 1px solid rgba(255,255,255,.12);
    backdrop-filter: blur(6px);
}
.rk-snapshot-card .label {
    display: block;
    font-size: 11px;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: rgba(255,255,255,.7);
    margin-bottom: 6px;
}
.rk-snapshot-card .value {
    display: block;
    font-size: 28px;
    font-weight: 800;
    color: #fff;
    line-height: 1;
}
.rk-snapshot-card .hint {
    display: block;
    margin-top: 8px;
    font-size: 12px;
    color: rgba(255,255,255,.78);
    line-height: 1.5;
}
.rk-stat-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 20px;
}
.rk-stat-card {
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    border: 1px solid var(--border);
    border-radius: 20px;
    padding: 18px;
    box-shadow: 0 16px 32px rgba(15, 23, 42, .05);
}
.rk-stat-card .eyebrow {
    display: block;
    margin-bottom: 10px;
    color: var(--text-muted);
    font-size: 11px;
    letter-spacing: .06em;
    text-transform: uppercase;
    font-weight: 700;
}
.rk-lang-toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 0;
    border: none;
    background: transparent;
    margin-bottom: 8px;
    justify-self: end;
    align-self: start;
}
.rk-lang-toggle a {
    text-decoration: none;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .04em;
    color: rgba(255,255,255,.46);
    transition: .18s ease;
}
.rk-lang-toggle .sep {
    font-size: 10px;
    color: rgba(255,255,255,.24);
}
.rk-lang-toggle a.active {
    color: rgba(255,255,255,.88);
    text-decoration: underline;
    text-underline-offset: 2px;
}
.rk-lang-toggle a:not(.active):hover {
    color: rgba(255,255,255,.68);
}
.rk-stat-card .num {
    display: block;
    font-size: 32px;
    line-height: 1;
    font-weight: 800;
    color: var(--text-primary);
    margin-bottom: 8px;
}
.rk-stat-card .sub {
    display: block;
    font-size: 12.5px;
    color: var(--text-secondary);
    line-height: 1.6;
}
.rk-layout {
    display: grid;
    grid-template-columns: 1.1fr .9fr;
    gap: 18px;
    margin-bottom: 20px;
}
.rk-panel {
    background: var(--bg-white);
    border: 1px solid var(--border);
    border-radius: 22px;
    padding: 20px;
    box-shadow: 0 18px 34px rgba(15, 23, 42, .04);
}
.rk-panel-head {
    display:flex;
    align-items:flex-end;
    justify-content:space-between;
    gap: 12px;
    margin-bottom: 16px;
}
.rk-panel-head h4 {
    margin: 0 0 4px;
    font-size: 16px;
    font-weight: 800;
    color: var(--text-primary);
}
.rk-panel-head p {
    margin: 0;
    font-size: 12.5px;
    color: var(--text-muted);
}
.rk-chip {
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:7px 12px;
    border-radius:999px;
    background:#f8fafc;
    border:1px solid #dbe4ee;
    color:#334155;
    font-size:12px;
    font-weight:700;
}
.rk-chart-box { height: 320px; position: relative; }
.rk-mini-chart { height: 270px; position: relative; }
.rk-chart-legend-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
}
.rk-chart-legend-card {
    padding: 12px 12px 10px;
    border-radius: 16px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
}
.rk-chart-legend-card .year {
    display: block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 800;
    color: var(--text-primary);
}
.rk-chart-legend-card .item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12px;
    color: var(--text-secondary);
    margin-bottom: 6px;
}
.rk-chart-legend-card .item:last-child { margin-bottom: 0; }
.rk-chart-legend-card .dot {
    display: inline-block;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    margin-right: 7px;
    vertical-align: middle;
}
.rk-chart-legend-card .dot.hire { background: #1b8a7a; }
.rk-chart-legend-card .dot.exit { background: #ef4444; }
.rk-chart-legend-card .dot.headcount { background: #0f172a; }
.rk-chart-legend-card strong {
    color: var(--text-primary);
    font-weight: 800;
}
.rk-year-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.rk-year-table th, .rk-year-table td {
    padding: 12px 10px;
    border-bottom: 1px solid var(--border);
    text-align: left;
    vertical-align: middle;
}
.rk-year-table th {
    font-size: 10.5px;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--text-muted);
}
.rk-year-table tbody tr:last-child td { border-bottom: none; }
.rk-year-table .year {
    font-weight: 800;
    color: var(--text-primary);
}
.rk-balance {
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:4px 10px;
    border-radius:999px;
    font-size:11.5px;
    font-weight:700;
}
.rk-balance.pos { background:#ecfdf3; color:#15803d; border:1px solid #bbf7d0; }
.rk-balance.neg { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
.rk-retention {
    width: 100%;
    height: 8px;
    border-radius: 999px;
    background: #e2e8f0;
    overflow: hidden;
    margin-top: 6px;
}
.rk-retention > span {
    display:block;
    height:100%;
    border-radius:999px;
    background: linear-gradient(90deg, #0f766e 0%, #14b8a6 100%);
}
.rk-insight-list {
    display:grid;
    gap:12px;
}
.rk-insight {
    padding: 14px 14px 12px;
    border-radius: 18px;
    border: 1px solid #e2e8f0;
    background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
}
.rk-insight .title {
    display:block;
    margin-bottom:4px;
    font-size:12px;
    letter-spacing:.06em;
    text-transform:uppercase;
    color:#64748b;
    font-weight:700;
}
.rk-insight .value {
    display:block;
    font-size:20px;
    font-weight:800;
    color:#0f172a;
    margin-bottom:4px;
}
.rk-insight .desc {
    display:block;
    font-size:12.5px;
    line-height:1.6;
    color:#475569;
}
.rk-footnote {
    margin-top: 14px;
    font-size: 12px;
    color: var(--text-muted);
    line-height: 1.6;
}
.rk-division-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(280px, .85fr);
    gap: 18px;
    align-items: center;
}
.rk-division-stack {
    display: grid;
    gap: 18px;
}
.rk-division-chart-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(260px, .85fr);
    gap: 18px;
    align-items: start;
}
.rk-division-year-panels {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
}
.rk-division-year-card {
    padding: 12px 12px 10px;
    border-radius: 16px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
}
.rk-division-year-card .year {
    display: block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 800;
    color: var(--text-primary);
}
.rk-division-year-card .item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: 12px;
    color: var(--text-secondary);
    margin-bottom: 6px;
}
.rk-division-year-card .item:last-child { margin-bottom: 0; }
.rk-division-legend {
    display: grid;
    gap: 12px;
}
.rk-division-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
}
.rk-division-item .meta {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}
.rk-division-item .dot {
    width: 11px;
    height: 11px;
    border-radius: 50%;
    flex-shrink: 0;
}
.rk-division-item .name {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
}
.rk-division-item .count {
    font-size: 20px;
    font-weight: 800;
    color: var(--text-primary);
    white-space: nowrap;
}
.rk-division-item .count small {
    display: block;
    margin-top: 2px;
    font-size: 11px;
    font-weight: 700;
    color: var(--text-muted);
    text-align: right;
}
.rk-detail-panel { margin-top: 20px; }
.rk-accordion { display: grid; gap: 12px; }
.rk-acc-item { border: 1px solid var(--border); border-radius: 18px; background: var(--bg-white); overflow: hidden; }
.rk-acc-item summary {
    list-style: none;
    cursor: pointer;
    padding: 16px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    font-weight: 700;
    color: var(--text-primary);
}
.rk-acc-item summary::-webkit-details-marker { display: none; }
.rk-acc-meta {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    font-size: 12px;
    color: var(--text-secondary);
}
.rk-acc-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    background: #f8fafc;
    border: 1px solid #dbe4ee;
}
.rk-acc-body {
    padding: 0 18px 18px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
.rk-list-card {
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    background: #fff;
}
.rk-list-head {
    padding: 12px 14px;
    background: #f8fafc;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
    font-weight: 800;
    color: var(--text-primary);
}
.rk-list-empty {
    padding: 14px;
    font-size: 12.5px;
    color: var(--text-muted);
}
.rk-person-list {
    max-height: 300px;
    overflow: auto;
}
.rk-person {
    padding: 12px 14px;
    border-bottom: 1px solid var(--border);
}
.rk-person:last-child { border-bottom: none; }
.rk-person .name {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 4px;
}
.rk-person .meta {
    display: block;
    font-size: 12px;
    color: var(--text-secondary);
    line-height: 1.55;
}
.rk-source-tag {
    display: inline-flex;
    align-items: center;
    margin-top: 6px;
    padding: 3px 8px;
    border-radius: 999px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    color: #c2410c;
    font-size: 11px;
    font-weight: 700;
}
@media (max-width: 1100px) {
    .rk-hero-grid,
    .rk-layout,
    .rk-stat-grid,
    .rk-chart-legend-grid,
    .rk-division-grid,
    .rk-division-chart-layout,
    .rk-division-year-panels {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 720px) {
    .rk-snapshot {
        grid-template-columns: 1fr;
    }
    .rk-acc-body {
        grid-template-columns: 1fr;
    }
}
@endverbatim
</style>
@endpush

<div class="rk-wrap">
    <div class="rk-hero">
        <div class="rk-hero-grid">
            <div>
                <h3>{{ $rk_t('Kinerja Rekrutmen dan Total Tenaga Kerja', 'Recruitment Performance and Workforce Total') }}</h3>
                    <p>{{ $rk_t('Ringkasan ini menampilkan performa rekrutmen untuk tahun 2023, 2024, 2025, hingga data terkini tahun 2026. Fokus utamanya adalah jumlah karyawan masuk, jumlah karyawan keluar, pertumbuhan bersih, dan headcount yang aktif.', 'This summary shows recruitment performance for 2023, 2024, 2025, through the latest 2026 data. The main focus is total hires, total exits, net growth, and active headcount.') }}</p>
            </div>
            <div class="rk-lang-toggle" aria-label="{{ $rk_t('Pilih bahasa', 'Choose language') }}">
                <a href="{{ $rkLangIdUrl }}" class="{{ $rkLang === 'id' ? 'active' : '' }}">ID</a>
                <span class="sep">/</span>
                <a href="{{ $rkLangEnUrl }}" class="{{ $rkLang === 'en' ? 'active' : '' }}">EN</a>
            </div>
            <div class="rk-snapshot">
                <div class="rk-snapshot-card">
                    <span class="label">{{ $rk_t('Tenaga Kerja Terkini', 'Current Workforce') }}</span>
                    <span class="value">{{ $rk_fmt_int($activeNow) }}</span>
                    <span class="hint">{{ $rk_t('Jumlah tenaga kerja aktif per ', 'Active workforce as of ') }}{{ $rk_fmt_date($today) }}</span>
                </div>
                <div class="rk-snapshot-card">
                    <span class="label">{{ $rk_t('Rekrutmen ', 'Recruitment ') }}{{ $currentYear }}</span>
                    <span class="value">{{ $rk_fmt_int($currentYearHires) }}</span>
                    <span class="hint">{{ $rk_fmt_int($currentYearExits) }} {{ $rk_t('terminasi pada tahun yang sama', 'terminations in the same year') }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="rk-stat-grid">
        <div class="rk-stat-card">
            <span class="eyebrow">{{ $rk_t('Tahun Rekrutmen Tertinggi', 'Highest Recruitment Year') }}</span>
            <span class="num">{{ (string) ($bestYear['year'] ?? '-') }}</span>
            <span class="sub">{{ $rk_fmt_int($bestYear['hires'] ?? 0) }} {{ $rk_t('tenaga kerja masuk pada tahun tersebut.', 'workers joined in that year.') }}</span>
        </div>
        <div class="rk-stat-card">
                    <span class="eyebrow">{{ $rk_t('Headcount Tertinggi', 'Highest Headcount') }}</span>
                    <span class="num">{{ $rk_fmt_int($highestHeadcountYear['headcount'] ?? 0) }}</span>
                    <span class="sub">{{ $rk_t('Tercapai pada akhir tahun ', 'Reached at the end of ') }}{{ (string) ($highestHeadcountYear['year'] ?? '-') }}.</span>
                </div>
                <div class="rk-stat-card">
                    <span class="eyebrow">{{ $rk_t('Puncak Rekrutmen Bulanan', 'Peak Monthly Recruitment') }}</span>
                    <span class="num">{{ $rk_fmt_int($bestMonthlyRecruitment['hires'] ?? 0) }}</span>
                    <span class="sub">{{ $rk_t('Terjadi pada ', 'Occurred in ') }}{{ (string) ($bestMonthlyRecruitment['month'] ?? '-') }}.</span>
                </div>
                <div class="rk-stat-card">
                    <span class="eyebrow">{{ $rk_t('Join Terbaru', 'Latest Join') }}</span>
                    <span class="num" style="font-size:22px;">{{ trim((string) ($latestJoin['nama'] ?? '-')) ?: '-' }}</span>
                    <span class="sub">{{ !empty($latestJoin['joined_date']) ? date('d/m/Y', strtotime($latestJoin['joined_date'])) : $rk_t('Belum ada data', 'No data yet') }}</span>
                </div>
            </div>

    <div class="rk-layout">
        <div class="rk-panel">
            <div class="rk-panel-head">
                <div>
                    <h4>{{ $rk_t('Perbandingan Rekrutmen vs Terminasi', 'Recruitment vs Termination Comparison') }}</h4>
                    <p>{{ $rk_t('Membantu melihat keseimbangan tenaga kerja setiap tahun.', 'Helps show workforce balance each year.') }}</p>
                </div>
                <span class="rk-chip">2023-2026</span>
            </div>
            <div class="rk-chart-box">
                <canvas id="rkYearlyChart"></canvas>
            </div>
            <div class="rk-chart-legend-grid">
                @foreach($yearly as $item)
                <div class="rk-chart-legend-card">
                    <span class="year">{{ (string) $item['year'] }}</span>
                    <div class="item">
                        <span><span class="dot hire"></span>{{ $rk_t('Rekrutmen', 'Recruitment') }}</span>
                        <strong>{{ $rk_fmt_int($item['hires']) }}</strong>
                    </div>
                    <div class="item">
                        <span><span class="dot exit"></span>{{ $rk_t('Terminasi', 'Termination') }}</span>
                        <strong>{{ $rk_fmt_int($item['exits']) }}</strong>
                    </div>
                    <div class="item">
                        <span><span class="dot headcount"></span>{{ $rk_t('Headcount', 'Headcount') }}</span>
                        <strong>{{ $rk_fmt_int($item['headcount']) }}</strong>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <div class="rk-panel">
            <div class="rk-panel-head">
                <div>
                    <h4>{{ $rk_t('Insight Cepat', 'Quick Insights') }}</h4>
                    <p>{{ $rk_t('Highlight paling penting untuk dibaca cepat.', 'The most important highlights to read quickly.') }}</p>
                </div>
            </div>
            <div class="rk-insight-list">
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Headcount Terkini', 'Current Headcount') }}</span>
                    <span class="value">{{ $rk_fmt_int($activeNow) }} {{ $rk_t('Orang', 'People') }}</span>
                    <span class="desc">{{ $rk_t('Ini adalah jumlah tenaga kerja aktif saat ini berdasarkan tanggal join dan data terminasi yang tersedia.', 'This is the current active workforce based on join dates and available termination data.') }}</span>
                </div>
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Pertumbuhan Bersih 2025', 'Net Growth 2025') }}</span>
                    <span class="value">{{ ($yearly[2025]['net'] >= 0 ? '+' : '') . $rk_fmt_int($yearly[2025]['net']) }}</span>
                    <span class="desc">{{ $rk_fmt_int($yearly[2025]['hires']) }} {{ $rk_t('rekrutmen dibanding', 'recruitments compared with') }} {{ $rk_fmt_int($yearly[2025]['exits']) }} {{ $rk_t('terminasi selama 2025.', 'terminations during 2025.') }}</span>
                </div>
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Rasio Retensi Rekrutmen', 'Recruitment Retention Ratio') }}</span>
                    <span class="value">{{ $rk_fmt_pct($yearly[2026]['retention']) }}</span>
                    <span class="desc">{{ $rk_t('Menggambarkan proporsi pertumbuhan bersih terhadap total tenaga kerja yang direkrut pada tahun 2026.', 'Shows the proportion of net growth against total employees recruited in 2026.') }}</span>
                </div>
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Tahun Rekrutmen Tertinggi', 'Highest Recruitment Year') }}</span>
                    <span class="value">{{ (string) ($bestYear['year'] ?? '-') }}</span>
                    <span class="desc">{{ $rk_fmt_int($bestYear['hires'] ?? 0) }} {{ $rk_t('rekrutmen tercatat pada tahun tersebut, sehingga menjadi acuan utama untuk membaca puncak ekspansi tenaga kerja.', 'recruitments were recorded in that year, making it the main reference point for workforce expansion peaks.') }}</span>
                </div>
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Terminasi Tertinggi', 'Highest Termination') }}</span>
                    <span class="value">{{ (string) ($highestExitYear['year'] ?? '-') }}</span>
                    <span class="desc">{{ $rk_fmt_int($highestExitYear['exits'] ?? 0) }} {{ $rk_t('terminasi tercatat pada tahun tersebut, sehingga layak dipakai sebagai titik evaluasi retensi.', 'terminations were recorded in that year, making it a useful retention evaluation point.') }}</span>
                </div>
                <div class="rk-insight">
                    <span class="title">{{ $rk_t('Terminasi Terbaru', 'Latest Termination') }}</span>
                    <span class="value" style="font-size:18px;">{{ trim((string) ($latestExit['nama'] ?? '-')) ?: '-' }}</span>
                    <span class="desc">{{ !empty($latestExit['termination_date']) ? $rk_t('Tanggal keluar: ', 'Exit date: ') . date('d/m/Y', strtotime($latestExit['termination_date'])) : $rk_t('Belum ada data terminasi terbaru.', 'No latest termination data yet.') }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="rk-layout">
        <div class="rk-panel">
            <div class="rk-panel-head">
                <div>
                    <h4>{{ $rk_t('Ringkasan Tahunan', 'Annual Summary') }}</h4>
                    <p>{{ $rk_t('Gambaran lengkap rekrutmen, terminasi, pertumbuhan bersih, headcount akhir tahun, dan turnover rate.', 'A complete overview of recruitment, termination, net growth, year-end headcount, and turnover rate.') }}</p>
                </div>
            </div>
            <table class="rk-year-table">
                <thead>
                    <tr>
                        <th>{{ $rk_t('Tahun', 'Year') }}</th>
                        <th>{{ $rk_t('Awal Tahun', 'Start of Year') }}</th>
                        <th>{{ $rk_t('Masuk', 'Hires') }}</th>
                        <th>{{ $rk_t('Keluar', 'Exits') }}</th>
                        <th>{{ $rk_t('Pertumbuhan', 'Growth') }}</th>
                        <th>{{ $rk_t('Akhir Tahun', 'End of Year') }}</th>
                        <th>{{ $rk_t('Retensi', 'Retention') }}</th>
                        <th>{{ $rk_t('Turnover', 'Turnover') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($yearly as $item)
                    <tr>
                        <td class="year">{{ (string) $item['year'] }}</td>
                        <td>{{ $rk_fmt_int($item['baseline']) }}</td>
                        <td>{{ $rk_fmt_int($item['hires']) }}</td>
                        <td>{{ $rk_fmt_int($item['exits']) }}</td>
                        <td>
                            <span class="rk-balance {{ $item['net'] >= 0 ? 'pos' : 'neg' }}">
                                {{ $item['net'] >= 0 ? '+' : '' }}{{ $rk_fmt_int($item['net']) }}
                            </span>
                        </td>
                        <td>{{ $rk_fmt_int($item['headcount']) }}</td>
                        <td>
                            {{ $rk_fmt_pct($item['retention']) }}
                            <div class="rk-retention"><span style="width: {{ max(0, min(100, $item['retention'])) }}%"></span></div>
                        </td>
                        <td>{{ $rk_fmt_pct($item['turnover']) }}</td>
                    </tr>
                    @endforeach
                    <tr>
                        <td class="year">{{ $rk_t('Terkini', 'Current') }}</td>
                        <td colspan="5">{{ $rk_t('Snapshot per ', 'Snapshot as of ') }}{{ $rk_fmt_date($today) }}</td>
                        <td>{{ $rk_fmt_int($activeNow) }}</td>
                        <td>{{ $rk_t('Aktif', 'Active') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="rk-panel">
            <div class="rk-panel-head">
                <div>
                    <h4>{{ $rk_t('Tren Rekrutmen Bulanan', 'Monthly Recruitment Trend') }}</h4>
                    <p>{{ $rk_t('Pergerakan tenaga kerja bulanan dengan perbandingan join, terminasi, dan saldo bersih per bulan.', 'Monthly workforce movement comparing joins, terminations, and net balance per month.') }}</p>
                </div>
                <span class="rk-chip">{{ $rk_t('Per Bulan', 'By Month') }}</span>
            </div>
            <div class="rk-mini-chart">
                <canvas id="rkMonthlyChart"></canvas>
            </div>
            @if(!empty($manualExitNamesByYear[2023]))
            <div class="rk-footnote" style="margin-top:10px;color:#475569;">
                {{ $rk_t('Penyesuaian manual 2023 yang belum tercatat di database:', 'Manual 2023 adjustments not yet recorded in the database:') }}
                <strong>{{ implode(', ', $manualExitNamesByYear[2023]) }}</strong>.
                {{ $rk_t('Penyesuaian ini dibaca dari tabel database manual terpisah agar aman dan tidak mengubah tabel terminasi HRMS utama.', 'These adjustments are read from a separate manual database table so they remain safe and do not alter the main HRMS termination table.') }}
            </div>
            @endif
        </div>
    </div>

    <div class="rk-panel rk-detail-panel">
        <div class="rk-panel-head">
            <div>
                <h4>{{ $rk_t('Expand Detail per Tahun', 'Expand Detail by Year') }}</h4>
                <p>{{ $rk_t('Klik setiap tahun untuk melihat siapa saja yang termasuk ke dalam diagram rekrutmen dan terminasi, beserta tanggal masuk, tanggal keluar, dan masa kerjanya.', 'Click each year to see who is included in the recruitment and termination charts, along with join date, exit date, and tenure.') }}</p>
            </div>
        </div>
        <div class="rk-accordion">
            @foreach($years as $year)
            @php
                $hireItems = $yearlyDetails[$year]['hires'];
                $exitItems = $yearlyDetails[$year]['exits'];
            @endphp
            <details class="rk-acc-item">
                <summary>
                    <span>{{ $rk_t('Detail Tahun ', 'Year Detail ') }}{{ (string) $year }}</span>
                    <span class="rk-acc-meta">
                        <span class="rk-acc-pill">{{ $rk_t('Masuk', 'Hires') }}: {{ $rk_fmt_int(count($hireItems)) }}</span>
                        <span class="rk-acc-pill">{{ $rk_t('Keluar', 'Exits') }}: {{ $rk_fmt_int(count($exitItems)) }}</span>
                    </span>
                </summary>
                <div class="rk-acc-body">
                    <div class="rk-list-card">
                        <div class="rk-list-head">{{ $rk_t('Daftar Rekrutmen', 'Recruitment List') }}</div>
                        @if(empty($hireItems))
                        <div class="rk-list-empty">{{ $rk_t('Tidak ada data rekrutmen pada tahun ini.', 'No recruitment data for this year.') }}</div>
                        @else
                        <div class="rk-person-list">
                            @foreach($hireItems as $person)
                            <div class="rk-person">
                                <span class="name">{{ $person['employee_name'] ?: '-' }}</span>
                                <span class="meta">
                                    {{ $rk_t('Kode', 'Code') }}: {{ $person['employee_code'] ?: '-' }}<br>
                                    {{ $rk_t('Tanggal masuk', 'Join date') }}: {{ $rk_fmt_date($person['joined_date'] ?? '') }}<br>
                                    {{ $rk_t('Masa kerja sampai hari ini', 'Tenure until today') }}: {{ $rk_tenure_text($person['joined_date'] ?? '', $today) }}
                                </span>
                            </div>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    <div class="rk-list-card">
                        <div class="rk-list-head">{{ $rk_t('Daftar Terminasi / Pengunduran Diri', 'Termination / Resignation List') }}</div>
                        @if(empty($exitItems))
                        <div class="rk-list-empty">{{ $rk_t('Tidak ada data terminasi pada tahun ini.', 'No termination data for this year.') }}</div>
                        @else
                        <div class="rk-person-list">
                            @foreach($exitItems as $person)
                            <div class="rk-person">
                                <span class="name">{{ $person['employee_name'] ?: '-' }}</span>
                                <span class="meta">
                                    {{ $rk_t('Kode', 'Code') }}: {{ $person['employee_code'] ?: '-' }}<br>
                                    {{ $rk_t('Tanggal masuk', 'Join date') }}: {{ $rk_fmt_date($person['joined_date'] ?? '') }}<br>
                                    {{ $rk_t('Tanggal keluar', 'Exit date') }}: {{ $rk_fmt_date($person['resignation_date'] ?? '') }}<br>
                                    {{ $rk_t('Masa kerja', 'Tenure') }}: {{ $rk_tenure_text($person['joined_date'] ?? '', $person['resignation_date'] ?? '') }}
                                </span>
                                @if(($person['source'] ?? '') === 'manual')
                                <span class="rk-source-tag">{{ $rk_t('Histori Manual', 'Manual History') }}</span>
                                @endif
                            </div>
                            @endforeach
                        </div>
                        @endif
                    </div>
                </div>
            </details>
            @endforeach
        </div>
    </div>

    <div class="rk-panel rk-detail-panel">
        <div class="rk-panel-head">
            <div>
                <h4>{{ $rk_t('Headcount per Divisi', 'Headcount by Division') }}</h4>
                <p>{{ $rk_t('Grafik ini merangkum seluruh sub-unit ke dalam 3 divisi utama tanpa menampilkan rincian sub-unit satu per satu.', 'This chart summarizes all descendant sub-units into 3 main divisions without listing every sub-unit individually.') }}</p>
            </div>
            <span class="rk-chip">{{ $rk_t('Aktif Saat Ini', 'Currently Active') }}</span>
        </div>
        <div class="rk-division-grid">
            <div class="rk-mini-chart">
                <canvas id="rkDivisionChart"></canvas>
            </div>
            <div class="rk-division-legend">
                @foreach($divisionChartSeries as $divisionItem)
                <div class="rk-division-item">
                    <div class="meta">
                        <span class="dot" style="background: {{ $divisionItem['color'] }}"></span>
                        <span class="name">{{ $divisionItem['label'] }}</span>
                    </div>
                    <span class="count">
                        {{ $rk_fmt_int($divisionItem['value']) }}
                        <small>{{ str_replace('.', ',', number_format((float) ($divisionItem['percent'] ?? 0), 1)) }}%</small>
                    </span>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="rk-panel rk-detail-panel">
        <div class="rk-panel-head">
            <div>
                <h4>{{ $rk_t('Perbandingan Rekrutmen vs Terminasi per Divisi', 'Recruitment vs Termination Comparison by Division') }}</h4>
                <p>{{ $rk_t('Grafik di bawah menampilkan 3 divisi utama dengan format yang sama seperti grafik global: rekrutmen, terminasi, dan headcount akhir tahun untuk 2023-2026.', 'The charts below display the 3 main divisions in the same format as the global chart: recruitment, termination, and year-end headcount for 2023-2026.') }}</p>
            </div>
            <span class="rk-chip">{{ $rk_t('Per Divisi', 'By Division') }}</span>
        </div>
        <div class="rk-division-stack">
            @foreach($divisionYearlySeries as $divisionPanel)
            @php
                $divisionBestHire = null;
                $divisionBestExit = null;
                $divisionBestHeadcount = null;
                foreach (($divisionPanel['cards'] ?? []) as $divisionCard) {
                    if ($divisionBestHire === null || (int) $divisionCard['hires'] > (int) $divisionBestHire['hires']) {
                        $divisionBestHire = $divisionCard;
                    }
                    if ($divisionBestExit === null || (int) $divisionCard['exits'] > (int) $divisionBestExit['exits']) {
                        $divisionBestExit = $divisionCard;
                    }
                    if ($divisionBestHeadcount === null || (int) $divisionCard['headcount'] > (int) $divisionBestHeadcount['headcount']) {
                        $divisionBestHeadcount = $divisionCard;
                    }
                }
            @endphp
            <div class="rk-panel" style="padding:18px;">
                <div class="rk-panel-head">
                    <div>
                        <h4>{{ $divisionPanel['label'] }}</h4>
                        <p>{{ $rk_t('Perbandingan rekrutmen, terminasi, dan headcount akhir tahun untuk divisi ini.', 'Recruitment, termination, and year-end headcount comparison for this division.') }}</p>
                    </div>
                    <span class="rk-chip">2023-2026</span>
                </div>
                <div class="rk-division-chart-layout">
                    <div class="rk-chart-box">
                        <canvas id="rkDivisionYearlyChart-{{ $divisionPanel['slug'] }}"></canvas>
                    </div>
                    <div>
                        <div class="rk-panel-head" style="margin-bottom:12px;">
                            <div>
                                <h4>{{ $rk_t('Insight Cepat', 'Quick Insights') }}</h4>
                                <p>{{ $rk_t('Highlight paling penting untuk dibaca cepat.', 'The most important highlights to read quickly.') }}</p>
                            </div>
                        </div>
                        <div class="rk-insight-list">
                            <div class="rk-insight">
                                <span class="title">{{ $rk_t('Tahun Rekrutmen Tertinggi', 'Highest Recruitment Year') }}</span>
                                <span class="value">{{ (string) ($divisionBestHire['year'] ?? '-') }}</span>
                                <span class="desc">{{ $rk_fmt_int($divisionBestHire['hires'] ?? 0) }} {{ $rk_t('rekrutmen tercatat pada tahun tersebut.', 'recruitments were recorded in that year.') }}</span>
                            </div>
                            <div class="rk-insight">
                                <span class="title">{{ $rk_t('Terminasi Tertinggi', 'Highest Termination') }}</span>
                                <span class="value">{{ (string) ($divisionBestExit['year'] ?? '-') }}</span>
                                <span class="desc">{{ $rk_fmt_int($divisionBestExit['exits'] ?? 0) }} {{ $rk_t('terminasi tercatat pada tahun tersebut.', 'terminations were recorded in that year.') }}</span>
                            </div>
                            <div class="rk-insight">
                                <span class="title">{{ $rk_t('Headcount Tertinggi', 'Highest Headcount') }}</span>
                                <span class="value">{{ $rk_fmt_int($divisionBestHeadcount['headcount'] ?? 0) }}</span>
                                <span class="desc">{{ $rk_t('Tercapai pada akhir tahun ', 'Reached at the end of ') }}{{ (string) ($divisionBestHeadcount['year'] ?? '-') }}.</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="rk-division-year-panels">
                    @foreach($divisionPanel['cards'] as $divisionYearCard)
                    <div class="rk-division-year-card">
                        <span class="year">{{ (string) $divisionYearCard['year'] }}</span>
                        <div class="item">
                            <span><span class="dot hire"></span>{{ $rk_t('Rekrutmen', 'Recruitment') }}</span>
                            <strong>{{ $rk_fmt_int($divisionYearCard['hires']) }}</strong>
                        </div>
                        <div class="item">
                            <span><span class="dot exit"></span>{{ $rk_t('Terminasi', 'Termination') }}</span>
                            <strong>{{ $rk_fmt_int($divisionYearCard['exits']) }}</strong>
                        </div>
                        <div class="item">
                            <span><span class="dot headcount"></span>{{ $rk_t('Headcount', 'Headcount') }}</span>
                            <strong>{{ $rk_fmt_int($divisionYearCard['headcount']) }}</strong>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
    </div>
@php
$divisionYearlyChartMap = [];
foreach ($divisionYearlySeries as $divisionPanel) {
    $divisionYearlyChartMap[] = [
        'canvasId' => 'rkDivisionYearlyChart-' . $divisionPanel['slug'],
        'label' => $divisionPanel['label'],
        'years' => $hireLabels,
        'hires' => $divisionPanel['hires'],
        'exits' => $divisionPanel['exits'],
        'headcounts' => $divisionPanel['headcounts'],
    ];
}
@endphp
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(() => {
    if (typeof Chart === 'undefined') return;

    const rkLabels = {!! \Illuminate\Support\Js::encode($hireLabels) !!};
    const rkHires = {!! \Illuminate\Support\Js::encode($hireSeries) !!};
    const rkExits = {!! \Illuminate\Support\Js::encode($exitSeries) !!};
    const rkHeadcount = {!! \Illuminate\Support\Js::encode($headcountSeries) !!};
    const rkMonthlyLabels = {!! \Illuminate\Support\Js::encode($topMonthsLabels) !!};
    const rkMonthlyHires = {!! \Illuminate\Support\Js::encode($topMonthsHires) !!};
    const rkMonthlyExits = {!! \Illuminate\Support\Js::encode($topMonthsExits) !!};
    const rkMonthlyNet = {!! \Illuminate\Support\Js::encode($monthlyNetSeries) !!};
    const rkDivisionLabels = {!! \Illuminate\Support\Js::encode($divisionChartLabels) !!};
    const rkDivisionSeries = {!! \Illuminate\Support\Js::encode(array_column($divisionChartSeries, 'value')) !!};
    const rkDivisionColors = {!! \Illuminate\Support\Js::encode(array_column($divisionChartSeries, 'color')) !!};
    const rkDivisionPercents = {!! \Illuminate\Support\Js::encode(array_column($divisionChartSeries, 'percent')) !!};
    const rkDivisionYearlyCharts = {!! \Illuminate\Support\Js::encode($divisionYearlyChartMap) !!};
    const rkI18n = {!! \Illuminate\Support\Js::encode([
        'yearlyHire' => $rk_t('Rekrutmen', 'Recruitment'),
        'yearlyExit' => $rk_t('Terminasi', 'Termination'),
        'yearlyHeadcount' => $rk_t('Headcount Akhir Tahun', 'Year-End Headcount'),
        'monthlyHire' => $rk_t('Join', 'Join'),
        'monthlyExit' => $rk_t('Terminasi', 'Termination'),
        'monthlyNet' => $rk_t('Saldo Bersih', 'Net Balance'),
        'divisionHeadcount' => $rk_t('Tenaga Kerja Aktif', 'Active Workforce'),
        'divisionRecruitment' => $rk_t('Rekrutmen', 'Recruitment'),
        'divisionTermination' => $rk_t('Terminasi', 'Termination'),
        'people' => $rk_t('orang', 'people'),
    ]) !!};

    const yearlyCtx = document.getElementById('rkYearlyChart');
    if (yearlyCtx) {
        new Chart(yearlyCtx, {
            type: 'bar',
            data: {
                labels: rkLabels,
                datasets: [
                    {
                        label: rkI18n.yearlyHire,
                        data: rkHires,
                        backgroundColor: '#1b8a7a',
                        borderRadius: 10,
                        maxBarThickness: 36
                    },
                    {
                        label: rkI18n.yearlyExit,
                        data: rkExits,
                        backgroundColor: '#ef4444',
                        borderRadius: 10,
                        maxBarThickness: 36
                    },
                    {
                        type: 'line',
                        label: rkI18n.yearlyHeadcount,
                        data: rkHeadcount,
                        borderColor: '#0f172a',
                        backgroundColor: '#0f172a',
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 5,
                        tension: .35,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            color: '#334155',
                            font: { size: 12, weight: '600' }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { color: 'rgba(148,163,184,.18)' }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { display: false }
                    },
                    x: {
                        ticks: { color: '#475569' },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    const monthlyCtx = document.getElementById('rkMonthlyChart');
    if (monthlyCtx) {
        new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: rkMonthlyLabels,
                datasets: [
                    {
                        label: rkI18n.monthlyHire,
                        data: rkMonthlyHires,
                        backgroundColor: 'rgba(27,138,122,.78)',
                        borderRadius: 6,
                        maxBarThickness: 14
                    },
                    {
                        label: rkI18n.monthlyExit,
                        data: rkMonthlyExits,
                        backgroundColor: 'rgba(239,68,68,.72)',
                        borderRadius: 6,
                        maxBarThickness: 14
                    },
                    {
                        type: 'line',
                        label: rkI18n.monthlyNet,
                        data: rkMonthlyNet,
                        borderColor: '#e7b10a',
                        backgroundColor: '#e7b10a',
                        borderWidth: 2,
                        pointRadius: 0,
                        tension: .3,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            color: '#334155',
                            font: { size: 12, weight: '600' }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { color: 'rgba(148,163,184,.18)' }
                    },
                    y1: {
                        position: 'right',
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { display: false }
                    },
                    x: {
                        ticks: {
                            color: '#64748b',
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: 8
                        },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    const divisionCtx = document.getElementById('rkDivisionChart');
    if (divisionCtx) {
        new Chart(divisionCtx, {
            type: 'bar',
            data: {
                labels: rkDivisionLabels,
                datasets: [{
                    label: rkI18n.divisionHeadcount,
                    data: rkDivisionSeries,
                    backgroundColor: rkDivisionColors,
                    borderRadius: 10,
                    maxBarThickness: 42
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const index = context.dataIndex ?? 0;
                                const value = context.parsed.y ?? 0;
                                const percent = rkDivisionPercents[index] ?? 0;
                                return `${value} ${rkI18n.people} (${percent}%)`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { color: 'rgba(148,163,184,.18)' }
                    },
                    x: {
                        ticks: { color: '#475569', maxRotation: 0 },
                        grid: { display: false }
                    }
                }
            }
        });
    }

    rkDivisionYearlyCharts.forEach(function(chartItem) {
        const canvas = document.getElementById(chartItem.canvasId);
        if (!canvas) return;
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: chartItem.years,
                datasets: [
                    {
                        label: rkI18n.divisionRecruitment,
                        data: chartItem.hires,
                        backgroundColor: '#1b8a7a',
                        borderRadius: 10,
                        maxBarThickness: 36
                    },
                    {
                        label: rkI18n.divisionTermination,
                        data: chartItem.exits,
                        backgroundColor: '#ef4444',
                        borderRadius: 10,
                        maxBarThickness: 36
                    },
                    {
                        type: 'line',
                        label: rkI18n.yearlyHeadcount,
                        data: chartItem.headcounts,
                        borderColor: '#0f172a',
                        backgroundColor: '#0f172a',
                        borderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 5,
                        tension: .35,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            color: '#334155',
                            font: { size: 12, weight: '600' }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { color: 'rgba(148,163,184,.18)' }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        ticks: { color: '#64748b', precision: 0 },
                        grid: { display: false }
                    },
                    x: {
                        ticks: { color: '#475569' },
                        grid: { display: false }
                    }
                }
            }
        });
    });
})();
</script>
@endpush
