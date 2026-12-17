{{--
    Sel "Object" satu baris biaya (konsep Object): Office / Project / Support.

    Variabel:
      $key       kunci baris ('__KEY__' di cetakan)
      $row       data baris (boleh kosong)
      $branches  [{id, label}] · $projects [{id, label}]

    Hanya kontrol sesuai jenis yang dikirim: yang lain dinonaktifkan oleh
    item-rows-script. Sisa dana tidak ditampilkan ke pemohon (dana terhubung,
    bukan ditampilkan).
--}}
@php
    // A new row starts without a type, so the requester decides between the three instead of keeping a default.
    $type = $row['cost_center_type'] ?? (!empty($row['branch_id']) ? 'branch' : '');
    $base = 'w-full px-2 py-1.5 border border-gray-300 rounded text-sm focus:outline-none focus:ring-1 focus:ring-red-800';
@endphp
<div class="js-object-cell space-y-1.5">
    <select name="items[{{ $key }}][cost_center_type]" class="js-object-type {{ $base }}" aria-label="Object type" required>
        <option value="" @selected($type === '')>- what is it for? -</option>
        <option value="branch" @selected($type === 'branch')>Office (branch)</option>
        <option value="project" @selected($type === 'project')>Project</option>
        <option value="support" @selected($type === 'support')>Support (ticket)</option>
    </select>
    <p class="js-type-hint text-[11px] text-gray-400" @if($type !== '') hidden @endif>Office is open to everyone. Project and Support list only yours.</p>

    <div data-for="branch" @if($type !== 'branch') hidden @endif>
        <select name="items[{{ $key }}][branch_id]" data-searchable="true" data-search-placeholder="Search office…" class="js-object-target {{ $base }}">
            <option value="">- choose an office -</option>
            @foreach($branches as $branch)
                <option value="{{ $branch['id'] }}" data-io="{{ $branch['io'] ?? '' }}" @selected((string) ($row['branch_id'] ?? '') === (string) $branch['id'])>{{ $branch['label'] }}</option>
            @endforeach
        </select>
        @if(empty($branches) || count($branches) === 0)
            <p class="text-[11px] text-amber-700 mt-1">No office is available yet. Ask HR to add a branch.</p>
        @endif
    </div>

    <div data-for="project" hidden>
        <select name="items[{{ $key }}][delivery_project_id]" data-searchable="true" data-search-placeholder="Search project…" class="js-object-target js-project {{ $base }}">
            <option value="">- choose a project -</option>
            @foreach($projects as $project)
                <option value="{{ $project['id'] }}" data-io="{{ $project['io'] ?? '' }}" @selected((string) ($row['delivery_project_id'] ?? '') === (string) $project['id'])>{{ $project['label'] }}</option>
            @endforeach
        </select>
        @if(count($projects) === 0)
            <p class="text-[11px] text-amber-700 mt-1">No project to choose. Only projects you work on are listed.</p>
        @endif
    </div>

    {{-- Tiket dari master tiket (menu Ticket). Kotak dibuka: tiket terbaru tampil; mengetik: dicari pada nomor dan deskripsi. --}}
    <div data-for="support" hidden class="relative">
        <input type="text" class="js-ticket-input js-object-target {{ $base }}" autocomplete="off" maxlength="50"
               role="combobox" aria-expanded="false" aria-autocomplete="list"
               placeholder="Search ticket number or description" value="{{ $row['ticket_label'] ?? '' }}" aria-label="Support ticket">
        <input type="hidden" name="items[{{ $key }}][ticket_id]" class="js-ticket-id" value="{{ $row['ticket_id'] ?? '' }}"
               data-io="{{ !empty($row['ticket_id']) ? app(\App\Services\ObjectFund\ObjectIoResolver::class)->forTickets([(int) $row['ticket_id']])->first() : '' }}">
        <div class="js-ticket-panel absolute z-50 left-0 right-0 mt-1 max-h-64 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg text-sm" role="listbox" hidden></div>
        <p class="text-[11px] text-gray-400 mt-1">Choose from the list. Tickets come from the Ticket menu.</p>
    </div>
    {{-- Muncul hanya bila project atau tiket ini punya kategori dana. Pembungkusnya yang disembunyikan:
         skrip select-enhance membungkus <select> dengan tombol sendiri, jadi atribut hidden pada select tidak cukup. --}}
    <div class="js-category-wrap" hidden>
        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Fund category</label>
        <p class="text-[11px] text-gray-400 mb-1">Required when this fund is split only into named categories; otherwise optional.</p>
        <select name="items[{{ $key }}][fund_category]" class="js-category {{ $base }}" data-selected="{{ $row['fund_category'] ?? '' }}" aria-label="Fund category">
            <option value="">- none -</option>
        </select>
    </div>
</div>
