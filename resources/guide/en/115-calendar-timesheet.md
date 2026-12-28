---
key: calendar-timesheet
chapter: my-workspace
order: 115
title: Timesheets
summary: Log hours on a project, a ticket or office work, send project and office entries for approval and ask for late access.
requires: [calendar.timesheets]
updated: 2026-12-28
---
`Calendar` › `Timesheets` is where you log working hours and send them for approval.

## Who uses this

Employees who have `Timesheets` under `Calendar`. Heads and approvers use the same page to review their team.

## Before you start

- Know the project or ticket, the date, the start and end time and what you did.
- For `Support` the timesheet only records your work. To use your Mandays quota you claim those entries afterwards in `Calendar` › `Claim Mandays`.
- The `Create Timesheet` button appears only if your role allows it. If it is missing, ask your administrator.
- The types you can log (`Project`, `Non Project`, `Support`, `Office`) depend on your roles. See `Rules to know`. If a type is missing, ask your administrator.

## Step by step

### Log your working hours

![The Timesheets page with the period, summary cards, the Create Timesheet button and the list of entries with their status](images/guide/timesheets.png)

*Screenshot with sample data.*

1. Open `Calendar` › `Timesheets`. The chip next to the buttons shows the reporting period, for example `October 2026`, and whether it is `Open`.
2. Select `Create Timesheet`. The form is titled `Log Working Hours`.

3. Choose the `Type`: `Project`, `Non Project`, `Support` or `Office`.
4. For `Support`, set the `Activity Date`, which is the day the work happened. `Total Working Hours` shows everything you have logged on that date, including this entry, out of 16 hours. For the other types, check the `Submit Date`. The `Reporting Period` is filled in for you.
5. Check the start and end `Time`. For a new entry they are filled in from your attendance on that date: the check-in and check-out time, with a note such as `From attendance 08:03 to 17:30`. Without a usable attendance they start at `08:00` and `17:00`, and the note says why. You can change either time. The form shows the `Duration`. The end time must be later than the start time. The time list opens below the field, or above it when there is more room there, so it is never cut off.
6. For `Support`, choose the `Ticket`. The `Customer` fills in from it. Tick `On Site` if you worked at the customer's site, and fill in `Location` with the place you worked. `Location` is required, and so is your device location: the form asks your browser for it, as for `Project`. If the start and end time overlap another Project, Non Project or Support entry of yours on that date, the form tells you which time is already used and does not save.
7. Describe the work in `Work Description`. `Notes` is optional.
8. Select `Save Timesheet`. The entry starts as `Draft`, and you can still edit or delete it.

For `Project`, choose the `Project` and `Activity`, then `Presence` and `Location`, and describe the work in `Activity Detail`. `Non Project` is the same without `Project` and `Activity`. For a `Project` entry, `Location` follows `Presence`: pick from a list when `Remote`, and it is filled from the project when `On-site`. `Office` asks for `Presence` and `Location`.

### Delete a draft

1. Tick the checkbox of your `Draft` entries.
2. Select `Delete` above the list and confirm in the `Delete Timesheets` dialog.

This is the only way to delete on this page. `Timesheet Detail` and the right-click menu have no `Delete`, and the approval view has none either.

### Send for approval

1. Select the draft entries in the list.
2. Select `Submit Timesheets` and confirm.
3. The status becomes `Submitted`, and you can no longer edit it.

`Support` entries are not sent this way. They are claimed in `Calendar` › `Claim Mandays`, and the claim is what your Head approves. Their status follows the claim and uses claim wording: `Not claimed` while unclaimed, `Claim pending` while the claim waits, `Claimed` once it is approved. The `Claim` column next to `Status` links to the claim. If the claim is rejected the entries return to `Not claimed` and show `Returned from` the claim, with the reason on hover and in `Detail`. The `Period` column is the reporting period of the claim, so it stays empty until the entry is claimed.

The cards above the list count your entries per status. On the `Support` tab they count Support entries only and read `Not claimed`, `Claim pending`, `Claimed` and `Rejected`, and a note reminds you that the quota is used in `Claim Mandays`. In the `Support` list, `Ticket Description` is the description of the ticket and `Work Description` is what you wrote in the entry. Select any row to open `Timesheet Detail`, the full entry in a window (Project rows also show a GPS map); right-click and `Detail` does the same. The window has `Edit` for your own `Draft` or `Rejected` entry, and `Review` when you approve it. To tick rows for a bulk action, use the checkbox.

### Ask for late access

1. Select `Request Late Access` and choose `Closed Period` or `Back Date`.
2. `Closed Period` asks for the period and the reason. `Back Date` asks for up to 5 past dates, the project and the reason.
3. Send it. Your Head decides first, then RPMO. See [[late-access-request]].

> [!NOTE]
> If you are allowed to approve timesheets, you also see `Approve` and `Reject`, including for several entries at once. Always write a clear reason when you reject.

### Export timesheets

1. On `Calendar` › `Timesheets`, choose `Export Timesheet` above the list. The button appears only for people who may approve timesheets and hold the `Export Timesheet` function in `Menu Access`. A window opens.
   In `Rows`, keep `As shown in the table` to export what the list shows with its filters, or choose a reporting period (21 to 20) or `Custom range` with `From` and `To`. For a period or range, also set `Type`, `Status` (starts at `Approved`), `Project` and `Employee`. Choose `Next`; `Cancel` or the Esc key closes the window.
2. A second window titled `Export Timesheet (type)` opens. It shows the `Template` list and every `Fields` checkbox.
3. Tick the fields you want in the file. Type in `Search fields` to find one in a long list. `Select all` ticks every field and `Unselect all` unticks them.
4. To reuse this choice, type a name under `Save these fields as a template`, choose `Personal` or `Global` and choose `Save`. The template then appears in the `Template` list, marked `(Personal)` or `(Global)`.
5. Next time, open the same window and pick the template in `Template`. Its fields are ticked for you. `Global` templates made by colleagues are in the same list. Choose `Delete` to remove a template of yours you no longer need.
6. Choose `Export`. The file contains only the ticked fields. `Reimbursement No.` shows the reimbursement that holds the entry, or `-`. The Support layout does not have it.

### Print or save as PDF

1. Filter the list the way you want it: type tab, status card, column filters, date range and sort.
2. Choose `Print / PDF` above the list. The button appears only if you hold the `Export Timesheet` function in `Menu Access`, and only while the list shows the entries of one person. On your own list that is always so. On the approval page, filter the `Employee` column to one person first. With several people on screen, or no entries, the button is hidden.
3. A new tab opens with a PDF of the entries the list shows, in the same order, with the total duration at the bottom. Use the viewer to print it or save it. If your browser blocks the new tab, the file is downloaded instead.

The PDF has the columns `Date`, `Time`, `Duration`, `Type`, `Project / Ticket`, `Activity`, `Description` and `Status`. If there are no entries for the current filters, you get a message and no file. Printing is limited to 2000 entries at a time: narrow the filters to print more.

### Create a reimbursement from timesheets

People with the `Reimbursement - Create from timesheets` permission also see `Create RB` above the list. It turns approved entries into reimbursements: days times the daily rate from Reimbursement Settings. An entry used in a reimbursement is not paid again.

## Rules to know

These rules are checked when you save or submit. If one is broken, nothing is saved.

### For every entry

- On your own timesheet list and on the approval page (`All` tab), every column header opens a panel to search or filter that column (`Type` offers a list, `Duration` a minimum and maximum in hours) and the arrow next to it sorts the list. A lit funnel means the column is filtered.
- In the `All` tab, the `Type` column shows whether each entry is `Project`, `Non Project`, `Support` or `Office`. On the approval page `Action By` names who acted on the entry: the approver or rejecter, or its owner while it is a draft or submitted. A `Support` entry is approved through its claim, so it names the person who approved the claim. Rejections made before this column existed have no name.
- Creating a timesheet needs the `Create Timesheet` function in `Menu Access`. Without it the request is refused, even if it is sent directly.
- Which types you can log is set per type in `Menu Access`, under `Timesheets`: `Log Project Timesheet`, `Log Non Project Timesheet`, `Log Support Timesheet` and `Log Office Timesheet`. The tabs and the `Type` choices show only the types you hold, combined from all your roles. If you hold none, the page shows a notice and `Create Timesheet` is hidden. There is no "all types" fallback. Saving, editing or submitting your own entry of a type you do not hold is refused, even if sent directly.
- By default `Log Project` and `Log Non Project` go to Delivery Project Head, Delivery Project User and Helpdesk, `Log Support` to Delivery Support User, Delivery Support Head and Helpdesk, and `Log Office` to EC User, Delivery RPMO Head and Helpdesk. The EC Administrator holds all four. Other roles, such as External Consultant, hold none until the administrator enables them.
- Approvers (anyone holding an `Approve or Reject` function) see the approval page for those types instead of their own entries.
- The date cannot be in the future.
- You can only create entries for yourself (Heads, RPMO Head and EC Administrator excepted).
- Moving an existing Project, Non Project or Office entry to another date checks the period limits again for the new date.
- The end time must be later than the start time, and the activity description is required.
- When you open a new entry, `Start` and `End` are suggested from your attendance of the form's date (`Activity Date` for Support, `Submit Date` for the other types). Check-in and check-out are used only when both exist and the check-out is later than the check-in. Otherwise the form shows `08:00` and `17:00` with a note: no attendance record, or check-in found but no usable check-out. A future date shows no note. The times are only a suggestion: you can edit them, and the usual rules still apply when you save (order, overlap, the 16 hour total). Once you change a time yourself, choosing another date or type no longer replaces it. Editing a saved entry never replaces its times.
- If your role belongs to the Project or Support domain, you can only log Project, Non Project and Office time in the current period or the previous period, and only while that period is open, that is, opened by RPMO and by the Head of your domain. This is checked again on submit, so a draft in a since-closed period cannot be submitted. If it has passed or is closed, ask for `Closed Period` access. Roles that belong to no domain are not held to these period limits. `Support` entries are not held to a period when you save them: the period applies when you claim them.
- You can edit your own entries while they are `Draft` or `Rejected`. Only the EC Administrator, the RPMO Head and the Heads can also change other people's entries. A `Submitted` or `Approved` entry cannot be edited, and neither can a `Support` entry that sits in a claim. If an entry is submitted or claimed while you still have it open, your change or deletion is refused.
- The total of all your entries on one activity date, of every type, cannot be more than 16 hours (2 MD). See the next section.

### Support entries (with a ticket)

- A `Support` entry is a plain work log: `Activity Date`, `Ticket`, start and end time, the `Duration` and your description. It carries no MD, and it is not sent for approval by itself.
- The `Activity Date` is required and cannot be in the future. It also becomes the date of the entry. There is no reporting period on the entry.
- The total of your entries on one activity date, of every type and not counting rejected or deleted ones, cannot be more than 16 hours (2 MD). Saving or editing an entry that would go over is refused, and the message tells you how much room is left. `Total Working Hours` in the form shows the same total before you save. Project, Non Project and Office entries still count towards the total, but only a `Support` entry is stopped by it.
- A `Support` entry cannot use a time you already have on another `Project`, `Non Project` or `Support` entry on the same date, whatever the ticket. For example, with a Project entry from 08:00 to 10:00, a Support entry from 08:00 to 12:00 is refused. The form lists the times already used under the time fields, and saving or editing an entry into a used time is refused with the entry it clashes with. Ranges that only touch, such as 08:00 to 12:00 followed by 12:00 to 15:00, are fine. A rejected or deleted entry frees its time again. `Office` entries are not part of this rule, but every type counts towards the 16 hour total.
- `Location` is required and can be up to 255 characters. It is shown in the `Location` column of the `Support` list, in `Detail`, and in the `Support` export.
- As for `Project`, the device location (GPS) is required for a `Support` entry. If your browser blocks location access, or the page is not on a secure HTTPS connection, the entry is not saved. The list shows the address of that location as a link to Google Maps. Editing the entry later keeps the location captured when it was created. An older `Support` entry that has no location yet gets one the next time you save it.
- The `Ticket` list shows tickets where you are the lead, a member or a Co-PM (plus the tickets of Delivery Support you manage), but only if Head has approved days for you. A draft you edit keeps its own ticket selectable.
- The ticket is checked again when the entry is saved, even if it is sent directly: you must be its lead, a member or a Co-PM, manage its Delivery Support, or have approved days on it, and it must not be hidden or deleted. This also applies when you move an entry to another ticket. An entry can always keep the ticket it already has.
- You can log time on a ticket before the quota is used up. The quota is checked when you claim the entries, in `Claim Mandays`.
- A `Draft` can be edited and deleted. An entry in a claim that is waiting or approved cannot be edited or deleted. Ask the approver to reject the claim and the entries become `Not claimed` again.
- You cannot select `Support` entries in `Submit Timesheets`, and an approver cannot approve or reject them one by one. Both are done on the claim.

### Project entries

- When a character limit is applied for `Activity Detail` or `Location`, the form shows a counter under the field and the entry cannot be saved above the limit. The `Location` limit (28 characters) is applied unless it was switched off in `Timesheet Review` settings.
- You can only log time on a project you are a team member of, and the project must not be closed.
- The date is today, or a day you have active `Back Date` access for, chosen in `Submit Date`. The location is captured when you create the entry, and editing later keeps the date and location. The list shows the GPS distance from the project's mapped location.
- The time cannot overlap another Project, Non Project or Support entry of yours on the same day. A rejected entry frees its slot again.
- Choose an activity assigned to you and running that day. On a non-working day, or with no assigned activity, tick the option to log without an activity.
- `Presence` (`On-site` or `Remote`) and `Location` are required. `Location` follows `Presence`:
   - `Remote`: choose `Rumah` or `Kantor EC` from the list.
   - `On-site`: `Location` is filled with the `Location Name` in the project's `Location Information` and cannot be changed. If the project has no `Location Name`, type the building name.
- When you edit an entry and keep its project, `Presence` and `Location`, an older text in `Location` is accepted as it is.
- On the `Timesheet Review` form and its export, the city read from your device GPS is added after your `Location`, for example `Rumah, Surabaya`.

### Non Project entries

- The date is always today: `Back Date` does not apply. As for Project, the device location is required, and the time cannot overlap another Project, Non Project or Support entry of yours that day.
- There is no project and no activity. `Presence`, `Location` and `Activity Detail` are required.
- The Head of Project approves them by default.

### Office entries

- `Presence` and `Location` are required, and so is the description. There is no separate activity type to choose.

### Submitting and approving

- A Project Head who holds `Manage Project Domain` and approves Project timesheets also sees `Review Late Access` on the `Project` tab, to decide the first step of `Closed Period` and `Back Date` requests.
- You can submit only your own `Draft` entries, and not `Support` ones (those are claimed in `Claim Mandays`). Submitting notifies everyone whose role may approve that type (see the next point).
- Approving and rejecting is set per type in `Menu Access`, under `Timesheets`: `Approve or Reject Project Timesheet`, and the same for Non Project, Support and Office. One function covers both, and you only see and act on the types you hold. By default the Head of Project holds Project and Non Project, the Head of Support holds Support, the RPMO Head holds Office and the EC Administrator all four. Only `Submitted` entries can be approved or rejected, one by one or in bulk. For `Support`, the same function lets you approve or reject the claims in `Claim Mandays` instead, because the entries themselves are never decided one by one.
- A rejection needs a written reason. The employee sees it, can correct the entry (it goes back to `Draft`) and submit it again.
- An approved entry is final on this page: it cannot be reopened or edited here. Only people with `Timesheet Review - Edit` can correct it on `Calendar` › `Timesheet Review`.
- Only your own `Draft` entries can be deleted from this page, with their checkboxes. A `Submitted`, `Approved` or `Rejected` entry has no delete control, and the system refuses a delete request for it, whoever sends it.
- A deleted entry no longer counts in `Timesheets`, `MD Recap`, their exports or the other reports.
- You cannot approve your own timesheet. Another approver has to do it. With a bulk approval, your own entries are counted as failed.

### When you export

- Who may export is set in `Menu Access`, under `Timesheets`, with the `Export Timesheet` function. It covers both `Export Timesheet` (Excel) and `Print / PDF`. Without it the buttons are hidden and the server refuses the request, even if it is sent directly. When it was introduced, every role that may approve a timesheet type received it, and the EC Administrator holds it. Other roles, including employees who only log their own time, get it when the administrator enables it.
- `Print / PDF` prints only what you may already see in the list: your own entries, plus the types you may approve. It never adds rows, and the Excel export still needs the approval function as well.
- `Print / PDF` is for one person at a time. The server refuses a printout that would hold entries of more than one employee, even if the request is sent directly, and asks you to filter by `Employee` first.
- Exporting by period or range uses the `Submit Date`, covers at most one year, and includes only the types you may approve.
- The fields you can tick depend on the type tab that is open (`All`, `Project`, `Non Project`, `Support` or `Office`), because each tab has its own columns. Only types you are allowed to approve are exported.
- Templates only choose columns. Which rows are exported is still decided by the filters, cards and search active on the list.
- In every timesheet export, typed text that starts with `=` is written as plain text, so Excel never runs it as a formula.
- With every field ticked you get the normal full export. With fewer fields the file has plain cells: a red header row, the first row frozen and columns sized to fit, without the number and alignment formats of the full export.
- At least one field must be ticked, and a template needs a name of up to 80 characters.
- A `Personal` template is seen and used only by you. A `Global` template is seen and used by everyone who can open this export, and is marked with the name of its creator.
- Only the creator can change a template. Others can use a `Global` template but not edit or delete it; to keep a variation, they save it under another name. An EC Administrator can delete any `Global` template.
- Each list has its own fields and its own templates. For timesheets that means one set per tab.
- Among your own templates for one list a name is unique, whether `Personal` or `Global`. Saving with a name you already use replaces that template and can switch it between `Personal` and `Global`. A `Global` name must also differ from every other `Global` template of that list.
- `Save` stores the fields that are ticked at that moment. Changing the ticks of a chosen template and then choosing `Export` does not change the template.
- The window opens with the template you used last on this browser.
- If a field is removed from the export later, it simply disappears from your saved templates.
- Templates, `Global` ones included, do not change who may export. The export button still follows your access in `Menu Access`, so a `Global` template is only useful to people who can export this list.

## What happens next

A rejected entry shows the reason: correct it (back to `Draft`) and submit again. A late access request waits for your Head, then RPMO. Once both approve, you can use it until it ends.

## Common questions

**I need a `Project` timesheet for an earlier day.** Use `Request Late Access` and choose `Back Date`. If that period has passed, request `Closed Period` first.

**Can I change a submitted timesheet?** No, and you cannot delete it. Ask the approver to reject it, then correct it and submit again. For a `Support` entry in a claim, ask the approver to reject the claim.

**Where do I use my Mandays quota for a ticket?** Not in the timesheet. Log your work here, then open `Calendar` › `Claim Mandays`, select the entries and enter the MD you consumed.

**Why was my `Support` entry refused for overlapping time?** Another Project, Non Project or Support entry of yours already uses part of that time on the same date. Choose a free time, or edit the other entry first.

**The times in the form are not my attendance.** Check the note under the times. Either there is no attendance record for that date, or the check-out is missing or not later than the check-in, so `08:00` and `17:00` are shown. You may also have changed a time yourself, which stops the form from replacing it. Type the times you worked.

**I cannot see `Print / PDF`.** Ask your administrator to enable the `Export Timesheet` function for your role in `Menu Access`.

**Why was my `Support` entry refused for hours?** The entries you have on that activity date, plus this one, would pass 16 hours. Move part of the work to another date, or shorten the entry.

<!-- sources: routes/web.php, app/Http/Controllers/CalendarController.php, app/Http/Controllers/TimesheetController.php, app/Services/MandaysClaimService.php, public/js/calendar-timesheets.js, resources/views/calendar/timesheets.blade.php, resources/views/calendar/partials/timesheet-detail-panel.blade.php, resources/views/calendar/partials/timesheet-export-dialog.blade.php, resources/views/calendar/timesheets-pdf.blade.php, app/Models/Attendance/AttendanceRecord.php, database/migrations/2026_12_22_000001_add_timesheet_export_permission.php, app/Exports/TimesheetProjectExport.php -->
