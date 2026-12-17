{{--
    Approval workflow of Reimbursement: the shared editor (partials/approval-workflow) with the reimbursement columns -
    what the step signs as, what it can do (sign, review, mark the transfer done), the employees, which Objects use it,
    Active. No position and no Mandatory.

    Variables: $steps · $openCount · $roles · $employees · $roleMembers · $employeeRoles
--}}
@include('hr-general.partials.approval-workflow.editor', ['wf' => [
    'uid'        => 'reimbursement',
    'action'     => route('general.reimbursement.settings.steps.sync'),
    'title'      => 'Approval Workflow',
    'help'       => 'workflow.reimbursement',
    'blurb'      => 'Set who checks a reimbursement, who signs it and who confirms the transfer.',
    'layout'     => 'cards',
    'before'     => 'hr-general.reimbursement.components.object-step-actions',
    'actions'    => \App\Models\Reimbursement\ReimbursementApprovalStep::ACTION_LABELS,
    'action_defaults' => ['accounting' => 'done', 'cashier' => 'done'],
    'scopes'     => \App\Models\Reimbursement\ReimbursementApprovalStep::SCOPE_LABELS,
    'select'     => [
        'field'   => 'signs_as',
        'label'   => 'Signs as',
        'options' => \App\Models\Reimbursement\ReimbursementApprovalStep::SIGNS_AS_OPTIONS,
    ],
    'position'       => false,
    'open_count'     => $openCount,
]])
