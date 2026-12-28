---
key: mg-flow-timesheet-approval
chapter: management
order: 19
title: Timesheet Approval
summary: Set the approval levels, rules and pilot projects for multi-level approval of project timesheets.
requires: [management.flow.timesheet-approval]
updated: 2026-12-23
---
`Management` › `Flow` › `Timesheet Approval` sets how project timesheets are approved in levels. A package is one employee, one project and one period. Each package goes through the levels you set, top to bottom.

## Who uses this

Administrators, and any role given `Management` › `Flow` › `Timesheet Approval` in Menu Access. When the page is first installed only EC Administrator has it.

## Before you start

- Choose the pilot projects. The new flow only applies to them. Other projects keep the current approval.
- Check that each pilot project has a Project Manager or a Project Owner. The Project Owner is read by name, so the name must match exactly one active employee.
- Decide who approves when a level has nobody. The default is the Project Owner of the project.

## Step by step

1. Open `Management` › `Flow` › `Timesheet Approval`.
2. In `1. Activation`, tick `Use the multi-level flow` and check the `Start date`.
3. In `2. Approval levels`, choose for each level who approves: `Project Manager`, `Project Owner` or `Specific person`. Set `What they do` to `Approve` or `Inform only`. Use `Add level` for up to 3 levels, or the bin icon to remove one.
4. In `3. Rules`, choose whether people may approve their own timesheet, who is used when a level has no approver, and what happens when an approved timesheet is edited.
5. In `4. Pilot projects`, tick the projects. Use the search box to find one.
6. Select `Save flow`. The card `5. Who approves each pilot project` then shows the result per project. A project marked `Needs attention` has a level without an approver. Fix it before people submit.

## Rules to know

- Up to 3 levels. At least one level must approve. A flow made only of `Inform only` levels is refused.
- A `Specific person` level needs a person. When fallback is a specific person, that person must be chosen.
- With no Project Manager, the Project Owner approves the Project Manager level.
- Two levels in a row that end up with the same person become one step. For example when the Project Owner is also the Project Manager.
- If the approver of a level is the person who submitted: with `Allow approving your own timesheet` on, that level is approved automatically. With it off, the fallback approver takes over.
- A level with no approver uses the fallback. If there is still nobody, the level is flagged on this page, and the package cannot be submitted until the flow is completed.
- The levels run in order. A later level cannot approve before the earlier one. Only the approver of the current level can approve or reject.
- Rejecting needs a reason. The package is then closed as rejected and the levels after it are skipped.
- `Inform only` levels never hold up a package.
- The new flow only applies when it is switched on, the project is a pilot project, and the date is on or after the `Start date`.
- A package keeps the levels it was created with. Saving new settings does not change packages already waiting.
- The edit after approval choice can follow the current Timesheet Review setting, or require approval again from level 1, or keep the timesheet approved.

## What happens next

Approvers see the packages waiting for them in `Calendar` › `Timesheet Approval`. They need the `Timesheet Approval` permission in Menu Access. This page shows who would approve each pilot project.

## Common questions

**A pilot project shows `Needs attention`. What do I do?** Set the Project Manager or Project Owner of the project, or choose a specific fallback person in `3. Rules`.

**Can I turn it off?** Yes. Untick `Use the multi-level flow` and save. Projects return to the current approval.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetApprovalFlowController.php, app/Services/TimesheetApprovalFlow.php, resources/views/management/flow/timesheet-approval.blade.php, database/migrations/2026_12_23_000005_create_timesheet_approval_tables.php -->
