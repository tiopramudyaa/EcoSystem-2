---
key: late-access-request
chapter: work-service
order: 61
title: Late Timesheet Access
summary: Request Closed Period or Back Date access when you missed a timesheet, and how your Head and then RPMO decide it.
requires: [calendar.timesheets, rpmo.periods]
updated: 2026-12-28
---
`Request Late Access` gives you temporary permission to fill in a timesheet you missed. Every request is decided in two steps: your team's Head, then RPMO. There are two types.

| Request Type | What it opens | How long |
|---|---|---|
| `Closed Period` | A whole period that has passed or is closed for your team | 2 days (48 hours) after RPMO approves, unless RPMO changed the setting |
| `Back Date` | Up to 5 past dates on one project, for `Project` timesheets | The same duration as `Closed Period` |

## Who uses this

| Role in the flow | What they do | Who |
|---|---|---|
| Requester | Sends the request and writes the reason | Consultants in the Project and Support teams |
| Approval 1 | Approves or rejects requests from their own team | Holders of `Manage Project Domain` or `Manage Support Domain` (default: Delivery Project Head and Delivery Support Head) |
| Approval 2 | Approves or rejects after the Head | Holders of `Manage Global` (default: Delivery RPMO Head) |

EC Administrator holds all three permissions. They can be changed in `Control Center` › `Menu Access`.

## Before you start

- Decide which type you need. To fill a `Project` timesheet for an earlier day you need `Back Date`. If that day is in a period that has already passed, you need `Closed Period` first, then `Back Date`.
- `Back Date` needs the `Create Timesheet` and `Log Project Timesheet` functions, and an active project you are a member of.
- Only members of the Project and Support teams can request. Other roles are refused.

## Step by step

### Back date a day in an open period

![The Request Late Access window on the Back Date type with one chosen date, the project list and the reason](images/guide/late-access-backdate-request.png)

*Screenshot with sample data.*

1. Open `Calendar` › `Timesheets` and select `Request Late Access`.
2. Under `Request Type`, choose `Back Date`.
3. Pick the `Date`. It is added below the field. Add more dates if you need them.
4. Choose the `Project`, write the `Reason / Notes` and select `Submit Request`.
5. Follow it in `My History`: it waits for the Head, then for RPMO. Once approved it shows as `Active` with the time remaining.
6. Select `Create Timesheet`, choose `Project`, then pick the day marked `(back date)` in `Submit Date`.
7. Fill in the rest and select `Save Timesheet`, then submit the draft before the access ends.

![The Log Working Hours form with a back dated Submit Date, the Back dated label and the access deadline](images/guide/timesheets-log-backdate.png)

*Screenshot with sample data.*

### When the period has already passed

![The notice saying the period has passed and a Closed Period request is needed first, with the Request Closed Period button](images/guide/late-access-passed-notice.png)

*Screenshot with sample data.*

1. If you pick a date in a passed period, you see: "This period has already passed, so you can't back date yet." The date is not added.
2. Select `Request Closed Period`. The period is already chosen. Write the reason and select `Submit Request`.
3. Wait until the Head and RPMO approve it.
4. Open `Back Date` again. The date is now accepted. Continue as above.

### As a Head (approval 1)

1. Project team: open `Calendar` › `Timesheets`, select the `Project` tab, then `Review Late Access`. Support team: open `RPMO` › `Period Management` and select `Exception Requests`. The window is titled `Late Access Requests`.
2. On the `Pending` tab, check `Requester`, `Type`, `Period / Date` and `Project`. Select `View reason` to read the requester's reason.
3. Select `Approve` and confirm. To reject, select `Reject` and write the `Reason`.
4. To approve several at once, tick them and select `Approve Selected`, or select `Approve All` without ticking any. You confirm once.

### As RPMO (approval 2)

1. Open the same window. The row shows the Head's name. `View reason` opens the reason and the Head's note.
2. Select `Approve`, `Approve Selected` or `Approve All` and confirm. The dialog shows until when the access stays active.
3. To reject, select `Reject` and write the `Reason`. Rejecting is done one by one.
4. The `Approved` and `Rejected` tabs keep the history.

### Change the settings (RPMO)

1. Open the `Late Access Requests` window and select `Settings`.
2. Under `Access duration`, choose a number of days or a fixed deadline. A fixed deadline that has passed falls back to the number of days.
3. Choose whether `Reason when requesting` and `Notes when approving` are required, optional or not asked. By default the reason is required and the notes are not asked.
4. Under `Reason and notes in the approval list`, choose `Show` for a `Reason` column, `Hide, open with View reason` (default), or `Hide`. Hidden text stays saved.
5. Set when the employee is reminded to fill in the timesheet, up to 5 reminders. The examples show the resulting times.
6. Select `Save settings`. Access that is already approved keeps its end time.

## Rules to know

### Both types

- The requester is reminded while the access is active and the timesheet is not submitted yet. By default: 2 hours after approval, at 17:30 the same day and at 09:00 the next day. A reminder counted in hours is skipped when it falls outside 08:00 to 17:00.
- The Head decides first, then RPMO. A note is required when rejecting, and when approving only if RPMO set it as required. A rejection ends the flow and the requester reads the reason.
- The reason is required by default, up to 1000 characters. RPMO can make it optional or stop asking for it.
- A Head sees only the requests of the team they manage.
- A Project Head decides in `Calendar` › `Timesheets` when they hold `Manage Project Domain`, can open `Timesheets` and hold `Approve or Reject Project Timesheet`. Otherwise they decide in `Period Management`. A new request notification opens the right place.

### Closed Period

- One request per person per period. While it is pending or still active, another one is refused. After a rejection or expiry, sending it again starts the approvals from the beginning.
- The list offers periods that are closed, closed for your team, or older than the previous period.
- It does not by itself let you back date a `Project` timesheet. You also need `Back Date`.

### Back Date

- Only for `Project` timesheets. `Non Project` is always dated today.
- Only past dates, 1 to 5 per request, all for one project.
- The date must be in a period you can fill: open for your team, or covered by active `Closed Period` access. A period that is current or previous but not opened yet cannot be requested: wait until it is opened.
- A second request for the same date and project is refused while one is pending or active.
- You cannot decide your own `Back Date` request.
- Access lasts as long as the Late Access setting, counted from the RPMO approval. It ends earlier if your `Closed Period` access for that date ends earlier. If a requested date can no longer be filled when RPMO decides, approval is refused.
- While access is active you can save, edit and submit entries on that date and project. Times must not overlap, and the activity must be running on that date. The location is the one captured when you save.
- If the period is closed after the approval, saving a new entry and submitting are refused until you also have `Closed Period` access. An existing draft can still be edited on the same date.
- After access ends, the draft cannot be edited or submitted. Send a new request for the same date and project, or delete the draft.
- A back dated entry stays a `Project` timesheet. Moving it to another project needs access for that project.
- EC Administrator and RPMO Head can still edit or submit an existing back dated entry after access ends, as long as the project is not changed.

## What happens next

You are notified at each decision. Approved access works only for you, for what you requested, until it ends. Submitted timesheets follow the normal approval.

## Common questions

**I picked a date and got a notice that the period has passed.** Request `Closed Period` for that month first. After approval, request `Back Date`.

**My `Closed Period` was approved but `Submit Date` still shows only today.** For `Project` timesheets also request `Back Date`.

**The `Request Late Access` button is missing.** It appears for people who create their own timesheets, not on the approval page.

**My access ran out before I submitted.** Send a new request and explain why.

<!-- sources: app/Services/PeriodService.php, app/Services/TimesheetBackdateService.php, app/Http/Controllers/PeriodManagementController.php, app/Http/Controllers/TimesheetBackdateController.php, app/Http/Controllers/TimesheetController.php, resources/views/calendar/timesheets.blade.php, resources/views/rpmo/periods/index.blade.php -->
