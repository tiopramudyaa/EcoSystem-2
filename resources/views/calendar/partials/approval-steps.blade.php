<div class="flex flex-wrap items-center gap-1">
    @foreach($steps as $st)
        @php
            $label = 'L' . $st['level'] . ' ' . ($st['approver'] ?? 'No approver');
            $state = $st['mode'] === 'inform' ? 'inform' : $st['status'];
            $style = [
                'approved' => 'background:#dcfce7;color:#166534',
                'rejected' => 'background:#fee2e2;color:#991b1b',
                'inform'   => 'background:#f3f4f6;color:#6b7280',
                'skipped'  => 'background:#f3f4f6;color:#9ca3af',
                'pending'  => ($current !== null && $current === $st['level']) ? 'background:#fef3c7;color:#92400e;font-weight:600' : 'background:#f9fafb;color:#6b7280',
            ][$state] ?? 'background:#f3f4f6;color:#6b7280';
            $mark = ['approved' => ($st['auto'] ? 'auto approved' : 'approved'), 'rejected' => 'rejected', 'inform' => 'inform only', 'skipped' => 'skipped', 'pending' => 'waiting'][$state] ?? $state;
        @endphp
        <span class="text-xs rounded px-2 py-0.5" style="{{ $style }}" title="{{ $mark }}">{{ $label }}, {{ $mark }}</span>
    @endforeach
</div>
