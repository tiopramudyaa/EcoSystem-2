---
key: calendar-timesheet-approval
chapter: my-workspace
order: 118
title: Timesheet Approval
summary: Approve or reject project timesheet packages that wait for you, one level at a time.
requires: [calendar.timesheet-approval]
updated: 2026-12-23
---
`Calendar` › `Timesheet Approval` lists the project timesheets that wait for your approval. It is used for the pilot projects that follow the multi-level flow. A package is one employee, one project and one period.

## Who uses this

Project Managers, Project Owners and anyone named as an approver in `Management` › `Flow` › `Timesheet Approval`. You need the `Timesheet Approval` permission in Menu Access to open the page.

## Before you start

- You only see packages whose current level is yours. A package for a later level appears after the earlier levels approve.
- Open `Details` first if you want to check the entries of the package.

## Step by step

1. Open `Calendar` › `Timesheet Approval`. The tab `Waiting for me` lists the packages. `Progress` shows each level and its state.
2. Select `Details` to see every entry of the package by date, time, hours, presence, location and activity.
3. Select `Approve` to approve your level. Or select `Reject`, write the reason and confirm.
4. To approve many at once, tick the packages and select `Approve selected`. Each package is handled on its own. Packages that cannot be approved by you are skipped and listed.
5. The tab `History` shows packages you approved or rejected, with their result.

## Rules to know

- Only the approver of the current level can approve or reject. A later level cannot act before the earlier one.
- When you approve the last level, the submitted entries of the package become `Approved`. They then appear in the `Timesheet Recap`.
- Approving a level that is not the last one keeps the entries `Submitted` and moves the package to the next level. The next approver gets a bell notification.
- Rejecting needs a reason. The submitted entries become `Rejected` with your reason, the package is closed and the employee gets a bell notification. After correcting, the employee submits again and a new package starts at level 1.
- If you are also the employee who submitted, your own level can be approved automatically, depending on the setting `Allow approving your own timesheet`.
- Levels set to `Inform only` never appear in your waiting list.
- On pilot projects the old approve and reject buttons of the timesheet list are blocked, and the message points to this page.
- Entries submitted later in the same period join the package that is still waiting. After a package is approved, a corrected entry starts a new package from level 1, unless the flow is set to keep approved timesheets approved.

## What happens next

Fully approved entries count in `Timesheet Recap`. Rejected entries go back to the employee to correct and submit again.

## Common questions

**I cannot see a package I expected.** It is probably still at an earlier level, or someone else is the approver of its current level. Ask an administrator to check the project in `Management` › `Flow` › `Timesheet Approval`.

**I approved by mistake.** An approved level cannot be taken back here. Ask the next approver to reject it with a reason, so the employee can correct and submit again.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetPackageApprovalController.php, app/Services/TimesheetApprovalFlow.php, app/Http/Controllers/TimesheetController.php, resources/views/calendar/timesheet-approval.blade.php -->
