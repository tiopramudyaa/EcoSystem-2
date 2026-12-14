{{-- One report in full: what was reported (left, 3 parts) and how it is handled (right, 1 part): status, the message the reporter sees, the internal
     note and the access history. Expects: $report, $events, $canEdit, $updateUrl, $evidenceUrl.
     Shared by Web Report Management (Control Center) and Compliance Management → Reports, so both handle a report the same way. --}}
@php
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-400 bg-white disabled:bg-gray-50 disabled:text-gray-500';
    $label = 'block text-[11px] font-semibold uppercase tracking-wide text-gray-500 mb-1';
    $actions = ['submitted' => 'Report received', 'imported' => 'Imported from LAPOR', 'viewed' => 'Opened', 'status' => 'Status changed', 'note' => 'Notes updated', 'evidence_viewed' => 'Evidence downloaded', 'exported' => 'Included in an export'];
    $isCompliance = $report->channel === \App\Models\WebReport::CHANNEL_COMPLIANCE;
    $accent = $report->statusColor();
    $source = $isCompliance ? 'Employee, sent from My Compliance' : ($report->lapor_origin ? 'LAPOR' . ($report->lapor_source_id ? ' (archive #' . $report->lapor_source_id . ')' : '') : 'Public form');
@endphp
<div class="grid lg:grid-cols-4 gap-6 items-start">

    {{-- What was reported - 3 of 4 columns --}}
    <div class="lg:col-span-3 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden min-w-0" style="border-top: 4px solid {{ $accent }}">
        <div class="px-6 py-5 border-b border-gray-100 flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs text-gray-500">Tracking code</p>
                <p class="mt-0.5 font-mono text-xl font-bold text-gray-900 tracking-wide select-all">{{ $report->tracking_code }}</p>
                <p class="mt-1 text-xs text-gray-500">Received {{ $report->created_at->format('d M Y, H:i') }}</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                @if($report->isOverdue())<span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">Overdue</span>@endif
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $report->statusTone() }}"><span class="inline-block rounded-full" style="width: 6px; height: 6px; background: {{ $accent }}"></span>{{ $report->statusLabel() }}</span>
            </div>
        </div>

        <div class="px-6 py-5 space-y-6">
            <dl class="grid sm:grid-cols-3 gap-x-6 gap-y-4 text-sm">
                <div>
                    <dt class="{{ $label }}">Reporter</dt>
                    <dd class="font-medium {{ $report->reporter_name ? 'text-gray-900' : 'text-gray-500 italic' }}">{{ $report->reporter_name ?: 'Anonymous' }}</dd>
                </div>
                <div>
                    <dt class="{{ $label }}">Contact</dt>
                    <dd class="text-gray-800 break-words">{{ $report->reporter_contact ?: '-' }}</dd>
                </div>
                <div>
                    <dt class="{{ $label }}">Source</dt>
                    <dd class="text-gray-800">{{ $source }}<span class="text-gray-400"> · {{ strtoupper($report->lang) }}</span></dd>
                </div>
            </dl>

            <div class="border-t border-gray-100 pt-5 text-sm">
                <p class="{{ $label }}">Reported person or subject</p>
                <p class="text-lg font-semibold text-gray-900">{{ $report->reported_name }}</p>
            </div>

            <div class="text-sm">
                <p class="{{ $label }}">Chronology</p>
                <div class="rounded-lg bg-gray-50 border border-gray-100 px-4 py-4 whitespace-pre-line text-gray-800 leading-relaxed">{{ $report->chronology }}</div>
            </div>

            <div class="text-sm">
                <p class="{{ $label }}">Evidence</p>
                @if($report->evidence_path)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 px-4 py-3">
                        <span class="min-w-0 truncate font-medium text-gray-800">{{ $report->evidence_name ?: 'Attachment' }}</span>
                        <a href="{{ $evidenceUrl }}" class="shrink-0 px-3 py-1.5 bg-white border border-gray-300 text-gray-700 text-xs font-semibold rounded-lg hover:bg-gray-50 transition-all">Download</a>
                    </div>
                    <p class="text-xs text-gray-500 mt-2">Scan the file before opening it{{ $isCompliance ? '' : ', it came from an unknown person' }}. Every download is logged.</p>
                @else
                    <p class="text-gray-400">None attached.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- How it is handled - 1 of 4 columns --}}
    <div class="lg:col-span-1 space-y-6 min-w-0 lg:sticky lg:top-24">
        <form method="POST" action="{{ $updateUrl }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4" data-unsaved-ignore>@csrf
            <h3 class="text-sm font-semibold text-gray-800">Handling</h3>
            <div>
                <label class="{{ $label }}" for="wStatus">Status</label>
                <select id="wStatus" name="status" class="{{ $input }}" @disabled(!$canEdit)>@foreach(\App\Models\WebReport::choices($report->channel, $report->status) as $k => $text)<option value="{{ $k }}" @selected($report->status === $k)>{{ $text }}</option>@endforeach</select>
                <p class="text-xs mt-1.5 {{ $report->isOverdue() ? 'text-red-600 font-semibold' : 'text-gray-500' }}">
                    @if($report->isFinal())Closed{{ $report->closed_at ? ' on ' . $report->closed_at->format('d M Y') : '' }}
                    @else{{ $report->isOverdue() ? 'Overdue since' : 'Follow-up due' }} {{ $report->due_at?->format('d M Y') ?? '-' }}@endif
                </p>
            </div>
            @unless($report->lapor_origin)
            <div>
                <label class="{{ $label }}" for="wPublic">Message to the reporter</label>
                <textarea id="wPublic" name="public_note" rows="4" maxlength="2000" class="{{ $input }}" @disabled(!$canEdit)>{{ old('public_note', $report->public_note) }}</textarea>
                <p class="text-xs text-gray-500 mt-1">Shown on the public status page. No names or evidence.</p>
            </div>
            @endunless
            <div>
                <label class="{{ $label }}" for="wInternal">Internal note</label>
                <textarea id="wInternal" name="internal_note" rows="5" maxlength="10000" class="{{ $input }}" @disabled(!$canEdit)>{{ old('internal_note', $report->internal_note) }}</textarea>
                <p class="text-xs text-gray-500 mt-1">Only the people who handle reports can read this.</p>
            </div>
            @if($canEdit)
                <button class="w-full px-4 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90">Save</button>
            @else
                <p class="text-xs text-gray-600 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2.5">View only. Ask an administrator for Edit access in Menu Access.</p>
            @endif
        </form>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-sm font-semibold text-gray-800 mb-4">Access history</h3>
            <div class="pr-1" style="max-height: 24rem; overflow-y: auto; padding-left: 6px; padding-top: 2px">
            <ol class="relative space-y-4" style="border-left: 1px solid #e5e7eb">
                @foreach($events as $e)
                    <li class="pl-4 relative">
                        <span class="absolute rounded-full" style="top: 6px; left: -5px; width: 8px; height: 8px; background: {{ $e->action === 'status' ? $accent : '#d1d5db' }}"></span>
                        <p class="text-xs font-medium text-gray-800">{{ $actions[$e->action] ?? $e->action }}@if($e->detail) <span class="font-normal text-gray-500">{{ str_replace('_', ' ', $e->detail) }}</span>@endif</p>
                        <p class="text-[11px] text-gray-500">{{ trim($e->actor) ?: 'Reporter' }} · {{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d M Y, H:i') }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</div>
