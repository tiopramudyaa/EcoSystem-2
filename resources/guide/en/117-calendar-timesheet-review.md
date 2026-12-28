---
key: calendar-timesheet-review
chapter: my-workspace
order: 117
title: Timesheet Review
summary: See who filled in project or support timesheets, then review one person's form for a period, correct mistakes, and export it as Excel or PDF on A4.
requires: [calendar.timesheet-review, calendar.timesheet-review.support]
updated: 2026-12-28
---
`Calendar` › `Timesheet Review` first lists every employee who filled in a project timesheet, with the project and period. Open one row to see the form, correct the entries, and export it as Excel or PDF.

The page has two tabs, `Project` and `Support`. You see only the tabs your role allows. The `Project` tab is described first. The `Support` tab, for timesheets that are linked to tickets, is described under `Support tab` further down.

## Who uses this

People who have `Timesheet Review` under `Calendar` in `Menu Access`, for example the person who reviews timesheets and the project manager who approves them. The role `Timesheet Reviewer` is made for this. What you can do on the page depends on the functions ticked for your role: `Timesheet Review - Create`, `Timesheet Review - Edit`, `Timesheet Review - Delete`, `Timesheet Review - Export`, `Timesheet Review - Signature` and `Timesheet Review - Settings`.

## Before you start

- The employee must be a team member of the project, and the entries must be project timesheets. Non Project, Support and Office entries are not shown.
- The period runs from the 21st of one month to the 20th of the next.
- On the `Project` tab the entries must be project timesheets; Non Project, Support and Office entries are not shown there. Support timesheets are on the `Support` tab.
- If a button is missing, ask your administrator to give you the matching function in `Menu Access`.

## Step by step

### Find a timesheet

1. Open `Calendar` › `Timesheet Review`. The list shows all timesheets at once: one row for each employee, project and period, with days, hours, the number of entries per status and the last update. The newest period is first.
2. To narrow the list, type an ECI, a name or a project in `Search employee, ECI, or project`, choose a project or a period in the two boxes next to it, or select a status button: `All`, `Draft`, `Submitted`, `Approved` or `Rejected`. `Reset filters` clears every choice.
3. Select the `Employee`, `Project`, `Period`, `Days`, `Hours` or `Last updated` column title to sort. The first click sorts ascending, the second descending, the third returns to the default order.
4. Use `Rows`, `Prev` and `Next` below the list to move through a long list.
5. Select a row or its `Review` button to open it.

### Review the form

1. After you open a row, the page has two views. `Daily review` (shown first) lists every day of the period, with weekends and holidays shaded, so you can add, change and delete entries. `Form preview` shows the form as it will be exported: personal data, project data, one row for each day, `Total Days & Hours`, `Prepared By` and `Approved By`. On a narrow screen, scroll sideways to see the columns on the right.
2. Check the line above the two views. It shows the total days and hours, the status of the entries and who is named in `Approved By`. Use the `Period` box at the top to look at another period of the same person and project.
3. Select `Back to list` to return to the list. The list is refreshed, so corrections show in the counts. The browser Back button does the same, and your filters stay.

### Correct an entry

1. In `Daily review`, change the date, time, `Presence`, `Location` or `Activity Description` of a row. To add an entry, select the `+` button on the day, or `Add entry` above the table. Each action appears only if your role has it.
2. A changed row is tinted and marked `Unsaved`, and `Save` is enabled only for a changed row. `Undo` puts the row back to its saved values. The `Hours` column updates as you change the times.
3. To save one row, select `Save` on that row. To save many rows at once, change them all, then select `Save all changes` in the bar above the table. The bar shows how many changes are waiting, and `Discard all` drops them. New rows added with `Add entry` are saved in the same step.
4. A confirmation window lists what changes (old value, new value) and asks for the `Reason for correction`, one reason for all rows. Pick a quick reason or write your own, then confirm (or press Ctrl+Enter). For one entry (`Save` on a row, `Add entry`, `Delete` and `Remove GPS`), `Settings` can switch the reason and the window off, see `Change the settings`. `Save all changes` and `Remove all GPS` always ask for a reason.
5. If an entry was already `Approved`, the window also asks what to do: `Send for approval again` (the status becomes `Submitted`) or `Keep it Approved`.
6. To take the GPS point off an entry, select `Remove GPS` under its map link and give a reason. To take it off every entry of the period, select `Remove all GPS` above the table. Both ask for a reason (for one entry, as set in `Settings`), and the button shows `Removing...` until it is done. To undo, select `Undo (restore GPS)` where the entry now says `GPS removed`, or `Restore all GPS` above the table.
7. To remove a row, select `Delete`. A confirmation window shows the entry, asks for the reason and deletes only after you confirm. A message at the bottom of the page tells you when a save or delete succeeded. If you leave the person, change the period or close the page with unsaved changes, the page asks you to confirm first.

### Export

1. Open the row of the employee, project and period you need.
2. Select `Excel` or `PDF`. A window asks you to confirm the person, project and period. After you confirm, the file downloads and a message tells you it is done, or why it failed. The window has a `File name` box, filled with the employee name, the project number (IO number) and the period, for example `Budi_Santoso_7600000098_2026-12`. You can change it before you confirm. The file holds saved data only, so save your changes first (the page warns you if some are still unsaved).
3. To print without downloading, select `Print` instead. After you confirm, the print window of your browser opens with the same form as the `PDF` button. This works on both tabs and needs the same `Timesheet Review - Export` access. Set the scale to `100%` (actual size) so the margins stay as designed. On a phone or tablet the print window may not open: use `PDF`, then print from your PDF reader.

### Generate the signatures

1. Open the row of the employee, project and period you need. Save any changes first.
2. Select `Generate signature`. A window names whose signatures will be placed in `Prepared By` and `Approved By`.
3. Select `Generate`. The images appear on the form and are printed in the export. A message tells you when a box could not be filled and why.
4. Select `Remove signature` to clear the signatures that were generated on this page.

### Change the settings

1. Select `Settings`.
2. `Activity Detail` and `Location` each have their own box: `Layout on the export`, `Character limit`, and `Apply the limit when employees fill in a timesheet`. Below them are `Allow corrections in closed periods`, what happens when an approved entry is edited, and who is named in `Approved By`: `Approved By (PM) comes from`, `Default PM` and `Role printed under Approved By`.
3. Under `Corrections per entry`, choose `Require a reason` and `Ask for confirmation`. Both are on by default. They apply to `Save`, `Add entry`, `Delete` and `Remove GPS` on a single entry. With `Require a reason` off, the reason box is not shown and the change is saved without a reason. With `Ask for confirmation` off as well, the change is saved at once and a message at the top right tells you the result or the error.
4. Select `Save settings`.

### Support tab

1. Open `Calendar` › `Timesheet Review` and select the `Support` tab. The list has one row for each employee and period (21st to 20th) that has support timesheet entries, with tickets, days, hours, the status of the entries and the last update. Search by name, ECI or ticket number, choose a period or a status, and sort or page the list like on the `Project` tab.
2. Select a row, or `View`. The page opens in `Daily review`, which lists only the days that have entries; weekends and holidays are shaded. Above the list, switch to `Form preview` to see the form exactly as it is exported.
3. To add an entry, select `Add entry` above the table (it starts on the first day of the period; change the `Date` as needed), or the `+` button on a day that already has entries. A new row appears: pick the ticket (type a ticket number or subject and choose one from the results), set the times, `Presence` (`Onsite` or `Remote`) and `Activity Description`, then select `Save` and give the reason.
4. To change an entry, edit its row directly. A changed row is tinted and marked `Unsaved`; `Undo` puts it back. Select `Save` on the row, or `Save all changes` to save every changed row with one reason. If a row cannot be saved, it stays on screen with the message and the other rows are saved. If the entry is `Approved`, choose `Send for approval again` or `Keep it Approved`. Without the edit function the fields are read only.
5. To delete an entry, select `Delete` on its row, write the reason and confirm.
6. `Generate signature` and `Remove signature` work like on the `Project` tab. `Excel` and `PDF` ask you to confirm and show a `File name` box, filled with the employee name, `Support` and the period, which you can change. They then download an A4 portrait file. It has as many pages as the entries need, and the table header repeats on every page.
7. With the function `Timesheet Review Support - Settings`, select `Settings` on the list to choose `Approved By`, `SAP PM / Coordinator` and the job title under `Approved By`, to set the character guide for each column, and to turn on the form number.

## What happens next

A corrected entry shows in the form and in the export at once. An entry sent for approval again waits in the normal approval list on `Timesheets`. Every change is recorded in the audit log, and the reason you wrote is saved with it.

## Rules to know

### The list

- The list shows only project timesheets, grouped by employee, project and period (21st to 20th). Entries without a project are not listed.
- A status button keeps rows that have at least one entry in that status. A row can show several statuses at once.
- The period filter starts on `All periods`. The search matches ECI, name or project name.

### One page

- The `Project` export is always one A4 portrait page. The PDF has one row for each day of the period (28 to 31 rows); the Excel file keeps 31 rows. No column is cut: text that is too long for its box gets smaller letters or an extra line. Only extremely long text, beyond what one page can hold (roughly 250 characters for an activity), ends with "...".
- Names are never shortened or turned into initials. `Personal Name`, `SAP Project Manager / Coordinator`, `Prepared By` and `Approved By` show the full name; when space is tight the letters get smaller, and in the top boxes the name may take a second line.
- The page margins are 0.75 inch left and right and 0.25 inch top and bottom. In the `Project` PDF the form starts at the top margin and the rows stay compact, so space can remain below the signatures.
- A file name cannot contain `\ / : * ? " < > | %`; these become `-`. A name longer than 150 characters is cut, and an empty box gives the default name.
- Default limits are 130 characters for `Activity Detail` and 28 for `Location`. The limits can be 20 to 130 and 8 to 28.
- When an entry has a device GPS point, its address (or coordinates) appears under `Location` in the entry list. Click it to open Google Maps in a new tab. The distance from the project location is shown when the project has one. The export does not print the link.
- `Quick choice` fills both the layout and the limit. For `Activity Detail`: one line with 60 characters, two lines with 130, or show everything with 130 (default). For `Location`: one line with 28, one line with 20, or show everything with 28 (default). Typing another number or changing the layout clears the quick choice, and your own values are saved.
- `Layout on the export` is set per column. `Show everything` (default) uses as many lines and as small letters as needed. `One line` keeps one line and shrinks the letters; about 70 characters of activity fit at normal size and about 95 in the smallest letters, and longer text ends with "..." in the PDF. `Up to two lines` never uses a third line. In Excel, `One line` shrinks the letters and keeps the whole text.
- `Apply the limit when employees fill in a timesheet` is off by default for `Activity Detail` and on for `Location`. When on, `Project` timesheets show a character counter and cannot be saved above the limit. An older entry whose text is not changed is still accepted.
- Corrections made in `Timesheet Review` always follow the character limits.
- A row with text above the limit is outlined in the preview, and the counter under the field turns orange. Shorten the text to fix it. Old entries longer than the limit are kept as they are; the limit is checked only when you change that text.

### The top of the form

- `SAP Module`: the employee's qualification level and the module assigned in the project team, for example `Junior - FI`.
- `SAP Project Role`: the team role and the `Assignment Type`, for example `Member - Additional`.
- `Project ID`: the project name only. The description is not printed. A name longer than 60 characters is cut at the last whole word. About 53 characters fit on one line; longer names use a second line in smaller letters.
- `Customer`: the customer code and name.

### Location

- `Presence` is `On-site` or `Remote`. `Remote` picks `Rumah` or `Kantor EC`. `On-site` is filled with the project's `Location Name`; unlike the timesheet form, the reviewer may type another place (at most the `Location` limit). A project without `Location Name` is typed. An old `Hybrid` entry may stay `Hybrid`, but no entry can be changed to it. An older value is accepted while the `Presence` and `Location` of that entry are not changed. `Use project location` replaces an old text with the `Location Name`.
- `Remove GPS` under the map link removes the GPS point of an entry, so its city no longer appears on the form. `Remove all GPS` does the same for all entries of the period in one step, all or nothing. Both need `Timesheet Review - Edit` and a reason, remove the signatures of that period, and keep the entry status. Unsaved changes on the page are lost when you continue, so the page asks first. The removed point is kept, so `Undo (restore GPS)` puts it back exactly as it was, and `Restore all GPS` does so for the whole period. Restoring needs `Timesheet Review - Edit`, removes the signatures of the period again, and follows the same reason rule (`Restore all GPS` always needs a reason). If the employee later fills in a new GPS point for the entry, the old removed point is dropped.
- The city comes from the address of the GPS point. The address is looked up shortly after an entry is saved (usually within a minute), so the city of a brand new entry may appear a little later.
- The form and the export add the city from the GPS point after the employee's text, for example `Rumah, Surabaya`. The words `Kota`, `Kabupaten` and `Kab` are left out, so `Kota Bekasi` and `Kabupaten Bekasi` both show as `Bekasi`. The employee's text is not replaced, and an address that is not recognised is ignored.
- Under `City name from GPS` in `Settings`, choose separately whether the city is shown in `Daily review`, `Form preview` and `Export`. All three are on by default. With `Daily review` off, the entry list shows only `View on map`. Changing this does not affect signatures or the saved GPS point.

### How a day becomes a row

- One row for each date. If a person has several entries on one day, `From` is the earliest start, `To` is the latest end, `Total` is the sum of the durations, and the activities are joined with a semicolon.
- `Presence` shows `Onsite` if any entry of that day is onsite. An old `hybrid` entry shows `Hybrid`, and every other value shows `Remote`.
- `Total Days` counts the dates that have at least one entry. `Total Hours` is the sum of all durations.

### Who is named in Approved By

- With `Project Owner of the project` (default), the name is the `Project Owner` of the project. If the project has none, or no active employee has exactly that name, the `Default PM` is used.
- With `Always the default PM below`, the `Default PM` is used on every project. With `Project team`, it is the Project Manager, then Co Project Manager, then Lead, then the `Default PM`.
- The employee of the timesheet is skipped, so nobody approves their own form.
- The header shows the Eclectic logo and the centered title `TIMESHEET PROJECT`. The page carries a light watermark, `DATA CONFIDENTIAL TIMESHEET From ECLECTIC CONSULTING`; in Excel it appears only in print preview, on paper and in Page Layout view.
- Under each name the export prints the role. `Prepared By` shows `SAP Consultant`, unless the employee is `Project Manager`, `Co Project Manager`, `Project Admin` or `Coordinator Project` in the project team. `Approved By` shows the `Role printed under Approved By` from `Settings` (at most 40 characters, `Project Manager` when empty) for the Project Owner and the `Default PM`. With `Project team` it shows `Project Manager`, `Co Project Manager` or `Project Lead`.
- The `SAP Project Manager / Coordinator` box follows the same choice: the `Project Owner` (or the `Default PM` when the project has none), the `Default PM`, or the Project Manager and then Co Project Manager of the project. A last name that is only a punctuation mark is not printed.

### Corrections

- Each action has its own function in `Menu Access`: adding an entry needs `Timesheet Review - Create`, changing needs `Timesheet Review - Edit`, deleting needs `Timesheet Review - Delete`. Without it the request is refused, even if it is sent directly.
- A reason of at least 3 characters is required for every save and delete, unless `Require a reason` is switched off in `Settings` (on by default). That setting covers a single entry only: `Save all changes` and `Remove all GPS` always need a reason, and with `Save all changes` the same reason is recorded for every row in the audit log. With `Require a reason` off, the audit log records the change without a reason. A reason shorter than 3 characters is still refused when one is written.
- `Save all changes` is all or nothing. If one row is refused (for example an overlap or a date outside the period), nothing is saved, the message names the row, and you can fix it and try again. Up to 60 rows can be saved at once. Rows saved together may swap their times without clashing with each other, but they cannot overlap each other.
- The date must be inside the selected period, the end time must be later than the start time, and the employee must be a member of the project.
- The time cannot overlap another Project or Non Project entry of the same employee on the same day (rejected entries are not counted). Times use the 24 hour format, for example `09:00`.
- The setting `Allow corrections in closed periods` decides whether a period that RPMO has not opened for projects can still be corrected. It is on by default. When it is off, adding, changing and deleting are refused for such a period. Late access rules for the employee do not apply here.
- A new entry added here starts as `Submitted`.
- Editing an `Approved` entry follows your choice in the window. The default in the settings is `Send for approval again`: the status becomes `Submitted` and the approver is cleared. With `Keep it Approved` the status and approver stay.
- This is different from the `Timesheets` page, where a submitted or approved entry cannot be edited.

### Signatures

- `Generate signature` needs `Timesheet Review - Signature`. The images always come from the employee master data of the people named on the form, never from the person who presses the button. That person is recorded.
- `Prepared By` is filled unless an entry of the period is `Rejected`. `Approved By` is filled only after `Prepared By`, and only when every entry is `Approved`.
- A box is left blank when that person has no signature in the employee master data. Signatures are added on `My Signature` or `Employee Signatures`. A signature that is already valid is not replaced.
- `Remove signature` clears both boxes of the period.
- The preview shows the images to people who have `Timesheet Review - Signature` or `Timesheet Review - Export`.
- If a signature is missing, the export asks you to confirm first and says who has not signed and why. You can still export; the box stays blank.
- Correcting, adding or deleting an entry here makes the signatures of that period no longer valid. Generate them again after checking.

- The `Project Owner` does not press anything and does not have to be a team member: the signature is taken from the master data when the button is pressed, after every entry is approved.

### Exporting and settings

- `Ask for confirmation` off skips the confirmation window only when no reason is needed. A window that asks for a reason always appears, and so does the window for an entry that is already `Approved`, because it asks whether to send it for approval again. These two settings apply to the `Project` tab only.
- Export needs `Timesheet Review - Export`, settings need `Timesheet Review - Settings`. The role `Timesheet Reviewer` has every function except `Settings`. Any role can be given the functions in `Menu Access`.
- The export includes entries of every status, so check the status line before you send the file.
- The page opens only for roles that were given it in `Menu Access`. A new menu is on for the EC Administrator only until it is ticked for other roles.

### Support tab

- The tab lists only support timesheets: entries that are linked to a ticket and not to a project. The form title is `Timesheet Tiket - Internal EC`, as in the official template.
- Each entry is one row. `Total Days` counts the dates that have an entry and `Total Hours` adds up all durations. Man days are not entered or printed here: the employee claims them in `Calendar` › `Claim Mandays`.
- `Customer` comes from the ticket, `IO Number` from the Delivery Support linked to the ticket. It shows `-` when the ticket has no support.
- Access is set in `Menu Access` for `Timesheet Review Support`: `View` opens the tab, `Create`, `Edit` and `Delete` allow those actions on entries. `Timesheet Review Support - Export`, `Timesheet Review Support - Signature` and `Timesheet Review Support - Settings` are separate functions. The role `Timesheet Support Reviewer` has everything except `Settings`.
- The date must be inside the period, the end time later than the start time, and the ticket must exist. A reason of at least 3 characters is needed for every save and delete and is kept in the audit log.
- The time cannot overlap another Project, Non Project or Support entry of the same employee on that day, and all entries of one day cannot exceed 16 hours. These are the same rules as on the `Timesheets` page.
- A new entry starts as `Draft`, so the employee can claim it in `Calendar` › `Claim Mandays`. Editing an `Approved` entry that is not in a claim follows the setting `Send for approval again` (the entry goes back to `Draft`) or `Keep it Approved` that is used on the `Project` tab.
- An entry that is in a claim which is waiting or approved cannot be changed or deleted here. Ask the approver to reject the claim first. A period that RPMO closed for support refuses changes unless `Allow corrections in closed periods` is on in the `Project` settings.
- `Prepared By` is the employee and is filled unless an entry is `Rejected`. `Approved By` is the person chosen in `Settings`, filled only after `Prepared By` and when every entry is `Approved`. An employee never approves their own timesheet, so the box stays empty if they are the chosen approver. Any change to an entry makes the signatures invalid until you generate them again.
- The character guide per column (`ID Ticket` 12, `Customer` 60, `IO Number` 20, `Activity Description` 130 by default) only warns: a longer text is shown in amber, still prints in full and makes the row taller. When you change the text of an entry, `Activity Description` cannot be longer than its limit.
- The form number is off by default. When it is on, a form gets the next number the first time it is exported, written like `TS-04/2026` (prefix, two digits, year of the period). The number is kept for that employee and period and is never used twice.
- The export is always A4 portrait with margins of 0.75 inch left and right and 0.25 inch top and bottom. Text is never cut.

## Common questions

**Why does the text in the export end with "..."?** It is too long for the chosen `Layout on the export`, or extremely long. Shorten the entry, or choose `Show everything` in `Settings`.

**Why does `Approved By` show a name I did not expect?** The project has no `Project Owner`, or the name does not match one active employee, so the `Default PM` is used. Fill in the `Project Owner` or change `Settings`.

**Why do I not see an employee in the list?** The list shows only people who have at least one project timesheet entry in the chosen period. Check the period and project filters, or select `Reset filters`.

**Why is an employee missing on the `Support` tab?** The tab lists only people with at least one entry linked to a ticket in the chosen period. Entries linked to a project are on the `Project` tab.

**Why does `Approved By` stay empty on a support form?** No approver is chosen in `Settings`, the approver is the employee of that form, or that person has no signature in the employee master data.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetReviewController.php, app/Services/TimesheetFormService.php, app/Exports/TimesheetProjectFormExport.php, resources/views/calendar/timesheet-review.blade.php, resources/views/calendar/timesheet-review-pdf.blade.php, database/migrations/2026_12_14_000001_add_timesheet_review_menu.php, database/migrations/2026_12_18_000001_add_timesheet_signature_generate.php, app/Services/TimesheetSignatureService.php, app/Http/Controllers/TimesheetReviewSupportController.php, app/Services/TimesheetSupportFormService.php, app/Services/TimesheetSupportSignatureService.php, app/Exports/TimesheetSupportFormExport.php, resources/views/calendar/partials/timesheet-review-support.blade.php, resources/views/calendar/timesheet-review-support-pdf.blade.php, database/migrations/2026_12_19_000002_add_timesheet_support_review_menu.php -->
