{{--
    Leave & Permit Settings, as the last tab of the Leave & Permit page: the approval workflow and the advance-notice rules.
    Variables: $settings · $steps · $roles · $employees · $roleMembers · $employeeRoles
--}}
@include('hr-general.recruitment.components.unsaved-guard')
<div class="space-y-5">
    @include('hr-general.recruitment.components.form-errors')

    {{-- Approval workflow: HR reviews balance and completeness first, then the direct supervisor decides on operational need. --}}
    @include('hr-general.partials.approval-workflow.editor', ['wf' => [
        'uid'              => 'leave-permit',
        'action'           => route('hr-general.leave-permit.settings.steps.sync'),
        'title'            => 'Approval Workflow',
        'blurb'            => 'A request moves through these steps in order; each step needs only one approver. The default is two steps: HR Review (balance and completeness), then the employee\'s direct supervisor (operational need). The supervisor step follows the employee, so choose "Employee\'s supervisor"; the position is the fallback when none is set.',
        'name'             => true,
        'dynamic'          => true,
        'project_lead'     => false,
        'name_placeholder' => 'e.g. HR Review',
        'note'             => '<span class="font-semibold">Changes apply to new requests only.</span> Requests already in progress keep the steps they were created with. Requests sent before this workflow existed keep the old rule: a holder of the Approval Inbox Edit box decides them.',
    ]])

    <form method="POST" action="{{ route('hr-general.leave-permit.settings.update') }}" class="bg-white rounded-xl p-6 shadow-sm space-y-6">
        @csrf
        <div class="pb-4 border-b-2 border-gray-100">
            <h2 class="text-2xl font-bold text-gray-900">Advance Notice Rules</h2>
            <p class="text-sm text-gray-500 mt-0.5">
                Apply to the leave types that have <strong>Requires advance notice</strong> ticked in Master Leave Type. Days are counted from today to the first day of leave.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <div>
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Standard notice (days)</label>
                <input type="number" name="standard_notice_days" min="0" max="365" required value="{{ old('standard_notice_days', $settings->standard_notice_days) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                <p class="text-xs text-gray-400 mt-1">At least this many days ahead: sent as normal.</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Minimum notice (days)</label>
                <input type="number" name="min_notice_days" min="0" max="365" required value="{{ old('min_notice_days', $settings->min_notice_days) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                <p class="text-xs text-gray-400 mt-1">Between minimum and standard: short notice. Calendar days before the minimum are greyed out for employees; below it is an urgent exception.</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Justification length (characters)</label>
                <input type="number" name="justification_min_chars" min="0" max="500" required value="{{ old('justification_min_chars', $settings->justification_min_chars) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800">
                <p class="text-xs text-gray-400 mt-1">Required for short notice and urgent exceptions.</p>
            </div>
        </div>

        <label class="flex items-start gap-2">
            <input type="checkbox" name="allow_urgent_exception" value="1" @checked(old('allow_urgent_exception', $settings->allow_urgent_exception)) class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
            <span class="text-sm">
                <span class="font-semibold text-gray-800">Allow urgent exceptions</span>
                <span class="block text-xs text-gray-500">On: the request form offers an "urgent case" box that unlocks the greyed-out days; the employee must explain the urgency and it is flagged for HR. Off: those days stay locked and the employee must ask HR to log it. HR logging on behalf of an employee is never refused.</span>
            </span>
        </label>

        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90">Save rules</button>
        </div>
    </form>
</div>
