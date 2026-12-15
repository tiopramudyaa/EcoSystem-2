---
key: ms-employee-signatures
chapter: master
order: 25
title: Employee Signatures
summary: See who has a signature image, upload one for an employee, upload many at once by Eclectic ID, and remove a wrong one.
requires: [master.employee-signature, master.employee-signature.upload, master.employee-signature.bulk, master.employee-signature.delete]
updated: 2026-12-14
---
`Master` › `Employee Signatures` lists the active employees and the signature image each one has. The image is used when a timesheet is signed.

## Who uses this

Administrators, and any role given `Employee Signatures` in Menu Access. Each action has its own right: `Employee Signatures - Upload` for one employee, `Employee Signatures - Bulk Upload` for many files, and `Employee Signatures - Delete` for removing.

## Before you start

- Prepare PNG or JPG images of at most 1 MB each.
- For bulk upload, name every file after the Eclectic ID of its owner, for example `K22013.png`.
- Get the consent of each employee before you upload a signature for them.

## Step by step

### Upload one signature

1. Search the employee by name or Eclectic ID, or choose `Without signature` in the filter.
2. Select `Upload` (or `Replace`), pick the image and confirm.

### Upload many signatures

1. Select `Bulk upload` and pick up to 200 files.
2. Check the list. `New` and `Will replace` are uploaded. Files with an unknown Eclectic ID, an inactive employee, a size over 1 MB, or a second file for the same employee are skipped.
3. Select `Upload`. Each row shows `Saved` or the reason it failed.

### Remove a signature

Select `Remove` on the row and confirm.

## What happens next

The image appears on the employee's `My Profile` and in `Master` › `Employee`. On a timesheet form it is placed with `Generate signature` on `Timesheet Review`.

## Rules to know

- Uploading an image never signs a timesheet. Only the employee can sign `Prepared By`, and only the project approver can sign `Approved By`.
- Only PNG or JPG files are accepted, at most 1 MB. The file is checked and redrawn before it is saved.
- The list shows active employees only.
- Every upload and removal is recorded in the employee history with the person who did it. An upload for someone else is recorded as uploaded by an administrator.
- Replacing or removing an image does not change timesheets that were already signed.
- Images are kept in private storage and cannot be opened through a public link.
- At most 60 single uploads and 240 bulk files can be sent per minute.

## Common questions

**Can I import signatures from an Excel file?** No. Save each signature as an image named after the Eclectic ID and use `Bulk upload`.

**The button I expect is missing.** Your role does not have that right. Ask an administrator to tick it in Menu Access.

<!-- sources: routes/web.php, app/Http/Controllers/EmployeeSignatureController.php, app/Services/MasterSignatureService.php, app/Services/HrProfile/ImageSanitizer.php, resources/views/master/signature/index.blade.php, resources/views/master/employee/sections/signature.blade.php -->
