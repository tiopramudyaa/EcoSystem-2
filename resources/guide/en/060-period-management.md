---
key: period-management
chapter: work-service
order: 60
title: Period Management
summary: Open and close the monthly reporting period, control each team's part of it and decide late access requests.
requires: [rpmo.periods]
updated: 2026-12-17
---
Period Management controls the monthly reporting periods in which people can fill their timesheets. What you can do on the page depends on the permissions your role has in Menu Access.

## Who uses this

| Permission in Menu Access | What you can do | Given by default to |
|---|---|---|
| `Period Management` (the page) | Open the page: read-only view with the `Audit Log` | Several roles |
| `Manage Global` | Create a period, edit its dates, delete it, open and close it globally, force close a team's part, decide late access requests at the RPMO step | EC Administrator, Delivery RPMO Head |
| `Manage Project Domain` | Open and close the Project part, decide late access requests of the Project team at the first step | EC Administrator, Delivery Project Head |
| `Manage Support Domain` | Open and close the Support part, decide late access requests of the Support team at the first step | EC Administrator, Delivery Support Head |

An administrator can give or remove each permission for any role in `Control Center` › `Menu Access`. A person with both domain permissions gets buttons for both parts.

## Before you start

- A period normally runs from the 21st of one month to the 20th of the next, as in the existing periods.
- A period has a global status (`Global (RPMO)`) and one status for each team (`Project Domain` and `Support Domain`). Each status is `Not Open`, `Open` or `Closed`.
- People can log timesheets only for a period that is open. When they miss the window they ask for late access, and you decide it here.

## Step by step

### Read the page

![The Period Management page with the active period, the global, project and support statuses and the period history](images/guide/period-management.png)

*Screenshot with sample data.*

1. Open `RPMO` › `Period Management`.
2. Read the `Active Period` card. It shows the date range and the status of `Global (RPMO)`, `Project Domain` and `Support Domain`.
3. Read `Period History` below it. Each row shows the period, its date range and the three statuses. The menu in the `Actions` column offers the actions your role may use.

### Create and open a period (Delivery RPMO Head)

1. Select `New Period`. The form is titled `Create New Period`.
2. Choose the `Year` and `Month`, then check the `Start Date` and `End Date`.
3. Confirm the form. The new period appears as a pending period with the status `Not Open`.
4. Select `Open Period Globally`. The status changes to `Open`.

### Open and close your team's part (Project Head and Support Head)

1. Find your team on the `Active Period` card.
2. Select `Open Project Period` or `Open Support Period` so your team can log timesheets.
3. When your team is done, select `Close Project Period` or `Close Support Period` and confirm.

### Close the period for everyone (Delivery RPMO Head)

1. Make sure both the Project and the Support parts are closed. The page reminds you that both must be closed first.
2. Select `Close Period Globally`. The button stays grey until both parts are closed.
3. Confirm.

### Force close a team's part (urgent cases)

1. Select `Force Close Project` or `Force Close Support`.
2. Read the warning in the `Force Close Domain` dialog and confirm.

> [!WARNING]
> Force close cannot be undone, and deleting a period with `Delete Period` removes it permanently. Use both only when you are sure.

### Decide late access requests

![The Late Access Requests window with the Pending, Approved and Rejected tabs and a table of requests](images/guide/period-management-requests.png)

*Screenshot with sample data.*

A Project Head who can also approve Project timesheets decides in `Calendar` › `Timesheets` instead (see the rules below). RPMO and the Support Head decide here.

1. Select `Exception Requests` on the `Active Period` card. The window is titled `Late Access Requests`.
2. On `Pending`, read `Requester`, `Type` (`Closed Period` or `Back Date`), `Period / Date`, `Project` and `Reason`.
3. Select `Approve` and confirm, or `Reject` and write the reason. `Approve All` and `Approve Selected` handle several requests with one confirmation.
4. After the RPMO approval the access is active for 2 days by default. RPMO can change this under `Settings` in the same window.
5. `Approved` and `Rejected` show the history within your scope.

### Check what happened

Select `Audit Log` to see each action with the `Action`, `Actor` and `Timestamp` columns.

### Change the dates or delete a period

In `Period History`, open the menu in the `Actions` column of a row and choose `Edit Period Dates` or `Delete Period`. These appear only if your role allows them.

## Rules to know

- Only one period can be globally open at a time. To open another one, close the open period first.
- A closed period can be opened again, globally or for one team. Opening an already open period is refused.
- A team's part (`Project Domain` or `Support Domain`) can only be opened while the period is globally open.
- `Close Period Globally` is refused while the Project or the Support part is still open. `Force Close` closes one team's part even though people may still be working in it, and it works on any period that has been opened globally.
- A new period is refused if the same year and month already exist, or if its dates overlap another period. Changing the dates follows the same rule, and the end date must be after the start date.
- `Delete Period` removes the period together with its audit entries and its `Closed Period` requests. `Back Date` requests are kept. It does not check whether timesheets belong to it, so delete only a period that was created by mistake.
- Every open, close, force close and date change is written to the period's `Audit Log`.
- These period limits apply to people whose role belongs to the Project or Support team. Roles that belong to neither team can log timesheets without them.

- **Where the first step happens.** For the Project team, a holder of `Manage Project Domain` who can also open `Timesheets` and holds `Approve or Reject Project Timesheet` decides in `Calendar` › `Timesheets`, on the `Project` tab under `Late Access Requests`. For them `Exception Requests` is not shown here, and a note links to the new place. Anyone without those timesheet permissions keeps deciding here. `Open Project Period` and `Close Project Period` stay on this page.

## What happens next

The employee is notified of the decision. Once both the Head and RPMO have approved, the employee can use the requested period or dates until the access ends. A closed period accepts no new timesheets without an approved late access request.

## Common questions

**I cannot see `New Period`.** Creating periods needs the `Manage Global` permission. Ask your administrator.

**`Close Period Globally` is grey.** The Project and Support parts must both be closed first.

**Someone cannot submit a closed period's timesheet.** If the case is special, they send `Request Late Access` from `Calendar` › `Timesheets`, and it must be approved by their Head and then by RPMO. The full flow is in [[late-access-request]].

<!-- sources: routes/web.php, app/Http/Controllers/PeriodManagementController.php, app/Services/PeriodService.php, resources/views/rpmo/periods/index.blade.php -->
