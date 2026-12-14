---
key: leave-permit-management
chapter: human-capital
order: 80
title: Leave & Permit Management
summary: Review leave and permit applications, manage leave types and quotas, and read reports.
requires: [hr_general.leave_permit]
updated: 2026-12-14
---
`Leave & Permit` is the HR page where applications are reviewed, leave types and quotas are managed, and reports are read. Employees apply from My Leave & Permit.

## Who uses this

HR staff and administrators who handle leave and permit.

## Before you start

Open `Human Capital` › `Leave & Permit`. The page can have five tabs, depending on your access: `Approval Inbox`, `Master Data Leave Type`, `All Employee Quotas`, `Reports & Analytics` and `Settings`. A counter on the page shows how many requests are pending.

## Step by step

### How the approval works

A request goes through the steps set in the `Settings` tab. The default is two steps: `HR Review`, where HR checks the leave balance and the completeness of the request, and `Supervisor Approval`, where the employee's direct supervisor decides on operational needs. Only the person named on the step that is waiting can decide. Supervisors who do not hold the Leave & Permit menu decide from `My Approvals`.

When the last step approves, the employee, the supervisor and the backup are notified and the leave record is updated. The employee must hand over the work to the backup before the leave begins.

### Review an application

1. Open `Approval Inbox`. Use the funnels on `Employee`, `Type` and `Status` to narrow the list.
2. Check `Period`, `Total Days` and `Quota Limit Check`, which tells you whether the request is within the remaining quota.
3. Select the application to open `Application Review Details`. Read the reason and open the supporting document if there is one.
4. Check the `Backup` and the handover notes. `No backup needed` means the employee confirmed with their supervisor that none is needed. A request that came with short notice or as an urgent exception shows a coloured box with the employee's justification: read it before you approve.
5. Type your remarks in `HR Notes / Feedback`. They are required when you reject or ask for an edit.
6. Select `Approve`, `Reject` or `Ask for Edit`. The buttons show only when it is your turn. With `Ask for Edit` the employee is asked to revise the request, and the approval starts again from the first step after they save.

The status filter offers `All Statuses`, `Pending Only`, `Approved`, `Revision Requested` `Rejected`, and `Cancelled / Dibatalkan`. The `Application Activity Log` shows each step.

> [!NOTE]
> If you also have edit access, `Edit Details (HR Override)` lets you correct the details of an application.

### Log leave on behalf of an employee

1. Select `Log Leave / Permit` at the top of the page.
2. Choose the employee and the leave type.
3. Enter the dates. The days are previewed and checked against the quota.
4. Name a backup if you want one recorded. The notice and backup rules do not block you here, but the notice level is still recorded.
5. Submit the form. The request still goes through the approval steps.

### Manage leave types

1. Open `Master Data Leave Type`.
2. Select `Add New Leave Type`, or edit an existing one.
3. Fill in `Code`, `Category`, `Leave Type Name` and `Default Quota (Days)`. Set `Min Service Period`, `Paid Status`, `Gender Target`, whether a file attachment is required, and a description.
4. Tick `Requires a backup` for types where the employee must name a colleague and write handover notes, and `Requires advance notice` for types that must follow the notice days in `Settings`. CTH, CMN, CTU, CSK, CAS, CIM, CKM, CKA and CMA have both ticked by default.
5. Save. Each type can be switched between `Active` and `Nonactive`.

### Set the notice rules and the workflow

1. Open the `Settings` tab. It shows only if you have the Edit box of the `Master Data Leave Type` tab.
2. In `Approval Workflow`, add, reorder or change the steps. Choose `Employee's supervisor` for the supervisor step, with a position as the fallback when an employee has no supervisor. Save.
3. In `Advance Notice Rules`, set `Standard notice (days)` (default 30), `Minimum notice (days)` (default 14) and the justification length. Tick `Allow urgent exceptions` to let employees send a request below the minimum with a justification; untick it to refuse them. Save. Calendar days before the minimum are greyed out for employees in the request form; with exceptions on, the form offers an `This is an urgent case` box that unlocks them.

### Check quotas and reports

- `All Employee Quotas` lists every employee's quota. Filter by employee name or ECI and open a row for detail.
- `Reports & Analytics` shows totals such as approved days taken and rejected or revised requests, with tables per employee and per leave type.

You can use `Export` on the page to download applications.

## Rules to know

- A request is decided step by step by the people named on the workflow. Nobody can decide their own request.
- The steps are copied onto a request when it is sent. Changing the workflow affects new requests only. Requests sent before this workflow existed keep the old rule: a holder of the Approval Inbox Edit box decides them.
- The first step needs a person to exist: a supervisor step with no supervisor and no fallback position blocks the employee from sending the request.
- Notice is counted in calendar days from today to the first day of leave: 30 days or more is on time, 14 to 29 days is short notice, under 14 days is an urgent exception. Short notice and urgent exceptions need a justification.
- The backup must be an active colleague who is not on a pending or approved leave in the same dates.
- Saving an edit made by the employee restarts the approval from the first step.
- Imported `Cancelled / Dibatalkan` applications appear in history. They cannot be edited or decided, and they use no quota.
- Only an application with status `pending` can be approved, rejected or sent back for revision. An application that is already approved, rejected or in revision cannot be decided again, and the screen explains its current status.

## What happens next

The employee sees the decision in My Leave & Permit. Approved leave shows as `Leave / Permit` in the attendance recap, see [[attendance-management]].

## Common questions

**Why can't I approve?** It must be your turn: you are named on the step that is waiting. For requests sent before the workflow existed you need edit access on the Approval Inbox tab. Without it you can only read.

**What does a quota warning mean?** The requested days exceed the remaining balance of that leave type.

## Related topics

- [[attendance-management]]
- [[overtime-management]]

<!-- sources: routes/hr-general.php, resources/views/hr-general/leave-permit/index.blade.php, resources/views/hr-general/leave-permit/components/modal-review.blade.php, resources/views/hr-general/leave-permit/components/modal-type-form.blade.php -->
