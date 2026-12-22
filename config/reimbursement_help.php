<?php

/*
|--------------------------------------------------------------------------
| Bantuan (?) untuk Reimbursement Settings
|--------------------------------------------------------------------------
| Isi popover bantuan. Satu entri per bagian layar, dikunci dengan `key` yang dipakai
| di @include('hr-general.reimbursement.components.help-tip', ['key' => ...]).
|
| mode:
|   'guided'  : penjelasan + arahan (nilai yang disarankan, akibat bila salah, tombol "Use recommended")
|   'explain' : penjelasan saja
|
| Bidang entri:
|   title        judul popover (sama dengan judul bagian di layar)
|   what         satu atau dua kalimat: fungsi bagian ini
|   options      daftar [label, penjelasan] untuk tiap pilihan yang tampil di layar
|   recommended  ['text' => alasan, 'values' => [nama input => nilai]]. `values` hanya mengisi
|                input di layar; tidak pernah menyimpan. Nama input harus ada di form (diuji).
|   risk         akibat bila salah memilih
|   topic        kunci topik panduan (bawaan: `topic` di bawah)
|
| Teks harus cocok dengan perilaku kode. Jangan memakai tanda pisah panjang.
*/

use App\Models\ObjectFund\ObjectFlowSetting;
use App\Services\ObjectFund\ObjectAccessPolicy;

return [
    'mode'  => 'guided',
    'topic' => 'reimbursement-management',

    'items' => [

        // ── Reimbursement Rules ───────────────────────────────────────────
        'rules.main' => [
            'title' => 'Reimbursement Rules',
            'what'  => 'Limits and required fields checked when an employee submits a reimbursement. They apply to documents submitted from now on; documents already submitted keep the rules they were submitted under.',
            'options' => [
                ['0', 'Means no limit.'],
                ['Flag', 'The document is accepted and highlighted for the approver.'],
                ['Block', 'The document is refused and the employee sees the reason.'],
            ],
            'risk' => 'A rule set to block does nothing while its limit is 0. The page warns you when that happens.',
        ],

        'rules.printed' => [
            'title' => 'Printed Document',
            'what'  => 'The company name and letterhead that appear on the printed reimbursement form and the Excel export.',
            'risk'  => 'Changing them affects every printout from now on, including documents printed again later.',
        ],

        'rules.dates' => [
            'title' => 'Dates & Deadlines',
            'what'  => 'Which request dates and receipt dates are accepted, and whether a closed reporting period can still receive documents.',
            'options' => [
                ['Request date', 'Not a setting. My Reimbursement always uses today, and New RB accepts any date.'],
                ['Closed reporting period', 'Ignore allows everything. Block employees only still lets users with Edit or Delete access act. Block everyone has no exception.'],
                ['Maximum receipt age (days)', 'How old a receipt may be, counted back from the request date. A receipt can never be dated after the request.'],
            ],
            'recommended' => [
                'text'   => 'Set the maximum receipt age to match how fast your employees normally submit.',
            ],
            'risk' => 'A very short receipt age with Block refuses honest late submissions. Zero removes the limit.',
        ],

        'rules.amounts' => [
            'title' => 'Items & Amounts',
            'what'  => 'Size limits for one document: number of items, smallest item, and largest total.',
            'options' => [
                ['Maximum items per document', 'Blocks when exceeded.'],
                ['Minimum amount per item', 'Smaller items are flagged, never blocked.'],
                ['Maximum total per document', 'Applies to documents in IDR. Choose below whether exceeding it is flagged or blocked.'],
            ],
            'risk' => 'Blocking a total only works while the maximum is above 0.',
        ],

        'rules.evidence' => [
            'title' => 'Evidence & Completeness',
            'what'  => 'What proof an item must carry: a supporting document link, a receipt number, a minimum title length, and which link hosts are accepted.',
            'options' => [
                ['Require a supporting document link', 'Off means a missing link is only flagged.'],
                ['Require a receipt number', 'Off means items without one are flagged.'],
                ['Allowed link hosts', 'Comma separated; a full address is trimmed to its host. Empty accepts any link, but only while a link is not required.'],
            ],
            'risk' => 'Requiring everything makes submission slower. Start by flagging, then require what approvers keep asking for.',
        ],

        'rules.approval' => [
            'title' => 'Approval Rules',
            'what'  => 'Whether a requester may approve their own document, whether approvers may change amounts, and who is suggested when self-approval is blocked.',
            'options' => [
                ['Allow self-approval', 'A requester who holds an approver position may approve their own document. It is always flagged.'],
                ['Approvers may adjust amounts', 'Only while the document waits for their own step. Every change is flagged and logged.'],
                ['Fallback approver position', 'Suggested to the person who is blocked when self-approval is off.'],
            ],
            'recommended' => [
                'text'   => 'Keep self-approval off so every document is seen by a second person.',
                'values' => ['allow_self_approval' => false],
            ],
            'risk' => 'With self-approval on and only one active step, a requester can take their own document to approved unseen.',
        ],

        'rules.timesheet' => [
            'title' => 'Timesheet to Reimbursement',
            'what'  => 'Who receives the money and how paid days are counted when a reimbursement is created from timesheets. Amount = paid days times the daily rate.',
            'options' => [
                ['Pay to', 'Each employee: one document per person. One coordinator: one person receives the money for everyone listed.'],
                ['Daily rate', 'One rate per timesheet type. A type with an empty rate is not paid.'],
                ['Paid presence', 'All presence, or only entries marked On Site.'],
                ['Minimum hours for one day', 'A date counts only when its hours reach this number. 0 counts any duration.'],
                ['Count non-working days', 'Whether weekends and holidays with entries are paid.'],
            ],
            'recommended' => [
                'text'   => 'Pay each employee directly, so the money reaches the person who did the work.',
                'values' => ['ts_payee_mode' => 'each'],
            ],
            'risk' => 'With one coordinator, the company cannot see in the system that each person received their share.',
        ],

        // ── Objects and Funds ─────────────────────────────────────────────
        'object.main' => [
            'title' => 'Objects and Funds',
            'what'  => 'Each reimbursement item is charged to an Object: an Office, a Project, or a Support ticket. The Object decides who approves, which fund is checked and which IO the money comes from. Reimbursement always uses Objects; the switch for cash advances is in Cash Advance Settings.',
            'recommended' => [
                'text' => 'Complete the Setup checklist first: responsible persons for offices, fallback approvers, and allocations where you want a fund checked.',
            ],
            'risk' => 'An office without a responsible person, or a project or ticket with no approver and no replacement, cannot receive a submission.',
        ],

        'object.checklist' => [
            'title' => 'Setup checklist',
            'what'  => 'Shows what is still missing before the Object concept works well, such as an office without a responsible person.',
        ],

        'object.project_approvals' => [
            'title' => 'Project approvals',
            'what'  => 'Who approves items charged to a project. They are assigned automatically at submission and do not change afterwards.',
            'options' => [
                ['Project Admin approves / Project Manager approves', 'Each can be turned on or off. At least one must stay on while Objects are in use.'],
                ['Order', 'Which of the two is asked first.'],
                ['Admin replacement', 'Used when the project has no Project Admin, or the requester is the Project Admin.'],
                ['Manager replacement', 'Used when the project has no Project Manager, or the requester is the Project Manager. The manager step cannot be skipped.'],
            ],
            'recommended' => [
                'text'   => 'Admin first, then Manager: the admin checks the paperwork, the manager approves the spending. Set both replacements, and choose two different people.',
                'values' => [
                    'project_admin_enabled'   => true,
                    'project_manager_enabled' => true,
                    'project_order'           => ObjectFlowSetting::ORDER_ADMIN_FIRST,
                ],
            ],
            'risk' => 'Without a replacement, a project with no approver cannot receive a submission; the employee is told why. If both replacements are the same person, a project with no Admin and no Manager gets only one approval.',
        ],

        'object.support_approvals' => [
            'title' => 'Support approvals',
            'what'  => 'Who approves items charged to a support ticket.',
            'options' => [
                ['Ticket Lead approves', 'The lead set on the ticket.'],
                ['Support Manager approves', 'An additional manager step, if your structure needs one.'],
                ['Fallback', 'Used when a ticket has no one to approve.'],
            ],
            'recommended' => [
                'text'   => 'Keep the Ticket Lead on. Add the Support Manager only if tickets need a second review.',
                'values' => ['support_lead_enabled' => true],
            ],
        ],

        'object.access' => [
            'title' => 'Who can charge costs to a project or ticket',
            'what'  => 'Decides who may choose a project or ticket on a reimbursement or cash advance. The check is on the document owner, also when HR creates the document for them. Office is not restricted.',
            'options' => [
                [ObjectAccessPolicy::MODE_LABELS[ObjectAccessPolicy::TEAM], 'The lead and members of that project or ticket, as set in the Project and Ticket menus.'],
                [ObjectAccessPolicy::MODE_LABELS[ObjectAccessPolicy::LEAD], 'Only the lead (project manager, delivery manager and the like, or the ticket lead).'],
                [ObjectAccessPolicy::MODE_LABELS[ObjectAccessPolicy::EVERYONE], 'Any employee.'],
            ],
            'recommended' => [
                'text'   => 'Team for both. People who work on a project or ticket can charge to it, and people who do not cannot. Use an exception for the rare ticket that everyone may use.',
                'values' => [
                    'access_project' => ObjectAccessPolicy::TEAM,
                    'access_support' => ObjectAccessPolicy::TEAM,
                ],
            ],
            'risk' => 'Lead only means members cannot charge until the lead acts for them. Everyone allows charging to a project the employee does not work on.',
        ],

        'object.policy' => [
            'title' => 'When an amount exceeds the remaining fund',
            'what'  => 'What happens when a document is larger than what is left in the fund, set separately for Project, Office and Support.',
            'options' => [
                ['Warn', 'The document is accepted if the requester writes a reason (at least 10 characters). Approvers see the reason and the document is marked Over fund allocation.'],
                ['Block', 'The document is refused.'],
            ],
            'recommended' => [
                'text'   => 'Start with Warn everywhere. Move an Object type to Block once its fund is a hard limit.',
                'values' => [
                    'policy_project' => ObjectFlowSetting::POLICY_WARN,
                    'policy_office'  => ObjectFlowSetting::POLICY_WARN,
                    'policy_support' => ObjectFlowSetting::POLICY_WARN,
                ],
            ],
            'risk' => 'An Object without a fund is never checked, whichever you choose. Under Block, the last approval is refused when the fund is short.',
        ],

        'object.offices' => [
            'title' => 'Office funds and responsible person',
            'what'  => 'Each office needs a responsible person who approves its items. A monthly fund is optional.',
            'options' => [
                ['IO', 'Where the money comes from. It is filled in automatically on each reimbursement item charged to this office; the requester cannot change it.'],
                ['Responsible person', 'Choose the role, then the person.'],
                ['Fund active', 'Only offices with this on have a fund that is checked. The monthly amount follows the date of the document.'],
            ],
            'risk' => 'An office without a responsible person cannot receive a submission.',
        ],

        'object.allocations' => [
            'title' => 'Project and support fund allocations',
            'what'  => 'The amount that may be reimbursed for one project or ticket, optionally per category such as Transport. The fund decreases only when a document is fully approved.',
            'options' => [
                ['Typed amount', 'You enter the amount.'],
                ['Project plan (read only)', 'Projects only. The amount follows the released amount of a cost line in the project Plan Cost (or its budget when nothing is released) and updates by itself. The plan is never changed.'],
                ['Category', 'Empty means one general allocation for every category without its own.'],
            ],
            'recommended' => [
                'text' => 'Use Project plan when the Plan Cost is maintained, so the fund and the plan do not drift apart. For support, allocate to the support contract so its tickets share one fund. Add an allocation to a single ticket only as an exception; it then replaces the contract fund for that ticket.',
            ],
            'risk' => 'An allocation cannot be set lower than what approved documents already used. A project or ticket without an allocation is not checked.',
        ],

        'object.exceptions' => [
            'title' => 'Exceptions for one project or ticket',
            'what'  => 'A different "who can charge" rule for a single project or ticket. It replaces the default above for that one only.',
            'recommended' => [
                'text' => 'Use sparingly, for example one ticket that every employee may charge to. Remove an exception when it is no longer needed.',
            ],
            'risk' => 'Removing an exception returns the project or ticket to the default rule immediately.',
        ],

        // ── Approval Workflow ─────────────────────────────────────────────
        'workflow.reimbursement' => [
            'title' => 'Approval Workflow',
            'what'  => 'Who handles a reimbursement and what each of them does. The reviewers from the Object come first, then the steps ticked for that Object under Used for.',
            'options' => [
                ['Signs as', 'The title above the person\'s signature box. Direksi is shown as Approver.'],
                ['Can do', 'Approve & sign puts a signature box on the document. Approve, not printed approves without a signature box. Review only checks without signing. Mark transfer done runs after full approval and confirms the money was sent.'],
                ['Employee', 'One or more people. One of them is enough. If an Approve & sign step has several people, the requester chooses who signs.'],
                ['Used for', 'Which Objects use the step: Branch, Project, Support. A document with more than one kind of Object gets the steps of all of them.'],
            ],
            'recommended' => [
                'text' => 'Approve & sign for GA Approver and Direksi, and Mark transfer done for Accounting and Cashier.',
            ],
            'risk' => 'Do not add project, ticket or office approvers here. They are assigned from the Branch, Project and Support sections, and the same person would be asked twice.',
        ],
    ],
];
