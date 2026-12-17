{{-- A header cell that sorts a name column and searches it. The names are stored encrypted, so the search is sent as a POST and kept
     in the session instead of the address bar (the funnel pattern of the other lists, minus the GET). Expects: $label, $field (reporter|reported),
     $filters, $sortUrl, $sortMark. --}}
@php
    $popoverId = 'hf-people-' . $field;
    $active = $filters['people'] !== '' && $filters['people_in'] === $field;
    $action = route('admin.web-reports.search-people', request()->only('q', 'status', 'due', 'evidence', 'received_from', 'received_to', 'sort', 'dir'));
@endphp
<th class="px-4 py-3 {{ $thClass ?? '' }}">
    <div class="flex items-center justify-between gap-1.5">
        <a href="{{ $sortUrl }}" class="hover:text-gray-900">{{ $label }} <span class="text-gray-400">{{ $sortMark }}</span></a>
        <button type="button" data-hf-btn data-hf-target="{{ $popoverId }}" onclick="toggleHF(event, '{{ $popoverId }}')"
            class="relative p-1 rounded-md hover:bg-gray-200/70 transition-all {{ $active ? '' : 'text-gray-400 hover:text-gray-600' }}"
            @if($active) style="color: var(--primary-color);" @endif
            title="Search {{ $label }}" aria-label="Search {{ $label }}" aria-haspopup="true">
            <i class="fas fa-magnifying-glass text-[10px]"></i>
            <span class="{{ $active ? '' : 'hidden' }} absolute -top-0.5 -right-0.5 rounded-full ring-2 ring-white" style="width: 6px; height: 6px; background: var(--primary-color);"></span>
        </button>
    </div>

    <div id="{{ $popoverId }}" class="header-filter-popover hidden w-60 bg-white rounded-xl shadow-xl ring-1 ring-black/5 z-50 overflow-hidden text-left normal-case font-normal" onclick="event.stopPropagation()">
        <form method="POST" action="{{ $action }}" data-unsaved-ignore>
            @csrf
            <input type="hidden" name="people_in" value="{{ $field }}">
            <div class="px-3 py-2 border-b border-gray-100 flex items-center justify-between">
                <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Filter · {{ $label }}</span>
                <button type="button" onclick="this.form.people_query.value=''; this.form.submit();" class="{{ $active ? '' : 'hidden' }} text-[10px] font-semibold text-red-500 hover:text-red-600">Clear</button>
            </div>
            <div class="p-2.5">
                <input type="text" name="people_query" value="{{ $active ? $filters['people'] : '' }}" maxlength="150" autocomplete="off" aria-label="Search {{ $label }}"
                    placeholder="{{ $field === 'reporter' ? 'Name or contact' : 'Name' }}"
                    class="w-full bg-gray-50 border border-gray-200 text-gray-800 text-xs rounded-lg px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-200 font-normal">
            </div>
            <div class="px-3 py-2 border-t border-gray-100 flex items-center justify-between gap-2">
                <span class="text-[10px] text-gray-400 leading-tight">Press Enter. Kept out of the address bar.</span>
                <button type="submit" class="px-2.5 py-1 text-[10px] font-semibold text-white primary-gradient rounded-md hover:opacity-90 shrink-0">Apply</button>
            </div>
        </form>
    </div>
</th>
