{{--
    Reimbursement Settings: Objects and funds, split over the tabs Branch / Project / Support / Funds & Exceptions
    ([data-settings-tab], see settings.blade.php). Project, Support and the fund policies are ONE form (objectFlowForm)
    that spans three tabs, so saving from any of them sends all of its fields.

    Variables: $objectFlow (ObjectFlowSetting) · $officeRows · $fundPools · $projectOptions · $roles · $employees
    Inherited from settings.blade.php: $input · $label · $hint
--}}
@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $roleSelect = function (string $name, $selected) use ($roles, $input) {
        $html = '<select name="' . $name . '" class="' . $input . '"><option value="">- none -</option>';
        foreach ($roles as $role) {
            $html .= '<option value="' . $role->id . '"' . ((string) $selected === (string) $role->id ? ' selected' : '') . '>' . e($role->name) . '</option>';
        }

        return $html . '</select>';
    };
    $personSelect = function (string $name, $selected) use ($employees, $input) {
        $html = '<select name="' . $name . '" data-searchable="true" data-search-placeholder="Search name…" class="' . $input . '"><option value="">- none -</option>';
        foreach ($employees as $employee) {
            $html .= '<option value="' . $employee->employee_id . '"' . ((string) $selected === (string) $employee->employee_id ? ' selected' : '') . '>' . e($employee->fullNameLabel()) . '</option>';
        }

        return $html . '</select>';
    };
    $check = 'mt-0.5 w-4 h-4 rounded border-gray-300 text-red-800 focus:ring-red-800';
    $card  = 'bg-white rounded-xl p-5 shadow-sm';
    $box   = 'rounded-lg border border-gray-200 p-3 space-y-3';
@endphp

<div data-settings-tab="branch" class="space-y-4" id="object-settings">
    <form method="POST" action="{{ route('general.reimbursement.settings.objects.offices') }}" class="{{ $card }}" data-unsaved-label="Office funds"
          data-confirm="Each office uses its IO, responsible person and monthly fund for documents submitted from now on." data-confirm-title="Save offices?" data-confirm-ok="Save offices" data-cancel-message="Cancelled. The offices were not changed.">
        @csrf
        <div class="flex items-center gap-1 mb-1"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Office funds and responsible person</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.offices'])</div>
        <p class="text-xs text-gray-500 mb-3">
            One row per active branch. <strong>IO</strong> is where the money comes from and is filled in automatically on each item charged to the office.
            The <strong>responsible</strong> role or person approves those items. The monthly fund is optional.
        </p>

        <div class="overflow-x-auto border border-gray-200 rounded-lg">
            <table class="w-full text-sm min-w-[860px]">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        <th class="px-3 py-3">Office</th>
                        <th class="px-3 py-3 w-40">IO</th>
                        <th class="px-3 py-3">Monthly fund</th>
                        <th class="px-3 py-3">Responsible role</th>
                        <th class="px-3 py-3">Responsible person</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($officeRows as $i => $office)
                        <tr class="align-top">
                            <td class="px-3 py-3 font-medium text-gray-900">
                                {{ $office['label'] }}
                                <input type="hidden" name="offices[{{ $i }}][branch_id]" value="{{ $office['branch_id'] }}">
                            </td>
                            <td class="px-3 py-3">
                                <input type="text" name="offices[{{ $i }}][io_number]" maxlength="100" placeholder="IO number" aria-label="IO for {{ $office['label'] }}"
                                       value="{{ old("offices.$i.io_number", $office['io_number']) }}" class="{{ $input }}">
                            </td>
                            <td class="px-3 py-3">
                                <label class="flex items-center gap-2 text-sm mb-2">
                                    <input type="checkbox" name="offices[{{ $i }}][fund_active]" value="1" @checked(old("offices.$i.fund_active", $office['fund_active'])) class="w-4 h-4 rounded border-gray-300 text-red-800 focus:ring-red-800">
                                    Fund active
                                </label>
                                <input type="number" min="0" step="1000" name="offices[{{ $i }}][monthly_amount]" placeholder="IDR" title="Amount per month (IDR)"
                                       value="{{ old("offices.$i.monthly_amount", $office['monthly_amount'] ?: '') }}" class="{{ $input }}">
                            </td>
                            <td class="px-3 py-3">{!! $roleSelect("offices[$i][approver_role_id]", old("offices.$i.approver_role_id", $office['approver_role_id'])) !!}</td>
                            <td class="px-3 py-3">{!! $personSelect("offices[$i][approver_employee_id]", old("offices.$i.approver_employee_id", $office['approver_employee_id'])) !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-sm text-gray-400">No active office exists yet. Add a branch first in the Attendance branch list.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($officeRows->isNotEmpty())
            <div class="pt-4">
                <button type="submit" class="px-5 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Save offices</button>
            </div>
        @endif
    </form>

    @php
        $missingOffice = $officeRows->filter(fn ($o) => !$o['approver_role_id'] && !$o['approver_employee_id'])->pluck('label');
        $fundedOffices = $officeRows->where('fund_active', true)->count();
        $hasProjectFallback = ($objectFlow->project_fallback_role_id || $objectFlow->project_fallback_employee_id)
            && ($objectFlow->project_manager_fallback_role_id || $objectFlow->project_manager_fallback_employee_id);
        $hasSupportFallback = $objectFlow->support_fallback_role_id || $objectFlow->support_fallback_employee_id;
        $namedCategories = $fundPools->filter(fn ($r) => $r['pool']->category !== '')->count();
        $steps = [
            [$missingOffice->isEmpty() && $officeRows->isNotEmpty(), 'Every office has a responsible person', $missingOffice->isEmpty() ? 'All offices are set.' : 'Missing for: ' . $missingOffice->take(5)->implode(', ') . ($missingOffice->count() > 5 ? ' and ' . ($missingOffice->count() - 5) . ' more' : '') . '. Documents charged to these offices are refused until it is set.'],
            [(bool) ($hasProjectFallback && $hasSupportFallback), 'Fallback approvers', ($hasProjectFallback && $hasSupportFallback) ? 'Set for Project Admin, Project Manager and support.' : 'Set a replacement for the Project Admin, for the Project Manager and for support. Without it, a project with no Admin or Manager, or a ticket with no Lead, cannot receive submissions.'],
            [$fundPools->isNotEmpty() || $fundedOffices > 0, 'Funds (optional)', 'Office funds active: ' . $fundedOffices . '. Project and ticket allocations: ' . $fundPools->count() . ($namedCategories ? ' (' . $namedCategories . ' with a category)' : '') . '. Anything without a fund is simply not checked.'],
        ];
    @endphp
    @php $todo = collect($steps)->reject(fn ($s) => $s[0])->count(); @endphp
    <details class="{{ $card }}" @if($missingOffice->isNotEmpty()) open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-gray-900">
            Setup checklist
            <span class="ml-2 px-2 py-0.5 rounded-full text-[11px] {{ $todo ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700' }}">{{ $todo ? $todo . ' to check' : 'All set' }}</span>
        </summary>
        <ul class="space-y-2 mt-3">
            @foreach($steps as [$done, $title, $detail])
                <li class="flex items-start gap-3 text-sm">
                    <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $done ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $done ? '✓' : '!' }}</span>
                    <span><span class="font-semibold text-gray-800">{{ $title }}.</span> <span class="text-gray-600">{{ $detail }}</span></span>
                </li>
            @endforeach
        </ul>
        <p class="mt-4 text-xs text-gray-600"><strong>Set up in this order:</strong>
            1. Branches &rarr; 2. Office responsible person &rarr; 3. Replacement approvers &rarr; 4. Approval Workflow (Accounting, Cashier) &rarr; 5. IO per office and funds (optional).</p>

        <details class="mt-4 group">
            <summary class="cursor-pointer text-sm font-semibold text-red-800">How it works and how to use it</summary>
            <div class="mt-3 space-y-3 text-sm text-gray-700">
                <p><strong>What the requester does.</strong> On each item they choose an <em>Object</em>: an Office, a Project, or a Support ticket. They never choose approvers; the form shows who will review.</p>
                <p><strong>Who approves.</strong> Project: Project Admin, then Project Manager. Support: Ticket Lead (and the Support Manager if on). Office: the responsible person you set for that office. Then the steps in Approval Workflow (for example Accounting and Cashier).</p>
                <p><strong>What a fund is.</strong> A fund is the amount that may be reimbursed for one Object. It goes down only when a document is fully approved. If an amount is above the remaining fund, the policy decides: <em>Warn</em> asks the requester for a reason, <em>Block</em> refuses.</p>
                <p><strong>What a category is.</strong> A category is only a label you choose for an allocation, such as Transport or Accommodation. Requesters see a <em>Fund category</em> choice only for a project or ticket that has at least one named allocation. If you do not need to split a fund, leave the category empty: one general allocation covers everything.</p>
                <ol class="list-decimal pl-5 space-y-1">
                    <li>Set a responsible person for every office, and fallback approvers.</li>
                    <li>Optional: switch on an office fund, or add allocations for a project or ticket.</li>
                    <li>Choose Warn or Block for each Object.</li>
                    <li>Fill in the IO of every office. Projects use their own IO Number, and tickets use the IO Number of their support contract.</li>
                    <li>Test with one document per Object, approve it, and check the remaining fund in the allocation table.</li>
                </ol>
            </div>
        </details>
    </details>
</div>

<form id="objectFlowForm" method="POST" action="{{ route('general.reimbursement.settings.objects.flow') }}" data-unsaved-label="Project, support and fund policy"
      data-confirm="This saves the Project and Support settings and the fund policies. New documents use them from now on; documents already submitted keep their own flow." data-confirm-title="Save these settings?" data-confirm-ok="Save" data-cancel-message="Cancelled. Nothing was changed.">
    @csrf

    <div data-settings-tab="project" hidden>
        <div class="{{ $card }}">
            <div class="flex items-center gap-1 mb-3"><h2 class="text-base font-bold text-gray-900">Project reimbursement</h2>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.project_approvals', 'form' => 'objectFlowForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="{{ $box }}">
                    <p class="text-xs font-bold text-gray-900 uppercase tracking-wide">Who approves</p>
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" name="project_admin_enabled" value="1" @checked(old('project_admin_enabled', $objectFlow->project_admin_enabled)) class="{{ $check }}">
                        <span class="text-sm text-gray-800">Project Admin approves</span>
                    </label>
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" name="project_manager_enabled" value="1" @checked(old('project_manager_enabled', $objectFlow->project_manager_enabled)) class="{{ $check }}">
                        <span class="text-sm text-gray-800">Project Manager approves</span>
                    </label>
                    <div>
                        <label class="{{ $label }}">Order</label>
                        <select name="project_order" class="{{ $input }}">
                            <option value="admin_first" @selected(old('project_order', $objectFlow->project_order) === 'admin_first')>Project Admin, then Project Manager</option>
                            <option value="manager_first" @selected(old('project_order', $objectFlow->project_order) === 'manager_first')>Project Manager, then Project Admin</option>
                        </select>
                    </div>
                </div>
                <div class="{{ $box }}">
                    <div class="flex items-center gap-1 mb-0"><h3 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Who can charge to a project</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.access', 'form' => 'objectFlowForm'])</div>
                    <select name="access_project" aria-label="Who can charge to a project" class="{{ $input }}">
                        @foreach(\App\Services\ObjectFund\ObjectAccessPolicy::MODE_LABELS as $mode => $modeLabel)
                            <option value="{{ $mode }}" @selected(old('access_project', $objectFlow->access_project ?: 'team') === $mode)>{{ $modeLabel }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500"><strong>Team</strong> is the lead and members set in the Project menu (recommended). Exceptions for one project are in Funds &amp; Exceptions.</p>
                </div>
                <div class="{{ $box }}">
                    <div>
                        <p class="text-xs font-bold text-gray-900 uppercase tracking-wide">Project Admin replacement</p>
                        <p class="{{ $hint }}">Used when the project has no Admin, or the requester is the Admin.</p>
                    </div>
                    <div>
                        <label class="{{ $label }}">Person</label>
                        {!! $personSelect('project_fallback_employee_id', old('project_fallback_employee_id', $objectFlow->project_fallback_employee_id)) !!}
                    </div>
                    <div>
                        <label class="{{ $label }}">Or anyone with role</label>
                        {!! $roleSelect('project_fallback_role_id', old('project_fallback_role_id', $objectFlow->project_fallback_role_id)) !!}
                        <p class="{{ $hint }}">Used only when no person is chosen.</p>
                    </div>
                </div>
                <div class="{{ $box }}">
                    <div>
                        <p class="text-xs font-bold text-gray-900 uppercase tracking-wide">Project Manager replacement</p>
                        <p class="{{ $hint }}">Used when the project has no Manager, or the requester is the Manager. Without it those submissions are refused.</p>
                    </div>
                    <div>
                        <label class="{{ $label }}">Person</label>
                        {!! $personSelect('project_manager_fallback_employee_id', old('project_manager_fallback_employee_id', $objectFlow->project_manager_fallback_employee_id)) !!}
                    </div>
                    <div>
                        <label class="{{ $label }}">Or anyone with role</label>
                        {!! $roleSelect('project_manager_fallback_role_id', old('project_manager_fallback_role_id', $objectFlow->project_manager_fallback_role_id)) !!}
                        <p class="{{ $hint }}">Used only when no person is chosen.</p>
                    </div>
                </div>
            </div>
            <div class="pt-4 mt-4 border-t border-gray-100">
                <button type="submit" class="px-5 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Save</button>
            </div>
        </div>
    </div>

    <div data-settings-tab="support" hidden>
        <div class="{{ $card }}">
            <div class="flex items-center gap-1 mb-3"><h2 class="text-base font-bold text-gray-900">Support reimbursement</h2>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.support_approvals', 'form' => 'objectFlowForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="{{ $box }}">
                    <p class="text-xs font-bold text-gray-900 uppercase tracking-wide">Who approves</p>
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" name="support_lead_enabled" value="1" @checked(old('support_lead_enabled', $objectFlow->support_lead_enabled)) class="{{ $check }}">
                        <span class="text-sm text-gray-800">Ticket Lead approves</span>
                    </label>
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" name="support_manager_enabled" value="1" @checked(old('support_manager_enabled', $objectFlow->support_manager_enabled)) class="{{ $check }}">
                        <span>
                            <span class="block text-sm text-gray-800">Support Manager approves after the Ticket Lead</span>
                            <span class="block text-xs text-gray-400">Skipped for tickets that are not part of a Support contract.</span>
                        </span>
                    </label>
                    <div>
                        <label class="{{ $label }}">Who can charge to a ticket</label>
                        <select name="access_support" class="{{ $input }}">
                            @foreach(\App\Services\ObjectFund\ObjectAccessPolicy::MODE_LABELS as $mode => $modeLabel)
                                <option value="{{ $mode }}" @selected(old('access_support', $objectFlow->access_support ?: 'team') === $mode)>{{ $modeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="{{ $box }}">
                    <div>
                        <p class="text-xs font-bold text-gray-900 uppercase tracking-wide">Ticket Lead replacement</p>
                        <p class="{{ $hint }}">Used when a ticket has no Ticket Lead, or the requester is the Ticket Lead.</p>
                    </div>
                    <div>
                        <label class="{{ $label }}">Person</label>
                        {!! $personSelect('support_fallback_employee_id', old('support_fallback_employee_id', $objectFlow->support_fallback_employee_id)) !!}
                    </div>
                    <div>
                        <label class="{{ $label }}">Or anyone with role</label>
                        {!! $roleSelect('support_fallback_role_id', old('support_fallback_role_id', $objectFlow->support_fallback_role_id)) !!}
                        <p class="{{ $hint }}">Used only when no person is chosen.</p>
                    </div>
                </div>
            </div>
            <div class="pt-4 mt-4 border-t border-gray-100">
                <button type="submit" class="px-5 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Save</button>
            </div>
        </div>
    </div>

    <div data-settings-tab="funds" hidden class="mb-4">
        <div class="{{ $card }}">
            <div class="flex items-center gap-1 mb-3"><h2 class="text-base font-bold text-gray-900">When an amount exceeds the remaining fund</h2>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.policy', 'form' => 'objectFlowForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach(['policy_office' => 'Branch (office)', 'policy_project' => 'Project', 'policy_support' => 'Support'] as $field => $title)
                    <div>
                        <label class="{{ $label }}">{{ $title }}</label>
                        <select name="{{ $field }}" class="{{ $input }}">
                            <option value="warn" @selected(old($field, $objectFlow->{$field}) === 'warn')>Warn: accept and ask for a reason</option>
                            <option value="block" @selected(old($field, $objectFlow->{$field}) === 'block')>Block: refuse the document</option>
                        </select>
                    </div>
                @endforeach
            </div>
            <div class="pt-4 mt-4 border-t border-gray-100">
                <button type="submit" class="px-5 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Save</button>
            </div>
        </div>
    </div>
</form>

<div data-settings-tab="funds" hidden class="space-y-4">
    <div class="{{ $card }}">
        <div class="flex items-center gap-1 mb-1"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Project and support fund allocations</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.allocations'])</div>
        <p class="text-xs text-gray-500 mb-4">
            An allocation is the amount that may be reimbursed for a project, a support contract or a single ticket, per category. Funds decrease when a document is fully approved.
            A ticket uses its own allocation when it has one; otherwise it uses the allocation of its support contract, which all tickets of that contract share (recommended).
            Anything without an allocation is not checked. These allocations are separate from the project cost plan and never change it.
        </p>

        <div class="overflow-x-auto border border-gray-200 rounded-lg mb-5">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        <th class="px-3 py-3">Object</th>
                        <th class="px-3 py-3">Category</th>
                        <th class="px-3 py-3 text-right">Used</th>
                        <th class="px-3 py-3 text-right">Remaining</th>
                        <th class="px-3 py-3">Allocation</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($fundPools as $row)
                        @php($pool = $row['pool'])
                        <tr class="align-top">
                            <td class="px-3 py-3">
                                <span class="font-medium text-gray-900">{{ $pool->ref_label ?: ucfirst($pool->object_type) . ' #' . $pool->ref_id }}</span>
                                <span class="block text-xs text-gray-400">{{ $pool->object_type === 'contract' ? 'Support contract (shared by its tickets)' : ucfirst($pool->object_type) }}</span>
                            </td>
                            <td class="px-3 py-3 text-gray-700">{{ $pool->category !== '' ? $pool->category : 'General' }}@if($pool->isLinked())<span class="block text-xs text-blue-700">Follows the Plan Cost</span>@endif</td>
                            <td class="px-3 py-3 text-right tabular-nums text-gray-700">{{ $rp($row['balance']['committed']) }}</td>
                            <td class="px-3 py-3 text-right tabular-nums font-semibold {{ $row['balance']['available'] < 0 ? 'text-red-700' : 'text-gray-900' }}">{{ $rp($row['balance']['available']) }}</td>
                            <td class="px-3 py-3">
                                <form method="POST" action="{{ route('general.reimbursement.settings.objects.pools.update', $pool) }}" class="flex flex-wrap items-center gap-2"
                                      data-confirm="The remaining fund is recalculated right away. Documents already approved keep their amounts." data-confirm-title="Update this allocation?" data-confirm-ok="Update" data-cancel-message="Cancelled. The allocation was not changed.">
                                    @csrf
                                    @if($pool->isLinked())
                                        <span class="w-36 px-2 py-1.5 text-sm text-right tabular-nums text-gray-700">{{ $rp($pool->amount) }}</span>
                                    @else
                                        <input type="number" name="amount" min="1" step="1000" required value="{{ (int) $pool->amount }}" class="w-36 px-2 py-1.5 border border-gray-300 rounded text-sm text-right">
                                    @endif
                                    <label class="flex items-center gap-1 text-xs text-gray-600">
                                        <input type="checkbox" name="is_active" value="1" @checked($pool->is_active) class="w-4 h-4 rounded border-gray-300 text-red-800 focus:ring-red-800"> Active
                                    </label>
                                    <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-red-800 border border-red-200 rounded-lg hover:bg-red-50">Update</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-sm text-gray-400">No allocation yet. Projects and tickets are not checked against a fund until one is added.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('general.reimbursement.settings.objects.pools.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end" id="poolForm"
              data-confirm="From now on, documents charged to this project or ticket are checked against it." data-confirm-title="Add this allocation?" data-confirm-ok="Add allocation" data-cancel-message="Cancelled. No allocation was added.">
            @csrf
            <div>
                <label class="{{ $label }}">Object</label>
                <select name="object_type" id="poolType" class="{{ $input }}">
                    <option value="project" @selected(!in_array(old('object_type'), ['support', 'contract'], true))>Project</option>
                    <option value="contract" @selected(old('object_type') === 'contract')>Support contract</option>
                    <option value="support" @selected(old('object_type') === 'support')>Support ticket</option>
                </select>
            </div>
            <div class="md:col-span-2" id="poolContractWrap" hidden>
                <label class="{{ $label }}">Support contract</label>
                <select name="contract_id" id="poolContract" data-searchable="true" data-search-placeholder="Search contract…" class="{{ $input }}">
                    <option value="">- choose a contract -</option>
                    @foreach($contractOptions as $contract)
                        <option value="{{ $contract['id'] }}" @selected((string) old('contract_id') === (string) $contract['id'])>{{ $contract['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2" id="poolProjectWrap">
                <label class="{{ $label }}">Project</label>
                <select name="project_id" data-searchable="true" data-search-placeholder="Search project…" class="{{ $input }}">
                    <option value="">- choose a project -</option>
                    @foreach($projectOptions as $project)
                        <option value="{{ $project['id'] }}" @selected((string) old('project_id') === (string) $project['id'])>{{ $project['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2" id="poolTicketWrap" hidden>
                <label class="{{ $label }}">Ticket number</label>
                <input type="text" name="ticket_number" maxlength="50" value="{{ old('ticket_number') }}" placeholder="Full ticket number" class="{{ $input }}">
            </div>
            <div>
                <label class="{{ $label }}">Category (optional)</label>
                <input type="text" name="category" maxlength="60" value="{{ old('category') }}" placeholder="e.g. Transport" class="{{ $input }}">
            </div>
            <div class="md:col-span-2" id="poolSourceWrap">
                <label class="{{ $label }}">Amount comes from</label>
                <select name="source" id="poolSource" class="{{ $input }}">
                    <option value="manual" @selected(old('source', 'manual') === 'manual')>Typed amount</option>
                    <option value="project_plan" @selected(old('source') === 'project_plan')>Plan Cost (read only)</option>
                </select>
            </div>
            <div class="md:col-span-2" id="poolCostWrap" hidden>
                <label class="{{ $label }}">Plan cost line</label>
                <select name="source_cost_id" id="poolCost" data-url="{{ route('general.reimbursement.settings.objects.project-costs') }}" class="{{ $input }}">
                    <option value="">- choose a project or contract first -</option>
                </select>
            </div>
            <div id="poolAmountWrap">
                <label class="{{ $label }}">Allocation (IDR)</label>
                <input type="number" name="amount" id="poolAmount" min="1" step="1000" value="{{ old('amount') }}" class="{{ $input }}">
            </div>
            <div>
                <button type="submit" class="w-full px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Add allocation</button>
            </div>
        </form>
        <p class="{{ $hint }} mt-2">Leave the category empty for one general allocation that covers every category without its own allocation.</p>
        <p class="{{ $hint }} mt-1"><strong>Plan Cost</strong> reads the released amount of a cost line from the Plan Cost of the project or support contract (or its budget when nothing is released yet) and follows later changes. It never changes the plan. One plan cost line can fund only one allocation. A single ticket has no Plan Cost, so type its amount.</p>
    </div>

    <div class="{{ $card }}" id="access-exceptions">
        <div class="flex items-center gap-1 mb-1"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Exceptions for one project or ticket</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'object.exceptions'])</div>
        <p class="text-xs text-gray-500 mb-4">An exception replaces the default set in the Project or Support tab, for that project or ticket only, for example one ticket that everyone may charge to.</p>

        @if($accessRules->isNotEmpty())
            <div class="overflow-x-auto border border-gray-200 rounded-lg mb-5">
                <table class="w-full text-sm min-w-[560px]">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            <th class="px-3 py-3">Object</th>
                            <th class="px-3 py-3">Who can charge</th>
                            <th class="px-3 py-3">Note</th>
                            <th class="px-3 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($accessRules as $rule)
                            <tr>
                                <td class="px-3 py-3"><span class="font-medium text-gray-900">{{ $rule->ref_label }}</span><span class="block text-xs text-gray-400">{{ $rule->object_type === 'project' ? 'Project' : 'Support ticket' }}</span></td>
                                <td class="px-3 py-3 text-gray-700">{{ \App\Services\ObjectFund\ObjectAccessPolicy::MODE_LABELS[$rule->mode] ?? $rule->mode }}</td>
                                <td class="px-3 py-3 text-gray-500">{{ $rule->notes }}</td>
                                <td class="px-3 py-3 text-right">
                                    <form method="POST" action="{{ route('general.reimbursement.settings.objects.access.destroy', $rule) }}"
                                          data-confirm="{{ $rule->ref_label }} goes back to the default rule." data-confirm-title="Remove this exception?" data-confirm-ok="Remove" data-confirm-variant="danger" data-cancel-message="Cancelled. The exception was kept.">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-red-800 border border-red-200 rounded-lg hover:bg-red-50">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-sm text-gray-400 mb-5">No exceptions. Every project and ticket follows the default rule.</p>
        @endif

        <form method="POST" action="{{ route('general.reimbursement.settings.objects.access.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end" id="accessForm"
              data-confirm="This replaces the default rule for that project or ticket right away." data-confirm-title="Save this exception?" data-confirm-ok="Save exception" data-cancel-message="Cancelled. No exception was saved.">
            @csrf
            <div>
                <label class="{{ $label }}">Object</label>
                <select name="object_type" id="accessType" class="{{ $input }}">
                    <option value="project" @selected(old('object_type') !== 'support')>Project</option>
                    <option value="support" @selected(old('object_type') === 'support')>Support ticket</option>
                </select>
            </div>
            <div class="md:col-span-2" id="accessProjectWrap">
                <label class="{{ $label }}">Project</label>
                <select name="project_id" data-searchable="true" data-search-placeholder="Search project…" class="{{ $input }}">
                    <option value="">- choose a project -</option>
                    @foreach($projectOptions as $project)
                        <option value="{{ $project['id'] }}" @selected((string) old('project_id') === (string) $project['id'])>{{ $project['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2" id="accessTicketWrap" hidden>
                <label class="{{ $label }}">Ticket number</label>
                <input type="text" name="ticket_number" maxlength="50" value="{{ old('ticket_number') }}" placeholder="Full ticket number" class="{{ $input }}">
            </div>
            <div>
                <label class="{{ $label }}">Who can charge</label>
                <select name="mode" class="{{ $input }}">
                    @foreach(\App\Services\ObjectFund\ObjectAccessPolicy::MODE_LABELS as $mode => $modeLabel)
                        <option value="{{ $mode }}" @selected(old('mode') === $mode)>{{ $modeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit" class="w-full px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">Save exception</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const type = document.getElementById('poolType');
    const projectWrap = document.getElementById('poolProjectWrap');
    const ticketWrap = document.getElementById('poolTicketWrap');
    if (!type) return;

    const source = document.getElementById('poolSource');
    const sourceWrap = document.getElementById('poolSourceWrap');
    const costWrap = document.getElementById('poolCostWrap');
    const cost = document.getElementById('poolCost');
    const amountWrap = document.getElementById('poolAmountWrap');
    const projectSelect = document.querySelector('#poolProjectWrap select');

    function sync() {
        const isSupport = type.value === 'support';
        const isContract = type.value === 'contract';
        document.getElementById('poolContractWrap').hidden = !isContract;
        projectWrap.hidden = isSupport || isContract;
        ticketWrap.hidden = !isSupport;
        sourceWrap.hidden = isSupport;
        if (isSupport) source.value = 'manual';
        const linked = source.value === 'project_plan';
        costWrap.hidden = !linked;
        amountWrap.hidden = linked;
    }

    async function loadCosts() {
        const contract = type.value === 'contract';
        const owner = contract ? document.getElementById('poolContract') : projectSelect;
        if (source.value !== 'project_plan' || !owner.value) { cost.innerHTML = '<option value="">- choose a project or contract first -</option>'; return; }
        cost.innerHTML = '<option value="">Loading…</option>';
        try {
            const res = await fetch(cost.dataset.url + (contract ? '?contract_id=' : '?project_id=') + encodeURIComponent(owner.value), { headers: { Accept: 'application/json' } });
            const json = await res.json();
            const rows = json.data || [];
            cost.innerHTML = '<option value="">- choose a cost line -</option>' + rows.map(r =>
                '<option value="' + r.id + '">' + String(r.name).replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c])) + ' (Rp ' + Number(r.amount).toLocaleString('id-ID') + ')</option>').join('');
            if (!rows.length) cost.innerHTML = '<option value="">No Plan Cost lines yet. Fill the Plan Cost first, or type the amount.</option>';
        } catch (e) {
            cost.innerHTML = '<option value="">Could not load cost lines</option>';
        }
    }

    type.addEventListener('change', () => { sync(); loadCosts(); });
    document.getElementById('poolContract').addEventListener('change', loadCosts);
    source.addEventListener('change', () => { sync(); loadCosts(); });
    projectSelect.addEventListener('change', loadCosts);
    sync();

    const aType = document.getElementById('accessType');
    if (aType) {
        const sync2 = () => {
            const s = aType.value === 'support';
            document.getElementById('accessProjectWrap').hidden = s;
            document.getElementById('accessTicketWrap').hidden = !s;
        };
        aType.addEventListener('change', sync2);
        sync2();
    }
})();
</script>
@endpush
