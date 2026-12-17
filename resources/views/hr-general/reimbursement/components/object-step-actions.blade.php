{{-- Inside the Approval Workflow form: what the reviewers assigned from the Object do, and what each choice means. --}}
@php
    $stored = (array) ($objectFlow->step_actions ?? []);
    $groups = [
        ['Branch', 'fa-building', ['office']],
        ['Project', 'fa-diagram-project', ['project_admin', 'project_manager']],
        ['Support', 'fa-headset', ['support_lead', 'support_manager']],
    ];
    $reviewers = \App\Http\Controllers\HR_General\ReimbursementSettingController::OBJECT_REVIEWERS;
@endphp
<details class="group mb-5 rounded-lg border border-gray-200 bg-gray-50 text-xs">
    <summary class="list-none cursor-pointer flex items-center gap-2 px-3 py-2 font-semibold text-gray-700">
        <i class="fa-regular fa-circle-question" aria-hidden="true"></i> What can each step do?
        <i class="fas fa-chevron-down text-[10px] text-gray-400 ml-auto group-open:rotate-180 transition-transform" aria-hidden="true"></i>
    </summary>
    <dl class="border-t border-gray-200 px-3 py-2.5 space-y-1.5 text-gray-600">
        <div><dt class="inline font-semibold text-gray-900">Approve &amp; sign:</dt> <dd class="inline">approves or rejects. The name and signature are printed on the document.</dd></div>
        <div><dt class="inline font-semibold text-gray-900">Approve, not printed:</dt> <dd class="inline">approves or rejects, without signing. No name or signature box on the document. The requester sees it in the approval trail.</dd></div>
        <div><dt class="inline font-semibold text-gray-900">Review only:</dt> <dd class="inline">checks, then passes it on or rejects it. Not printed, and not shown to the requester.</dd></div>
        <div><dt class="inline font-semibold text-gray-900">Mark transfer done:</dt> <dd class="inline">acts after full approval, to confirm the money was sent. The last one marks the document Paid.</dd></div>
    </dl>
</details>

<div class="mb-2">
    <h3 class="text-sm font-bold text-gray-900">1. Reviewers from the Object</h3>
    <p class="text-xs text-gray-500 mt-0.5">They go first. Who they are is set in the Branch, Project and Support sections; choose here what they do.</p>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6">
    @foreach($groups as [$groupLabel, $groupIcon, $keys])
        <div class="rounded-xl border border-gray-200 p-3 space-y-3">
            <p class="flex items-center gap-2 text-xs font-bold text-gray-900 uppercase tracking-wide"><i class="fas {{ $groupIcon }} text-gray-400" aria-hidden="true"></i>{{ $groupLabel }}</p>
            @foreach($keys as $key)
                <label class="block">
                    <span class="block text-xs text-gray-600 mb-1">{{ ucfirst(\Illuminate\Support\Str::after($reviewers[$key], ': ')) }}</span>
                    <select name="step_actions[{{ $key }}]" class="w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-1 focus:ring-red-800">
                        @foreach(['sign', 'approve', 'review'] as $value)
                            <option value="{{ $value }}" @selected(old('step_actions.' . $key, $stored[$key] ?? 'sign') === $value)>{{ \App\Models\Reimbursement\ReimbursementApprovalStep::ACTION_LABELS[$value] }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    @endforeach
</div>

<div class="mb-2">
    <h3 class="text-sm font-bold text-gray-900">2. Your steps</h3>
    <p class="text-xs text-gray-500 mt-0.5">They follow, top to bottom, when ticked for the Object under Used for. Mark transfer done always runs last, after the document is approved.</p>
</div>
