---
key: late-access-request
chapter: work-service
order: 61
title: Late Timesheet Access
summary: Request Closed Period or Back Date access when you missed a timesheet, and how your Head and then RPMO decide it.
requires: [calendar.timesheets, rpmo.periods]
updated: 2026-12-09
---
`Request Late Access` gives you temporary permission to fill in a timesheet you missed. Every request is decided in two steps: your team's Head, then RPMO. There are two types.

| Request Type | What it opens | How long |
|---|---|---|
| `Closed Period` | A whole period that has passed or is closed for your team | Until the deadline RPMO sets |
| `Back Date` | Up to 5 past dates on one project, for `Project` timesheets | 3 days (72 hours) after RPMO approves |

## Who uses this

| Role in the flow | What they do | Who |
|---|---|---|
| Requester | Sends the request and writes the reason | Consultants in the Project and Support teams |
| Approval 1 | Approves or rejects requests from their own team | Holders of `Manage Project Domain` or `Manage Support Domain` (default: Delivery Project Head and Delivery Support Head) |
| Approval 2 | Approves or rejects after the Head | Holders of `Manage Global` (default: Delivery RPMO Head) |
| Viewer | Sees every Project team request without deciding, and can remind the Project Head | Holders of `View Late Access Requests (Project)` under `Calendar` › `Timesheets` (default: none) |

EC Administrator holds all of these permissions. They can be changed in `Control Center` › `Menu Access`.

## Before you start

- Decide which type you need. To fill a `Project` timesheet for an earlier day you need `Back Date`. If that day is in a period that has already passed, you need `Closed Period` first, then `Back Date`.
- `Back Date` needs the `Create Timesheet` and `Log Project Timesheet` functions, and an active project you are a member of.
- Only members of the Project and Support teams can request `Closed Period`. Other roles are refused.
- If you are in the Support team and also log `Project` timesheets, `Closed Period` shows a `For Timesheet` choice: `Project` or `Support`. Choose the one for the missed timesheet.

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
2. Select `Request Closed Period`. The period is already chosen, and `For Timesheet` (when shown) is set to `Project`. Write the reason and select `Submit Request`.
3. Wait until the Head and RPMO approve it.
4. Open `Back Date` again. The date is now accepted. Continue as above.

### As a Head (approval 1)

1. Project team: open `Calendar` › `Timesheets`, select the `Project` tab, then `Late Access Requests`. The number in brackets is how many wait for you. Support team: open `RPMO` › `Period Management` and select `Exception Requests`.
2. On the `Pending` tab, check `Requester`, `Type`, `Period / Date`, `Project` and `Reason`.
3. Select `Approve` or `Reject`, write the `Notes`, then confirm.

### As RPMO (approval 2)

1. Open `RPMO` › `Period Management` and select `Exception Requests`. The window is titled `Late Access Requests`. The row shows the Head's name and note.
2. Select `Approve` or `Reject` and write the `RPMO Notes`.
3. For a `Closed Period`, set the `Access Deadline`. For a `Back Date` there is no deadline to set.
4. Confirm. The `Approved` and `Rejected` tabs keep the history.

### As a viewer (view only)

1. Open `Calendar` › `Timesheets`, select the `Project` tab, then `Late Access Requests`. The number in brackets is how many requests still wait, at the Head or RPMO step.
2. The list shows every Project team request at every step. The `Action` column shows only the status. There are no `Approve` or `Reject` buttons.
3. On a request still `Waiting for Head Approval`, select `Remind Head` to send the Project Head a reminder notification. The row then shows `Head reminded` and the time. A reminder never changes the request status.

## Rules to know

### Both types

- The Head decides first, then RPMO. Notes are required at each step. A rejection ends the flow and the requester reads the reason.
- The reason is required, up to 1000 characters.
- A Head sees only the requests of the team they manage.
- A viewer gets no notifications and cannot decide, not even through another address.
- `Remind Head` works only for Project team requests waiting for the Head, once every 24 hours per request. The reminder goes to every holder of `Manage Project Domain`.
- A Project Head decides in `Calendar` › `Timesheets` when they hold `Manage Project Domain`, can open `Timesheets` and hold `Approve or Reject Project Timesheet`. Otherwise they decide in `Period Management`. A new request notification opens the right place.

### Closed Period

- One request per person per period. While it is pending or still active, another one is refused. After a rejection or expiry, sending it again starts the approvals from the beginning.
- A request for `Project` timesheets is decided by the Project team's Head, one for `Support` timesheets by the Support team's Head. Without the `For Timesheet` choice, the request follows the team of your main role.
- `Closed Period` access for `Project` applies when you log `Project` timesheets, even if your main role is in the Support team.
- The list offers periods that are closed, closed for your team, or older than the previous period.
- RPMO must set a deadline in the future.
- It does not by itself let you back date a `Project` timesheet. You also need `Back Date`.

### Back Date

- Only for `Project` timesheets. `Non Project` is always dated today.
- Always decided by the Project team's Head and then RPMO, also when the requester is in the Support team too. The Support Head does not receive it.
- Only past dates, 1 to 5 per request, all for one project.
- The date must be in a period you can fill: open for your team, or covered by active `Closed Period` access. A period that is current or previous but not opened yet cannot be requested: wait until it is opened.
- A second request for the same date and project is refused while one is pending or active.
- You cannot decide your own `Back Date` request.
- Access lasts 72 hours from the RPMO approval. It ends earlier if your `Closed Period` access for that date ends earlier. If a requested date can no longer be filled when RPMO decides, approval is refused.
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
