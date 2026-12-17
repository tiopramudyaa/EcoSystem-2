{{--
    One column header of the timesheet table with its own search / filter and sort.

    key      panel and input name (letters only), for example Kind
    label    header text
    kind     text   a search box
             select a short list to pick one value from (options: value => label)
             range  a minimum and a maximum number (unit shown under the boxes)
    sort     the sort key this header sorts by, or null for no sorting
    min      minimum width in px
    align    left or right: which edge the panel lines up with, so it stays inside the page
--}}
@php
    $kind    = $kind ?? 'text';
    $sort    = $sort ?? null;
    $min     = $min ?? 110;
    $align   = $align ?? 'left';
    $options = $options ?? [];
    $hint    = $hint ?? '';
    $unit    = $unit ?? '';
    $placeholder = $placeholder ?? '';
@endphp
<th class="p-0 text-left whitespace-nowrap border-b border-gray-200 bg-gray-50" style="min-width:{{ $min }}px; position:relative;">
    <button type="button" onclick="toggleTsTextPanel(event,'{{ $key }}')" class="w-full flex items-center gap-1.5 px-3 py-2.5 cursor-pointer hover:bg-gray-100 transition-colors">
        <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest whitespace-nowrap">{{ $label }}</span>
        <svg class="w-3.5 h-3.5 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
        <svg id="tsColIcon_{{ $key }}" class="w-3.5 h-3.5 text-gray-300 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
        @if($sort)
            <span data-ts-sort="{{ $sort }}" onclick="event.stopPropagation(); toggleTsSort('{{ $sort }}')" title="Click to sort" class="cursor-pointer text-[10px] text-gray-300 font-bold shrink-0 ml-auto hover:text-red-500 transition-colors">⇅</span>
        @endif
    </button>
    <div id="tsTextPanel_{{ $key }}" class="hidden absolute top-full {{ $align === 'right' ? 'right-0' : 'left-0' }} mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] p-3" style="min-width:220px;">
        <label class="block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1">{{ $kind === 'select' ? 'Show only' : ($kind === 'range' ? 'Between' : 'Search ' . strtolower($label)) }}</label>
        @if($kind === 'text')
            <input type="text" id="colFilterTs{{ $key }}" data-ts-col-input placeholder="{{ $placeholder }}" oninput="applyColFilter()" onclick="event.stopPropagation()"
                   class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
        @elseif($kind === 'select')
            <input type="hidden" id="colFilterTs{{ $key }}" data-ts-col-input value="">
            <div class="flex flex-col gap-0.5" onclick="event.stopPropagation()">
                <button type="button" data-value="" onclick="pickTsColOption(this)" class="ts-col-opt is-on w-full text-left px-3 py-1.5 text-sm text-gray-600 rounded-md hover:bg-gray-50">All</button>
                @foreach($options as $value => $text)
                    <button type="button" data-value="{{ $value }}" onclick="pickTsColOption(this)" class="ts-col-opt w-full text-left px-3 py-1.5 text-sm text-gray-600 rounded-md hover:bg-gray-50">{{ $text }}</button>
                @endforeach
            </div>
        @else
            <div class="flex items-center gap-2" onclick="event.stopPropagation()">
                <input type="number" min="0" step="0.25" id="colFilterTs{{ $key }}Min" data-ts-col-input placeholder="Min" oninput="applyColFilter()"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
                <span class="text-gray-400 text-xs">to</span>
                <input type="number" min="0" step="0.25" id="colFilterTs{{ $key }}Max" data-ts-col-input placeholder="Max" oninput="applyColFilter()"
                       class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400">
            </div>
            @if($unit)<p class="text-[10px] text-gray-400 mt-1.5">{{ $unit }}</p>@endif
        @endif
        @if($hint)<p class="text-[10px] text-gray-400 mt-1.5">{{ $hint }}</p>@endif
        <div class="flex justify-end gap-2 mt-2">
            <button type="button" onclick="clearTsColPanel('{{ $key }}')" class="px-3 py-1.5 text-xs text-gray-600 border border-gray-200 rounded-md hover:bg-gray-50">Clear</button>
        </div>
    </div>
</th>
