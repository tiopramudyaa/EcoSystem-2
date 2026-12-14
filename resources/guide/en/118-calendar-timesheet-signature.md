---
key: calendar-timesheet-signature
chapter: my-workspace
order: 118
title: Timesheet Signature
summary: Add your signature, sign your own project timesheet as Prepared By, and sign the ones waiting for you as Approved By.
requires: [calendar.timesheets, calendar.timesheet-review]
updated: 2026-12-14
---
`Calendar` › `Timesheet Signature` is where a timesheet form gets its signatures. You sign your own timesheet as `Prepared By`, and the project approver signs it as `Approved By`.

## Who uses this

Every employee who fills in project timesheets, and everyone who is named as approver on a project.

## Before you start

- Add your signature once on `My Profile`, tab `Basic Data`, card `Signature`. It is part of your employee data. This page only signs timesheets and shows a button that takes you there.
- Fill in and check your timesheet first. A signature covers the content as it is at the moment you sign.

## Step by step

### Add your signature

1. Open `My Profile`, tab `Basic Data`, card `Signature`. Select `Draw signature` and draw with the mouse or your finger, then `Save drawing`. Or select `Upload image`.
2. Confirm in the window. A message tells you the signature was saved.
3. Select `Remove signature` to delete it.

### Sign your timesheet (Prepared By)

1. Under `My timesheets`, find the period and project.
2. Select `View PDF` and read the form.
3. Select `Sign` and confirm. The column `Prepared By` shows the date you signed.

### Sign as approver (Approved By)

1. Under `Waiting for my approval signature`, find the employee. A timesheet appears here after the employee has signed it.
2. Select `View PDF`, then `Sign` and confirm.

## What happens next

The export of that timesheet, made on `Timesheet Review`, shows the signature images above the names. A box without a signature stays blank.

## Rules to know

- You add or change your own signature. An administrator with the right in `Employee Signatures` can also upload or remove it, but cannot sign for you. It is kept in private storage and is not reachable by a public link.
- `Prepared By` can be signed only by the employee of the timesheet. `Approved By` can be signed only by the approver shown on the form, never by the employee for their own timesheet.
- The approver is the Project Manager, then the Co Project Manager, then the Lead, then the fallback approver. The employee of the timesheet is skipped.
- `Approved By` needs a valid `Prepared By` signature and every entry of the period in status `Approved`.
- Signing keeps a copy of your signature. Changing or removing your signature later does not change timesheets you already signed.
- A signature stops being valid when the date, time, `Presence`, `Location` or `Activity Description` of the period changes, or an entry is added or removed. Sign again after checking. It also stops being valid for `Approved By` when the project approver changes.
- `Approved By` also stops being valid while any entry of the period is no longer `Approved`. If the timesheet changes while you are reading it, signing is refused; reload and check again.
- You can remove only your own signature. Removing `Prepared By` also removes `Approved By`.
- The list shows periods of the last 12 months that have project entries.

## Common questions

**Why is `Sign` greyed out for an employee?** Some entries are not approved yet, or the employee has to sign again after a change. Point at the button to see the reason.

**Why does it say the timesheet changed after signing?** An entry was corrected after you signed. Read the new form and sign again.

**Why is my approver not the Lead of my project?** A Project Manager or Co Project Manager comes first. If you are the only candidate, the fallback approver is used.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetSignatureController.php, app/Http/Controllers/MySignatureController.php, app/Services/TimesheetSignatureService.php, app/Services/MasterSignatureService.php, app/Services/HrProfile/ImageSanitizer.php, resources/views/calendar/timesheet-signature.blade.php, resources/views/master/employee/sections/signature.blade.php -->
