<section class="hc-panel hc-group">
    <div class="hc-group-heading">
        <div>
            <h3>{{ $card['label'] }}</h3>
            @if($card['subtitle'])
                <p>{{ $card['subtitle'] }}</p>
            @endif
        </div>
        <div class="hc-group-count">
            <strong>{{ $card['count'] }} karyawan</strong>
            <span>{{ number_format($card['percent'], 1, ',', '.') }}%</span>
        </div>
    </div>
    <div class="hc-progress" aria-hidden="true"><span style="width: {{ $card['percent'] }}%"></span></div>
    @if($card['employees'])
        @include('hr-general.headcount.people', ['employees' => $card['employees'], 'showSubunit' => $showSubunit])
    @else
        <p class="hc-empty">Belum ada karyawan aktif pada kategori ini.</p>
    @endif
</section>
