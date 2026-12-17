{{--
    One approval-workflow step as a card (editor option 'layout' => 'cards'). Same fields, names and data attributes as
    row.blade.php, so the editor's script and the sync endpoint do not know the difference.
--}}
@php
    $field  = fn (string $f) => "steps[{$key}][{$f}]";
    $ticked = array_map('intval', $row['ids'] ?? []);
    $flabel = 'block text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-1';
@endphp
<div class="p-3 border border-gray-200 rounded-xl bg-white transition-colors" data-step-row data-new="{{ empty($row['id']) ? '1' : '0' }}">
    <input type="hidden" name="{{ $field('id') }}" value="{{ $row['id'] ?? '' }}">

    <div class="flex flex-col md:flex-row gap-3">
        <div class="flex md:flex-col items-center gap-1 md:w-9 md:pt-4">
            <button type="button" data-move="up" title="Move up" aria-label="Move up" class="px-1 text-xs text-gray-400 hover:text-gray-900">&#9650;</button>
            <span class="w-7 h-7 flex items-center justify-center bg-red-800 text-white rounded-full text-xs font-bold" data-step-no></span>
            <button type="button" data-move="down" title="Move down" aria-label="Move down" class="px-1 text-xs text-gray-400 hover:text-gray-900">&#9660;</button>
        </div>

        <div class="flex-1 min-w-0">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                <div>
                    <label class="{{ $flabel }}">{{ $wf['select']['label'] }}</label>
                    <select name="{{ $field($wf['select']['field']) }}" required data-sign class="{{ $cell }}">
                        <option value="">- choose -</option>
                        @foreach($wf['select']['options'] as $value => $label)
                            <option value="{{ $value }}" @selected(($row['sign'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $flabel }}">Can do</label>
                    <select name="{{ $field('action') }}" data-action class="{{ $cell }}" aria-label="Can do">
                        @foreach($wf['actions'] as $value => $label)
                            <option value="{{ $value }}" @selected(($row['action'] ?? 'sign') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2" data-names-cell>
                    <label class="{{ $flabel }}">Employee</label>
                    @include('hr-general.partials.approval-workflow.people-picker', [
                        'people' => $people, 'ticked' => $ticked, 'fieldName' => $field('approver_employee_ids') . '[]', 'emptyLabel' => 'Choose employees',
                    ])
                </div>
            </div>

            <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-center gap-x-4 gap-y-2">
                @if($wf['scopes'])
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mr-1">Used for</span>
                        @foreach($wf['scopes'] as $value => $label)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full border border-gray-200 text-gray-500 bg-white cursor-pointer hover:border-gray-300 has-[:checked]:bg-red-50 has-[:checked]:border-red-200 has-[:checked]:text-red-800">
                                <input type="checkbox" name="{{ $field('applies_to') }}[]" value="{{ $value }}" @checked(in_array($value, $row['applies_to'] ?? [], true))
                                       class="w-3.5 h-3.5 text-red-800 border-gray-300 rounded focus:ring-red-800" style="accent-color: var(--primary-color);">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                @endif
                <span class="hidden text-[10px] font-bold text-amber-700 uppercase" data-unsaved-badge>Unsaved</span>
                <div class="ml-auto flex items-center gap-3">
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Active</span>
                        @include('hr-general.recruitment.components.toggle-switch', [
                            'toggleName' => $field('is_active'), 'toggleChecked' => $row['is_active'] ?? true, 'toggleText' => ' ',
                        ])
                    </div>
                    <button type="button" data-remove title="Remove this step (applied when you save)" aria-label="Remove step"
                            class="w-8 h-8 inline-flex items-center justify-center rounded-lg border bg-white border-red-200 text-red-600 hover:bg-red-50 transition-all">
                        <i class="fas fa-trash text-xs"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
