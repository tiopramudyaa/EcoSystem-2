{{-- Filter checklist ala Excel: pencarian opsi, (Select All), checkbox per nilai, Apply / Clear.
     $key     : key kolom (sama dengan data-* pada baris tabel)
     $options : daftar label unik (sudah terurut)
     $blanks  : true bila ada baris yang kosong di kolom ini
     $lower   : closure yang menghasilkan nilai pencocokan (harus sama dengan data-* baris) --}}
<div class="proj-check" data-key="{{ $key }}">
    <input type="text" class="proj-panel-input proj-check-search" placeholder="Search..." autocomplete="off"
           oninput="projCheckSearch('{{ $key }}', this.value)">
    <div class="proj-check-list">
        <label class="proj-check-item">
            <input type="checkbox" class="proj-check-all" checked onchange="projCheckAll('{{ $key }}', this.checked)">
            <span>(Select All)</span>
        </label>
        @foreach($options as $label)
            <label class="proj-check-item" data-label="{{ mb_strtolower($label) }}">
                <input type="checkbox" class="proj-check-opt" value="{{ $lower($label) }}" checked onchange="projCheckDraft('{{ $key }}')">
                <span>{{ $label }}</span>
            </label>
        @endforeach
        @if($blanks)
            <label class="proj-check-item" data-label="(blanks)">
                <input type="checkbox" class="proj-check-opt" value="__blank__" checked onchange="projCheckDraft('{{ $key }}')">
                <span>(Blanks)</span>
            </label>
        @endif
    </div>
    <div class="flex gap-2 mt-3">
        <button type="button" class="proj-apply-btn" onclick="projCheckApply('{{ $key }}')">Apply</button>
        <button type="button" class="proj-clear-btn proj-clear-inline" onclick="projClearFilter('{{ $key }}')">Clear</button>
    </div>
</div>
