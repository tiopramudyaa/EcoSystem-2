---
key: report-timesheet-recap
chapter: reporting
order: 124
title: Timesheet Recap
summary: See approved project timesheets per period with their Type, rate and total, and set up the Master Rate matrix behind them.
requires: [reporting.timesheet-recap, reporting.timesheet-recap.rates, reporting.timesheet-recap.edit, reporting.timesheet-recap.export, reporting.timesheet-recap.settings]
updated: 2026-12-24
---
`Timesheet Recap` shows, per period, the project timesheets that are already approved, with a `Type`, a rate and a total for each person and project. The `Master Rate` tab holds the rate matrix behind it. You can preview, print and export the recap from one `Export` menu, and set how rates are shown and who signs in `Settings`.

## Who uses this

Administrators, and any role given the `Reporting` › `Timesheet Recap` menu in Menu Access. The `Master Rate` tab is only visible to roles that were also given `Timesheet Recap - Master Rate`.

## Before you start

- Grades come from the employee grade master, so a grade that is not active there does not appear as a column. A person's own grade comes from their HR profile.
- Only project timesheet entries with status `approved` are counted.
- Rates are plain numbers, kept as typed in the matrix (the same numbers as the team Excel). `Settings` decides how they are shown: by default the numbers are in thousands of Rupiah, so 15 shows as Rp 15.000.

## Step by step

To read the recap:

1. Open `Reporting` › `Project` › `Timesheet Recap`. The `Recap` tab opens first.
2. Choose the `Period`. Narrow the list with `Project`, `Grade`, `Type` or `Search name`. The list refreshes by itself as you change a filter or type in the search box, and `Clear filters` resets them. The cards above the table show the number of rows, how many have no `Type` or no rate, and the grand total.
3. Read each row: `Days` is the number of different dates with an approved entry, and one person can have two rows in a project (Onsite and Remote).
4. If you have `Timesheet Recap - Edit Type`, pick the `Type` of each row. `Rate` and `Total` update after you pick.
5. With `Timesheet Recap - Preview, Print and Export`, choose `Export` and then `Excel (.xlsx)`, `PDF (A4)`, `Preview` or `Print`. Each one opens the same column picker as the other exports, where you can choose the columns and save a template. The result uses the current period and filters.
6. With `Timesheet Recap - Settings`, choose `Settings` at the top right to change the unit of the rates (`Thousands of Rupiah`, `Full Rupiah`, `Millions of Rupiah` or `Custom`) and who signs as `Approved by` with the job title.

To set up the rates:

1. Open `Reporting` › `Timesheet Recap` and choose the `Master Rate` tab.
2. On the left, choose a version. Each version shows whether it is `In effect`, `Scheduled` or `Previous`. Older versions are read only. The line above the table tells you the unit of the numbers and shows an example.
3. In the latest version, type the rate for each `Incentive Type` and grade. Leave a cell empty when no rate exists yet. Type `0` when the grade is not entitled. A cell you changed turns amber, and the bar at the bottom counts the changed cells.
4. Choose the date in `Effective from`. You can add a `Note` to explain the change.
5. Choose `Save as new version`. The button stays disabled until at least one cell has changed.

## Rules to know

- The recap only lists approved project timesheets. Draft, submitted and rejected entries never appear.
- A period runs from the 21st of the previous month to the 20th.
- `Days` counts different dates, not entries. Several entries on one date count once.
- `Type` is chosen by hand. If a row has no `Type` of its own in this period, it shows the `Type` from the latest earlier period for the same person, project and presence, marked `from` with that period, as long as the person's grade is still the same as when the `Type` was chosen. You can change it, and the earlier period stays as it was. If the person worked on a different project, or the grade changed, the `Type` starts empty.
- A new person or project starts with an empty `Type`.
- `Total` is `Days` times `Rate`. A row with no `Type`, no grade or no rate has no `Rate` and `Total` (it is flagged, not counted as 0) and is left out of the grand total.
- `Rate` comes from the matrix version in force on the last day of the period.
- Only people with `Timesheet Recap - Edit Type` can pick a `Type`.
- Rate and Total are shown as the matrix number times the unit chosen in `Settings`. For example 15 in thousands of Rupiah shows as Rp 15.000. The default is thousands of Rupiah (Rp, multiplier 1000, no decimals). `Custom` lets you set the symbol, multiplier and decimals yourself.
- Changing the unit does not change the saved numbers, only how they are read. If rates are already in use, `Settings` warns that every amount and total changes by the same factor. Change the unit before rates are in use, or enter the matrix again as a new version.
- The Excel file keeps `Days`, `Rate` and `Total` as real numbers (so they can be summed) with a money format, and has a `Grand total` row. The PDF, Preview and Print use a red header like the other exports, on A4 landscape.
- The report has one signature block, `Approved by`, with the person and job title from `Settings` and the signature picture from the employee master data. There is no `Prepared by`.
- Preview, Print and PDF use the same page. `Print` opens it and starts the print dialog. Text is never shortened, and the grand total line only appears when `Total` is chosen.
- Only people with `Timesheet Recap - Preview, Print and Export` can open Preview, Print and Export, and only people with `Timesheet Recap - Settings` can change the settings.
- Saving never changes an old version. It always creates a new one, and the old one stays in the list.
- Each version needs its own `Effective from` date. A date that is already used by another version is rejected.
- A rate on a given date comes from the newest version whose `Effective from` is on or before that date.
- Saving with no change from the latest version is rejected.
- A rate must be a number from 0 to 99,999,999.99. A comma is accepted as the decimal sign.
- An empty cell means no rate yet. It is not the same as `0`.
- The lembur (overtime) type is kept in the matrix but is not selectable in the recap yet, because the application has no overtime concept.
- Each saved version is written to the Audit Log.
- Only people with the `Timesheet Recap - Master Rate` permission can see or change the matrix.

## What happens next

The new rates apply to the recap for dates on or after `Effective from`. Dates before it keep using the earlier version.

## Common questions

**I do not see the `Master Rate` tab.** Ask an administrator to give your role `Timesheet Recap - Master Rate` in Menu Access.

**A grade I need is missing.** Add or activate it in the grade master. It then appears as a column.

**I saved a wrong number.** Open the latest version and save a corrected one with a later `Effective from`. Old versions cannot be edited.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetRecapController.php, app/Services/TimesheetRateService.php, resources/views/reporting/timesheet-recap.blade.php -->
