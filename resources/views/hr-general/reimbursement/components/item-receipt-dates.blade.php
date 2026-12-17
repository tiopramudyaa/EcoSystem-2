{{--
    Receipt date of one item row. A single-day receipt shows ONE date box; "+ End date" reveals the second one,
    and choosing the same day in both folds it back (see item-rows-script). Variables: $key · $from · $to
--}}
@php
    $range    = $to !== '' && $to !== null && $to !== $from;
    $dateBase = 'min-w-0 flex-1 px-2 py-1.5 border border-gray-300 rounded text-xs focus:outline-none focus:ring-1 focus:ring-red-800';
@endphp
<div class="js-receipt-dates mt-2">
    <div class="flex items-center gap-1">
        <input type="text" name="items[{{ $key }}][receipt_date_from]" required data-date data-max="{{ now()->toDateString() }}" autocomplete="off"
               title="Receipt date" placeholder="Receipt date *" value="{{ $from }}" class="js-date-from {{ $dateBase }}">
        <span class="js-date-sep text-xs text-gray-400 shrink-0 {{ $range ? '' : 'hidden' }}">s.d</span>
        <div class="js-date-to-wrap min-w-0 flex-1 {{ $range ? '' : 'hidden' }}">
            <input type="text" name="items[{{ $key }}][receipt_date_to]" data-date autocomplete="off"
                   title="End date" placeholder="End date" value="{{ $range ? $to : '' }}" class="js-date-to w-full {{ $dateBase }}">
        </div>
        <button type="button" title="One day only" aria-label="Remove the end date"
                class="js-date-single shrink-0 px-1 text-gray-400 hover:text-red-700 {{ $range ? '' : 'hidden' }}">&times;</button>
        <button type="button" title="The receipt covers more than one day"
                class="js-date-range shrink-0 text-[11px] font-semibold text-red-800 hover:underline whitespace-nowrap {{ $range ? 'hidden' : '' }}">+ End date</button>
    </div>
</div>
