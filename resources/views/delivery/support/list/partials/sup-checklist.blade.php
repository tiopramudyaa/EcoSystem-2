{{-- Filter checklist ala Excel: pencarian opsi, (Select All), checkbox per nilai, Apply / Clear.
     $key     : key filter (sama dengan data-* pada baris tabel)
     $options : array nilai => label. Nilai harus sama dengan atribut data-* baris.
     $blanks  : true bila ada baris yang kosong di kolom ini (menampilkan "(Blanks)") --}}
<div class="sup-check" data-key="{{ $key }}">
    <input type="text" class="sup-panel-input sup-check-search" placeholder="Search..." autocomplete="off"
           oninput="supCheckSearch('{{ $key }}', this.value)">
    <div class="sup-check-list">
        <label class="sup-check-item">
            <input type="checkbox" class="sup-check-all" checked onchange="supCheckAll('{{ $key }}', this.checked)">
            <span>(Select All)</span>
        </label>
        @foreach($options as $value => $label)
            <label class="sup-check-item" data-label="{{ mb_strtolower($label) }}">
                <input type="checkbox" class="sup-check-opt" value="{{ $value }}" checked onchange="supCheckDraft('{{ $key }}')">
                <span>{{ $label }}</span>
            </label>
        @endforeach
        @if($blanks)
            <label class="sup-check-item" data-label="(blanks)">
                <input type="checkbox" class="sup-check-opt" value="__blank__" checked onchange="supCheckDraft('{{ $key }}')">
                <span>(Blanks)</span>
            </label>
        @endif
    </div>
    <div class="flex gap-2 mt-3">
        <button type="button" class="sup-apply-btn" onclick="supCheckApply('{{ $key }}')">Apply</button>
        <button type="button" class="sup-clear-btn sup-clear-inline" onclick="supClearFilter('{{ $key }}')">Clear</button>
    </div>
</div>
